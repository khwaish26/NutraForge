<?php
/**
 * Shopping Cart Action Handler
 *
 * Handles add, update, and remove cart operations via POST or GET requests.
 * Requires an authenticated customer session and redirects back to the
 * referring page or cart.php.
 */

require_once __DIR__ . '/config/session.php';

redirectIfNotLoggedIn();

$pdo = require __DIR__ . '/config/database.php';
$userId = getCurrentUserId();

// Support both POST and GET inputs
$action = strtolower(trim((string) ($_POST['action'] ?? $_GET['action'] ?? '')));
if ($action === '' && (isset($_POST['product_id']) || isset($_GET['product_id']))) {
    $action = 'add';
}

$rawProductId = $_POST['product_id'] ?? $_GET['product_id'] ?? null;
$rawCartId    = $_POST['cart_id'] ?? $_GET['cart_id'] ?? null;
$rawQuantity  = $_POST['quantity'] ?? $_GET['quantity'] ?? null;

$productId = ($rawProductId !== null && filter_var($rawProductId, FILTER_VALIDATE_INT) !== false)
    ? (int) $rawProductId
    : 0;
$cartId = ($rawCartId !== null && filter_var($rawCartId, FILTER_VALIDATE_INT) !== false)
    ? (int) $rawCartId
    : 0;
$quantity = ($rawQuantity !== null && filter_var($rawQuantity, FILTER_VALIDATE_INT) !== false)
    ? (int) $rawQuantity
    : null;

try {
    switch ($action) {
        case 'add':
            if ($productId <= 0) {
                $_SESSION['cart_error'] = 'Invalid product selected.';
                break;
            }

            $addQty = ($quantity !== null && $quantity > 0) ? $quantity : 1;

            $productStmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ?');
            $productStmt->execute([$productId]);
            $product = $productStmt->fetch();

            if (!$product) {
                $_SESSION['cart_error'] = 'The selected product could not be found.';
                break;
            }

            $availableStock = (int) $product['stock'];
            if ($availableStock <= 0) {
                $_SESSION['cart_error'] = $product['name'] . ' is currently out of stock.';
                break;
            }

            $existingStmt = $pdo->prepare(
                'SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?'
            );
            $existingStmt->execute([$userId, $productId]);
            $existingItem = $existingStmt->fetch();

            if ($existingItem) {
                $newQuantity = (int) $existingItem['quantity'] + $addQty;
                if ($newQuantity > $availableStock) {
                    $newQuantity = $availableStock;
                    $_SESSION['cart_success'] = sprintf(
                        'Updated %s quantity to maximum available stock (%d).',
                        $product['name'],
                        $availableStock
                    );
                } else {
                    $_SESSION['cart_success'] = sprintf(
                        'Updated %s quantity in your cart.',
                        $product['name']
                    );
                }

                $updateStmt = $pdo->prepare(
                    'UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?'
                );
                $updateStmt->execute([$newQuantity, (int) $existingItem['id'], $userId]);
            } else {
                $insertQty = min($addQty, $availableStock);
                $insertStmt = $pdo->prepare(
                    'INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)'
                );
                $insertStmt->execute([$userId, $productId, $insertQty]);

                if ($addQty > $availableStock) {
                    $_SESSION['cart_success'] = sprintf(
                        'Added %s to your cart (adjusted to available stock: %d).',
                        $product['name'],
                        $availableStock
                    );
                } else {
                    $_SESSION['cart_success'] = sprintf(
                        'Added %s to your cart.',
                        $product['name']
                    );
                }
            }
            break;

        case 'update':
            if ($cartId <= 0 || $quantity === null) {
                $_SESSION['cart_error'] = 'Invalid cart update request.';
                break;
            }

            if ($quantity <= 0) {
                $deleteStmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
                $deleteStmt->execute([$cartId, $userId]);
                $_SESSION['cart_success'] = 'Item removed from your cart.';
                break;
            }

            $itemStmt = $pdo->prepare(
                'SELECT c.id, p.name, p.stock
                 FROM cart c
                 INNER JOIN products p ON c.product_id = p.id
                 WHERE c.id = ? AND c.user_id = ?'
            );
            $itemStmt->execute([$cartId, $userId]);
            $cartItem = $itemStmt->fetch();

            if (!$cartItem) {
                $_SESSION['cart_error'] = 'Cart item not found.';
                break;
            }

            $availableStock = (int) $cartItem['stock'];
            if ($availableStock <= 0) {
                $deleteStmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
                $deleteStmt->execute([$cartId, $userId]);
                $_SESSION['cart_error'] = $cartItem['name'] . ' is out of stock and was removed from your cart.';
                break;
            }

            $finalQty = min($quantity, $availableStock);
            $updateStmt = $pdo->prepare('UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?');
            $updateStmt->execute([$finalQty, $cartId, $userId]);

            if ($quantity > $availableStock) {
                $_SESSION['cart_success'] = sprintf(
                    'Quantity for %s adjusted to available stock (%d).',
                    $cartItem['name'],
                    $availableStock
                );
            } else {
                $_SESSION['cart_success'] = 'Cart quantity updated.';
            }
            break;

        case 'remove':
        case 'delete':
            if ($cartId <= 0) {
                $_SESSION['cart_error'] = 'Invalid cart item specified.';
                break;
            }

            $deleteStmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
            $deleteStmt->execute([$cartId, $userId]);

            if ($deleteStmt->rowCount() > 0) {
                $_SESSION['cart_success'] = 'Item removed from your cart.';
            } else {
                $_SESSION['cart_error'] = 'Cart item could not be found.';
            }
            break;

        default:
            $_SESSION['cart_error'] = 'Unsupported cart action.';
            break;
    }
} catch (PDOException $e) {
    error_log('Cart action failed: ' . $e->getMessage());
    $_SESSION['cart_error'] = 'A database error occurred while updating your cart. Please try again.';
}

// Redirect safely back to referring page (same host) or cart.php
$redirectTarget = '/cart.php';
if (!empty($_SERVER['HTTP_REFERER'])) {
    $referer = $_SERVER['HTTP_REFERER'];
    $refererParts = parse_url($referer);
    $currentHost = $_SERVER['HTTP_HOST'] ?? '';

    if (
        is_array($refererParts)
        && (!isset($refererParts['host']) || strcasecmp($refererParts['host'], $currentHost) === 0)
    ) {
        $path = $refererParts['path'] ?? '/cart.php';
        $query = isset($refererParts['query']) ? '?' . $refererParts['query'] : '';
        $redirectTarget = $path . $query;
    }
}

header('Location: ' . $redirectTarget);
exit;
