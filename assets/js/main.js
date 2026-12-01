/**
 * NutraForge Main Application JavaScript
 *
 * Handles mobile navigation, smooth scrolling, form validation,
 * AJAX-like cart quantity updates, star rating selection,
 * alert auto-dismissal, and delete confirmation dialogs.
 */

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        initMobileNav();
        initSmoothScroll();
        initFormValidation();
        initCartQuantityUpdates();
        initStarRatings();
        initAlertAutoDismiss();
        initConfirmDialogs();
    });

    /* ----------------------------------------------------------------------
       1. Mobile Navigation Toggle (Hamburger Menu)
       ---------------------------------------------------------------------- */
    function initMobileNav() {
        const toggleBtn = document.querySelector('.nav-toggle');
        if (!toggleBtn) return;

        const targetId = toggleBtn.getAttribute('aria-controls');
        const navMenu =
            (targetId && document.getElementById(targetId)) ||
            document.querySelector('.main-nav') ||
            document.querySelector('.nav-links');

        if (!navMenu) return;

        function setMenuState(isOpen) {
            toggleBtn.classList.toggle('is-active', isOpen);
            navMenu.classList.toggle('is-open', isOpen);
            navMenu.classList.toggle('active', isOpen);
            toggleBtn.setAttribute('aria-expanded', String(isOpen));
        }

        toggleBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = !navMenu.classList.contains('is-open');
            setMenuState(isOpen);
        });

        // Close menu when clicking a navigation link on mobile
        navMenu.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 768) {
                    setMenuState(false);
                }
            });
        });

        // Close menu when clicking outside
        document.addEventListener('click', function (e) {
            if (
                navMenu.classList.contains('is-open') &&
                !navMenu.contains(e.target) &&
                !toggleBtn.contains(e.target)
            ) {
                setMenuState(false);
            }
        });

        // Close menu on Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && navMenu.classList.contains('is-open')) {
                setMenuState(false);
                toggleBtn.focus();
            }
        });
    }

    /* ----------------------------------------------------------------------
       2. Smooth Scroll for Anchor Links
       ---------------------------------------------------------------------- */
    function initSmoothScroll() {
        document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
            anchor.addEventListener('click', function (e) {
                const href = anchor.getAttribute('href');
                if (!href || href === '#') return;

                const target = document.querySelector(href);
                if (!target) return;

                e.preventDefault();
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            });
        });
    }

    /* ----------------------------------------------------------------------
       3. Form Validation Helpers
       ---------------------------------------------------------------------- */
    function clearFieldError(field) {
        field.classList.remove('is-invalid');
        const next = field.nextElementSibling;
        if (next && next.classList.contains('field-error')) {
            next.remove();
        }
    }

    function showFieldError(field, message) {
        clearFieldError(field);
        field.classList.add('is-invalid');
        const err = document.createElement('span');
        err.className = 'field-error';
        err.textContent = message;
        field.insertAdjacentElement('afterend', err);
    }

    function validateField(field) {
        if (field.disabled || field.type === 'hidden' || field.type === 'submit') {
            return true;
        }

        const value = field.value.trim();
        clearFieldError(field);

        if (field.hasAttribute('required') && value === '') {
            showFieldError(field, 'This field is required.');
            return false;
        }

        if (value !== '' && field.type === 'email') {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(value)) {
                showFieldError(field, 'Please enter a valid email address.');
                return false;
            }
        }

        if (value !== '' && field.type === 'number') {
            const num = parseFloat(value);
            if (Number.isNaN(num)) {
                showFieldError(field, 'Please enter a valid number.');
                return false;
            }
            if (field.min !== '' && num < parseFloat(field.min)) {
                showFieldError(field, 'Value must be at least ' + field.min + '.');
                return false;
            }
            if (field.max !== '' && num > parseFloat(field.max)) {
                showFieldError(field, 'Value must be at most ' + field.max + '.');
                return false;
            }
        }

        const minLen = field.getAttribute('minlength');
        if (value !== '' && minLen && value.length < parseInt(minLen, 10)) {
            showFieldError(field, 'Must be at least ' + minLen + ' characters.');
            return false;
        }

        const matchSelector = field.getAttribute('data-match');
        if (matchSelector) {
            const target = document.querySelector(matchSelector);
            if (target && field.value !== target.value) {
                showFieldError(field, 'Values do not match.');
                return false;
            }
        } else if (field.name === 'confirm_password') {
            const form = field.closest('form');
            const passwordField = form && form.querySelector('input[name="password"]');
            if (passwordField && field.value !== passwordField.value) {
                showFieldError(field, 'Passwords do not match.');
                return false;
            }
        }

        return true;
    }

    function initFormValidation() {
        const forms = document.querySelectorAll(
            'form[data-validate], form.needs-validation, .auth-container form, form.billing-form, form.bmi-form, form.admin-form'
        );

        forms.forEach(function (form) {
            const fields = form.querySelectorAll('input, select, textarea');

            fields.forEach(function (field) {
                field.addEventListener('input', function () {
                    if (field.classList.contains('is-invalid')) {
                        validateField(field);
                    }
                });
                field.addEventListener('blur', function () {
                    if (field.value.trim() !== '' || field.hasAttribute('required')) {
                        validateField(field);
                    }
                });
            });

            form.addEventListener('submit', function (e) {
                let isValid = true;
                let firstInvalid = null;

                fields.forEach(function (field) {
                    if (!validateField(field)) {
                        isValid = false;
                        if (!firstInvalid) firstInvalid = field;
                    }
                });

                if (!isValid) {
                    e.preventDefault();
                    if (firstInvalid) {
                        firstInvalid.focus();
                    }
                }
            });
        });
    }

    /* ----------------------------------------------------------------------
       4. Cart Quantity Update (AJAX-like Form Submit)
       ---------------------------------------------------------------------- */
    function initCartQuantityUpdates() {
        // Optional +/- stepper buttons inside quantity wrappers
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.qty-btn, [data-qty-action]');
            if (!btn) return;

            const wrapper = btn.closest('.quantity-selector, .cart-quantity-form');
            const input = wrapper && wrapper.querySelector('input[type="number"]');
            if (!input) return;

            const action = btn.dataset.qtyAction || (btn.textContent.trim() === '+' ? 'inc' : 'dec');
            const min = input.min !== '' ? parseInt(input.min, 10) : 1;
            const max = input.max !== '' ? parseInt(input.max, 10) : 999;
            let val = parseInt(input.value, 10) || min;

            val = action === 'inc' ? Math.min(max, val + 1) : Math.max(min, val - 1);
            input.value = val;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        const cartForms = document.querySelectorAll('.cart-quantity-form');
        cartForms.forEach(function (form) {
            let debounceTimer = null;
            const qtyInput = form.querySelector('input[name="quantity"], input[type="number"]');

            function submitCartFormAsync() {
                const actionUrl = form.getAttribute('action') || window.location.href;
                const formData = new FormData(form);

                form.classList.add('is-updating');

                fetch(actionUrl, {
                    method: (form.getAttribute('method') || 'POST').toUpperCase(),
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                })
                    .then(function (response) {
                        const contentType = response.headers.get('content-type') || '';
                        if (contentType.includes('application/json')) {
                            return response.json().then(function (data) {
                                return { type: 'json', data: data };
                            });
                        }
                        return response.text().then(function (html) {
                            return { type: 'html', html: html };
                        });
                    })
                    .then(function (result) {
                        if (result.type === 'json') {
                            const data = result.data;
                            if (typeof data.cart_count !== 'undefined') {
                                const badge = document.getElementById('cart-count-badge');
                                if (badge) badge.textContent = String(data.cart_count);
                            }
                            if (typeof data.item_subtotal !== 'undefined') {
                                const row = form.closest('tr, .cart-item');
                                const subtotalCell = row && row.querySelector('.item-subtotal, .cart-item-subtotal');
                                if (subtotalCell) subtotalCell.textContent = data.item_subtotal;
                            }
                            if (typeof data.cart_total !== 'undefined') {
                                document.querySelectorAll('.cart-total-amount, #cart-total-amount').forEach(function (el) {
                                    el.textContent = data.cart_total;
                                });
                            }
                        } else {
                            // Parse updated HTML response and swap cart content & badge smoothly
                            const parser = new DOMParser();
                            const doc = parser.parseFromString(result.html, 'text/html');

                            const newCart = doc.querySelector('.cart-container');
                            const curCart = document.querySelector('.cart-container');
                            if (newCart && curCart) {
                                curCart.innerHTML = newCart.innerHTML;
                                initCartQuantityUpdates();
                                initConfirmDialogs();
                            }

                            const newBadge = doc.getElementById('cart-count-badge');
                            const curBadge = document.getElementById('cart-count-badge');
                            if (newBadge && curBadge) {
                                curBadge.textContent = newBadge.textContent;
                            }
                        }
                    })
                    .catch(function () {
                        // Graceful fallback to standard form submission
                        form.submit();
                    })
                    .finally(function () {
                        form.classList.remove('is-updating');
                    });
            }

            if (qtyInput) {
                qtyInput.addEventListener('change', function () {
                    const min = qtyInput.min !== '' ? parseInt(qtyInput.min, 10) : 1;
                    if (parseInt(qtyInput.value, 10) < min || Number.isNaN(parseInt(qtyInput.value, 10))) {
                        qtyInput.value = min;
                    }
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(submitCartFormAsync, 250);
                });
            }

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                clearTimeout(debounceTimer);
                submitCartFormAsync();
            });
        });
    }

    /* ----------------------------------------------------------------------
       5. Star Rating Interactive Selector for Reviews
       ---------------------------------------------------------------------- */
    function initStarRatings() {
        document.querySelectorAll('.star-rating').forEach(function (container) {
            // Skip static display-only star widgets
            if (container.hasAttribute('data-readonly')) return;

            const stars = Array.from(container.querySelectorAll('.star, label, .star-btn'));
            if (stars.length === 0) return;

            const radios = Array.from(container.querySelectorAll('input[type="radio"]'));
            const hiddenSelector = container.getAttribute('data-rating-input');
            const hiddenInput =
                (hiddenSelector && document.querySelector(hiddenSelector)) ||
                container.querySelector('input[type="hidden"]') ||
                (container.closest('form') && container.closest('form').querySelector('input[name="rating"]'));

            let selectedValue = 0;

            // Detect initial checked radio or hidden value
            const checkedRadio = radios.find(function (r) {
                return r.checked;
            });
            if (checkedRadio) {
                selectedValue = parseInt(checkedRadio.value, 10) || 0;
            } else if (hiddenInput && hiddenInput.value) {
                selectedValue = parseInt(hiddenInput.value, 10) || 0;
            }

            function renderStars(activeUpTo, className) {
                stars.forEach(function (star, idx) {
                    const value = parseInt(star.dataset.value, 10) || idx + 1;
                    star.classList.toggle(className, value <= activeUpTo);
                });
            }

            renderStars(selectedValue, 'active');

            stars.forEach(function (star, idx) {
                const value = parseInt(star.dataset.value, 10) || idx + 1;

                star.addEventListener('mouseenter', function () {
                    renderStars(value, 'hovered');
                });

                star.addEventListener('click', function (e) {
                    if (star.tagName !== 'LABEL') {
                        e.preventDefault();
                    }
                    selectedValue = value;
                    renderStars(selectedValue, 'active');

                    if (radios.length > 0) {
                        radios.forEach(function (radio) {
                            radio.checked = parseInt(radio.value, 10) === selectedValue;
                        });
                    }
                    if (hiddenInput && hiddenInput.type !== 'radio') {
                        hiddenInput.value = String(selectedValue);
                    }
                });
            });

            container.addEventListener('mouseleave', function () {
                renderStars(0, 'hovered');
                renderStars(selectedValue, 'active');
            });
        });
    }

    /* ----------------------------------------------------------------------
       6. Alert Auto-Dismiss After 5 Seconds
       ---------------------------------------------------------------------- */
    function initAlertAutoDismiss() {
        const alerts = document.querySelectorAll('.alert, .alert-success, .alert-danger, .alert-info, .alert-warning');

        alerts.forEach(function (alert) {
            if (alert.classList.contains('alert-persistent') || alert.dataset.persist === 'true') {
                return;
            }

            setTimeout(function () {
                alert.classList.add('is-dismissing');
                setTimeout(function () {
                    if (alert.parentNode) {
                        alert.parentNode.removeChild(alert);
                    }
                }, 400);
            }, 5000);
        });
    }

    /* ----------------------------------------------------------------------
       8. Confirm Delete Dialogs
       ---------------------------------------------------------------------- */
    function initConfirmDialogs() {
        document.querySelectorAll('.btn-remove, .confirm-delete, [data-confirm]').forEach(function (el) {
            if (el.dataset.confirmBound === 'true') return;
            el.dataset.confirmBound = 'true';

            const eventName = el.tagName === 'FORM' ? 'submit' : 'click';
            el.addEventListener(eventName, function (e) {
                const message =
                    el.getAttribute('data-confirm') ||
                    'Are you sure you want to delete this item? This action cannot be undone.';

                if (!window.confirm(message)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            });
        });
    }
})();
