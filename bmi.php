<?php
/**
 * NutraForge BMI Calculator Page
 *
 * Computes Body Mass Index (BMI) server-side, classifies the result,
 * persists records for authenticated users in `bmi_records`, displays
 * visual scale & tailored health tips, and lists past BMI history.
 */

require_once __DIR__ . '/config/session.php';
$pdo = require __DIR__ . '/config/database.php';

$pageTitle = 'BMI Calculator - NutraForge';

$activityLabels = [
    'sedentary'   => 'Sedentary (Little or no exercise)',
    'light'       => 'Lightly Active (Light exercise 1–3 days/week)',
    'moderate'    => 'Moderately Active (Moderate exercise 3–5 days/week)',
    'active'      => 'Active (Hard exercise 6–7 days/week)',
    'very_active' => 'Very Active (Intense daily training or physical job)',
];

$shortActivityLabels = [
    'sedentary'   => 'Sedentary',
    'light'       => 'Lightly Active',
    'moderate'    => 'Moderately Active',
    'active'      => 'Active',
    'very_active' => 'Very Active',
];

/**
 * Classify a BMI value into category metadata and tailored health tips.
 *
 * @param float $bmi Calculated BMI value.
 * @return array{category: string, slug: string, range: string, summary: string, tips: string[]}
 */
function classifyBmi(float $bmi): array
{
    if ($bmi < 18.5) {
        return [
            'category' => 'Underweight',
            'slug'     => 'underweight',
            'range'    => 'Below 18.5',
            'summary'  => 'Your BMI indicates you are below the standard healthy weight range for your height.',
            'tips'     => [
                'Focus on nutrient-dense, calorie-rich whole foods such as nuts, seeds, avocados, whole grains, and healthy oils.',
                'Include 1.4–1.8g of protein per kg of body weight daily to support lean muscle gain rather than empty calories.',
                'Eat 5–6 smaller balanced meals throughout the day and add strength/resistance training 3 times per week.',
                'Consider whey or plant protein shakes between meals and consult a healthcare professional if weight loss was unintended.',
            ],
        ];
    }

    if ($bmi < 25.0) {
        return [
            'category' => 'Normal',
            'slug'     => 'normal',
            'range'    => '18.5 – 24.9',
            'summary'  => 'Great job! Your BMI falls within the healthy weight range for your height.',
            'tips'     => [
                'Maintain your balance with whole-food meals rich in lean proteins, complex carbohydrates, fiber, and healthy fats.',
                'Aim for at least 150 minutes of moderate aerobic exercise plus 2 days of strength training each week.',
                'Stay well hydrated (2.5–3.5 liters of water daily) and prioritize 7–8 hours of quality sleep for metabolic health.',
                'Monitor body composition and daily micronutrients to sustain energy, immunity, and long-term fitness.',
            ],
        ];
    }

    if ($bmi < 30.0) {
        return [
            'category' => 'Overweight',
            'slug'     => 'overweight',
            'range'    => '25.0 – 29.9',
            'summary'  => 'Your BMI is slightly above the standard healthy range. Gradual lifestyle adjustments can help.',
            'tips'     => [
                'Create a modest, sustainable calorie deficit (300–500 kcal/day) by reducing refined sugars and ultra-processed snacks.',
                'Prioritize high-protein, high-fiber meals (vegetables, legumes, lean meats, oats) to boost satiety and preserve muscle.',
                'Combine brisk walking or cycling (30–45 minutes daily) with full-body resistance workouts 2–3 times weekly.',
                'Track portion sizes, manage daily stress, and aim for consistent meal timings to support healthy fat loss.',
            ],
        ];
    }

    return [
        'category' => 'Obese',
        'slug'     => 'obese',
        'range'    => '30.0 and above',
        'summary'  => 'Your BMI falls in the obese range, which increases long-term cardiovascular and metabolic risk.',
        'tips'     => [
            'Adopt a structured, sustainable nutrition plan centered on whole vegetables, lean proteins, and controlled carbohydrate portions.',
            'Start with low-impact daily movement such as walking, swimming, or stationary cycling to protect joints while building stamina.',
            'Eliminate sugary beverages and deep-fried foods, and replace snacks with high-fiber, nutrient-dense alternatives.',
            'Consult a doctor or registered dietitian for a personalized health screening and medically supervised weight management plan.',
        ],
    ];
}

/**
 * Map a BMI value onto a 0–100 percentage across the 4 equal-width scale segments.
 *
 * Segments:
 *   0%–25%:   Underweight (< 18.5)
 *   25%–50%:  Normal (18.5 – 24.9)
 *   50%–75%:  Overweight (25.0 – 29.9)
 *   75%–100%: Obese (>= 30.0)
 *
 * @param float $bmi
 * @return float
 */
function calculateBmiScalePosition(float $bmi): float
{
    if ($bmi < 18.5) {
        $pct = (($bmi - 12.0) / (18.5 - 12.0)) * 25.0;
        return round(max(2.0, min(24.0, $pct)), 2);
    }
    if ($bmi < 25.0) {
        $pct = 25.0 + (($bmi - 18.5) / (25.0 - 18.5)) * 25.0;
        return round(max(25.5, min(49.5, $pct)), 2);
    }
    if ($bmi < 30.0) {
        $pct = 50.0 + (($bmi - 25.0) / (30.0 - 25.0)) * 25.0;
        return round(max(50.5, min(74.5, $pct)), 2);
    }
    $pct = 75.0 + (($bmi - 30.0) / 10.0) * 25.0;
    return round(max(75.5, min(98.0, $pct)), 2);
}

$formData = [
    'height'         => '',
    'weight'         => '',
    'age'            => '',
    'gender'         => '',
    'activity_level' => '',
];

$errors = [];
$bmiResult = null;
$recordSaved = false;
$savedRecordId = null;
$dbNotice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['height']         = trim((string) ($_POST['height'] ?? ''));
    $formData['weight']         = trim((string) ($_POST['weight'] ?? ''));
    $formData['age']            = trim((string) ($_POST['age'] ?? ''));
    $formData['gender']         = trim((string) ($_POST['gender'] ?? ''));
    $formData['activity_level'] = trim((string) ($_POST['activity_level'] ?? ''));

    $heightVal = filter_var($formData['height'], FILTER_VALIDATE_FLOAT);
    $weightVal = filter_var($formData['weight'], FILTER_VALIDATE_FLOAT);
    $ageVal    = filter_var($formData['age'], FILTER_VALIDATE_INT);

    if ($heightVal === false || $heightVal < 50 || $heightVal > 300) {
        $errors[] = 'Please enter a valid height between 50 cm and 300 cm.';
    }

    if ($weightVal === false || $weightVal < 10 || $weightVal > 500) {
        $errors[] = 'Please enter a valid weight between 10 kg and 500 kg.';
    }

    if ($ageVal === false || $ageVal < 5 || $ageVal > 120) {
        $errors[] = 'Please enter a valid age between 5 and 120 years.';
    }

    if (!in_array($formData['gender'], ['male', 'female'], true)) {
        $errors[] = 'Please select your gender (Male or Female).';
    }

    if (!array_key_exists($formData['activity_level'], $activityLabels)) {
        $errors[] = 'Please select a valid activity level.';
    }

    if (empty($errors)) {
        $heightMeters = $heightVal / 100.0;
        $bmiValue     = round($weightVal / ($heightMeters * $heightMeters), 2);
        $classification = classifyBmi($bmiValue);
        $scalePosition  = calculateBmiScalePosition($bmiValue);

        $minHealthyWeight = round(18.5 * ($heightMeters * $heightMeters), 1);
        $maxHealthyWeight = round(24.9 * ($heightMeters * $heightMeters), 1);

        $bmiResult = [
            'bmi'                => $bmiValue,
            'height'             => round($heightVal, 2),
            'weight'             => round($weightVal, 2),
            'age'                => $ageVal,
            'gender'             => $formData['gender'],
            'activity_level'     => $formData['activity_level'],
            'category'           => $classification['category'],
            'slug'               => $classification['slug'],
            'range'              => $classification['range'],
            'summary'            => $classification['summary'],
            'tips'               => $classification['tips'],
            'scale_percent'      => $scalePosition,
            'min_healthy_weight' => $minHealthyWeight,
            'max_healthy_weight' => $maxHealthyWeight,
        ];

        if (isLoggedIn()) {
            try {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO bmi_records (user_id, height, weight, age, gender, activity_level, bmi_value, category)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insertStmt->execute([
                    getCurrentUserId(),
                    round($heightVal, 2),
                    round($weightVal, 2),
                    $ageVal,
                    $formData['gender'],
                    $formData['activity_level'],
                    $bmiValue,
                    $classification['category'],
                ]);
                $savedRecordId = (int) $pdo->lastInsertId();
                $recordSaved = true;
            } catch (PDOException $e) {
                error_log('Failed to save BMI record: ' . $e->getMessage());
                $dbNotice = 'Your BMI was calculated, but we could not save it to your history right now.';
            }
        }
    }
}

$bmiHistory = [];
if (isLoggedIn()) {
    try {
        $historyStmt = $pdo->prepare(
            'SELECT id, height, weight, age, gender, activity_level, bmi_value, category, created_at
             FROM bmi_records
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 20'
        );
        $historyStmt->execute([getCurrentUserId()]);
        $bmiHistory = $historyStmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Failed to load BMI history: ' . $e->getMessage());
    }
}

include __DIR__ . '/includes/header.php';
?>

<style>
.bmi-container {
    max-width: 1120px;
    margin: 2rem auto 3.5rem;
    padding: 0 1.25rem;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;
    color: #1e293b;
}

.bmi-header {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 0.85fr);
    gap: 1.75rem;
    align-items: center;
    background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 60%, #eff6ff 100%);
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 1.75rem 2rem;
    margin-bottom: 2rem;
}

.bmi-header-text {
    text-align: left;
}

.bmi-header h1 {
    font-size: 2.15rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 0.5rem;
}

.bmi-header p {
    color: #475569;
    font-size: 1.02rem;
    max-width: 640px;
    margin: 0;
    line-height: 1.55;
}

.bmi-header-visual {
    border-radius: 12px;
    overflow: hidden;
    aspect-ratio: 16 / 10;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.1);
}

.bmi-header-visual img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

@media (max-width: 768px) {
    .bmi-header {
        grid-template-columns: 1fr;
        padding: 1.35rem;
    }
}

.bmi-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
    gap: 1.75rem;
    align-items: start;
}

@media (max-width: 860px) {
    .bmi-layout {
        grid-template-columns: 1fr;
    }
}

.bmi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.75rem;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
}

.bmi-card h2 {
    margin: 0 0 1.25rem;
    font-size: 1.35rem;
    color: #0f172a;
}

.bmi-alert {
    padding: 0.9rem 1rem;
    border-radius: 10px;
    margin-bottom: 1.25rem;
    font-size: 0.95rem;
    line-height: 1.45;
}

.bmi-alert-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.bmi-alert-error ul {
    margin: 0.35rem 0 0 1.2rem;
    padding: 0;
}

.bmi-alert-success {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
}

.bmi-alert-warning {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
}

.bmi-form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
}

@media (max-width: 520px) {
    .bmi-form-grid {
        grid-template-columns: 1fr;
    }
}

.bmi-field {
    margin-bottom: 1rem;
}

.bmi-field-full {
    grid-column: 1 / -1;
}

.bmi-field label,
.bmi-field-label {
    display: block;
    font-weight: 600;
    font-size: 0.92rem;
    color: #334155;
    margin-bottom: 0.4rem;
}

.bmi-field input[type="number"],
.bmi-field select {
    width: 100%;
    padding: 0.7rem 0.85rem;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.98rem;
    color: #0f172a;
    background: #f8fafc;
    box-sizing: border-box;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.bmi-field input[type="number"]:focus,
.bmi-field select:focus {
    outline: none;
    border-color: #16a34a;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.15);
}

.bmi-radio-group {
    display: flex;
    gap: 0.75rem;
}

.bmi-radio-option {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.68rem 0.85rem;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #f8fafc;
    cursor: pointer;
    font-weight: 500;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}

.bmi-radio-option input[type="radio"] {
    accent-color: #16a34a;
    width: 1rem;
    height: 1rem;
    margin: 0;
}

.bmi-radio-option:has(input:checked) {
    border-color: #16a34a;
    background: #f0fdf4;
    color: #14532d;
}

.bmi-live-preview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    margin: 0.25rem 0 1.15rem;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px dashed #cbd5e1;
}

.bmi-live-preview-label {
    font-size: 0.85rem;
    color: #475569;
}

.bmi-live-preview-label strong {
    display: block;
    color: #0f172a;
    font-size: 0.92rem;
}

.bmi-live-preview-value {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 700;
    font-size: 1.2rem;
    color: #0f172a;
}

.bmi-submit-btn {
    width: 100%;
    padding: 0.85rem 1.25rem;
    border: none;
    border-radius: 10px;
    background: linear-gradient(135deg, #16a34a, #15803d);
    color: #ffffff;
    font-size: 1.02rem;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.12s ease, box-shadow 0.15s ease;
}

.bmi-submit-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(22, 163, 74, 0.25);
}

/* Result Panel */
.bmi-result-hero {
    text-align: center;
    padding: 1.25rem 1rem 1.5rem;
    border-bottom: 1px solid #e2e8f0;
    margin-bottom: 1.5rem;
}

.bmi-result-kicker {
    text-transform: uppercase;
    letter-spacing: 0.08em;
    font-size: 0.78rem;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 0.35rem;
}

.bmi-value-display {
    font-size: 3.4rem;
    font-weight: 800;
    line-height: 1.05;
    color: #0f172a;
    margin: 0.2rem 0 0.75rem;
}

.bmi-category-badge {
    display: inline-block;
    padding: 0.38rem 1rem;
    border-radius: 999px;
    font-size: 0.95rem;
    font-weight: 700;
    letter-spacing: 0.02em;
}

/* Required category color coding */
.bmi-category-underweight {
    background-color: #fef9c3;
    color: #854d0e;
    border: 1px solid #facc15;
}

.bmi-category-normal {
    background-color: #dcfce7;
    color: #166534;
    border: 1px solid #4ade80;
}

.bmi-category-overweight {
    background-color: #fef9c3;
    color: #854d0e;
    border: 1px solid #facc15;
}

.bmi-category-obese {
    background-color: #fee2e2;
    color: #991b1b;
    border: 1px solid #f87171;
}

.bmi-result-summary {
    color: #475569;
    margin: 0.85rem auto 0;
    font-size: 0.96rem;
    line-height: 1.5;
    max-width: 480px;
}

.bmi-healthy-range {
    margin-top: 0.65rem;
    font-size: 0.9rem;
    color: #334155;
}

/* BMI Scale / Meter */
.bmi-scale {
    margin: 1.5rem 0;
}

.bmi-scale-header {
    display: flex;
    justify-content: space-between;
    font-size: 0.86rem;
    font-weight: 600;
    color: #475569;
    margin-bottom: 0.55rem;
}

.bmi-scale-track {
    position: relative;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    height: 18px;
    border-radius: 999px;
    overflow: visible;
    box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.12);
}

.bmi-scale-segment {
    height: 100%;
}

.bmi-scale-segment:first-child {
    border-top-left-radius: 999px;
    border-bottom-left-radius: 999px;
}

.bmi-scale-segment:last-child {
    border-top-right-radius: 999px;
    border-bottom-right-radius: 999px;
}

.bmi-seg-underweight { background: #facc15; }
.bmi-seg-normal      { background: #22c55e; }
.bmi-seg-overweight  { background: #eab308; }
.bmi-seg-obese       { background: #ef4444; }

.bmi-scale-marker {
    position: absolute;
    top: -6px;
    transform: translateX(-50%);
    width: 14px;
    height: 30px;
    background: #0f172a;
    border: 2px solid #ffffff;
    border-radius: 6px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.35);
    transition: left 0.25s ease;
}

.bmi-scale-labels {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    text-align: center;
    margin-top: 0.6rem;
    font-size: 0.78rem;
    color: #475569;
    gap: 0.25rem;
}

.bmi-scale-labels strong {
    display: block;
    color: #0f172a;
}

.bmi-tips {
    margin-top: 1.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid #e2e8f0;
}

.bmi-tips h3 {
    margin: 0 0 0.75rem;
    font-size: 1.05rem;
    color: #0f172a;
}

.bmi-tips ul {
    margin: 0;
    padding-left: 1.25rem;
    color: #334155;
    line-height: 1.55;
    font-size: 0.94rem;
}

.bmi-tips li + li {
    margin-top: 0.45rem;
}

.bmi-result-actions {
    margin-top: 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.bmi-diet-cta {
    display: block;
    text-align: center;
    text-decoration: none;
    padding: 0.9rem 1.25rem;
    border-radius: 10px;
    background: #0f172a;
    color: #ffffff;
    font-weight: 600;
    font-size: 0.98rem;
    transition: background-color 0.15s ease, transform 0.12s ease;
}

.bmi-diet-cta:hover {
    background: #1e293b;
    transform: translateY(-1px);
}

.bmi-guest-note {
    font-size: 0.88rem;
    color: #475569;
    text-align: center;
    margin: 0;
}

.bmi-guest-note a {
    color: #16a34a;
    font-weight: 600;
    text-decoration: none;
}

.bmi-guest-note a:hover {
    text-decoration: underline;
}

.bmi-placeholder {
    text-align: center;
    padding: 2rem 1rem;
    color: #475569;
}

.bmi-placeholder h3 {
    color: #0f172a;
    margin-top: 0;
}

.bmi-reference-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1.25rem;
    font-size: 0.9rem;
    text-align: left;
}

.bmi-reference-table th,
.bmi-reference-table td {
    padding: 0.65rem 0.75rem;
    border-bottom: 1px solid #e2e8f0;
}

.bmi-reference-table th {
    color: #475569;
    font-weight: 600;
}

/* History Section */
.bmi-history {
    margin-top: 2.25rem;
}

.bmi-history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-bottom: 1rem;
}

.bmi-history-header h2 {
    margin: 0;
}

.bmi-history-count {
    font-size: 0.88rem;
    color: #64748b;
}

.bmi-table-wrap {
    overflow-x: auto;
}

.bmi-history-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.92rem;
}

.bmi-history-table th,
.bmi-history-table td {
    padding: 0.75rem 0.85rem;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    white-space: nowrap;
}

.bmi-history-table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 600;
    font-size: 0.84rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.bmi-history-table tbody tr:hover {
    background: #f8fafc;
}

.bmi-history-empty {
    color: #64748b;
    margin: 0.5rem 0 0;
    font-size: 0.95rem;
}
</style>

<section class="bmi-container">
    <div class="bmi-header">
        <div class="bmi-header-text">
            <h1>BMI Calculator &amp; Body Assessment</h1>
            <p>
                Enter your body metrics below to calculate your Body Mass Index, see where you fall on the health scale,
                and unlock tailored nutrition guidance.
            </p>
        </div>
        <div class="bmi-header-visual">
            <img src="/assets/images/sections/bmi-wellness.jpg" alt="Active outdoor wellness and fitness">
        </div>
    </div>

    <div class="bmi-layout">
        <!-- Calculator Form -->
        <div class="bmi-card">
            <h2>Your Body Metrics</h2>

            <?php if (!empty($errors)): ?>
                <div class="bmi-alert bmi-alert-error" role="alert">
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($recordSaved): ?>
                <div class="bmi-alert bmi-alert-success" role="status">
                    Your BMI record has been saved to your profile history.
                </div>
            <?php elseif ($dbNotice !== ''): ?>
                <div class="bmi-alert bmi-alert-warning" role="status">
                    <?php echo htmlspecialchars($dbNotice, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="/bmi.php" class="bmi-form" id="bmi-calculator-form" novalidate>
                <div class="bmi-form-grid">
                    <div class="bmi-field">
                        <label for="bmi-height">Height (cm)</label>
                        <input
                            type="number"
                            id="bmi-height"
                            name="height"
                            min="50"
                            max="300"
                            step="0.1"
                            placeholder="e.g. 172"
                            value="<?php echo htmlspecialchars($formData['height'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="bmi-field">
                        <label for="bmi-weight">Weight (kg)</label>
                        <input
                            type="number"
                            id="bmi-weight"
                            name="weight"
                            min="10"
                            max="500"
                            step="0.1"
                            placeholder="e.g. 68.5"
                            value="<?php echo htmlspecialchars($formData['weight'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="bmi-field">
                        <label for="bmi-age">Age (years)</label>
                        <input
                            type="number"
                            id="bmi-age"
                            name="age"
                            min="5"
                            max="120"
                            step="1"
                            placeholder="e.g. 28"
                            value="<?php echo htmlspecialchars($formData['age'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="bmi-field">
                        <span class="bmi-field-label">Gender</span>
                        <div class="bmi-radio-group" role="radiogroup" aria-label="Gender">
                            <label class="bmi-radio-option">
                                <input
                                    type="radio"
                                    name="gender"
                                    value="male"
                                    <?php echo $formData['gender'] === 'male' ? 'checked' : ''; ?>
                                    required
                                >
                                <span>Male</span>
                            </label>
                            <label class="bmi-radio-option">
                                <input
                                    type="radio"
                                    name="gender"
                                    value="female"
                                    <?php echo $formData['gender'] === 'female' ? 'checked' : ''; ?>
                                    required
                                >
                                <span>Female</span>
                            </label>
                        </div>
                    </div>

                    <div class="bmi-field bmi-field-full">
                        <label for="bmi-activity">Activity Level</label>
                        <select id="bmi-activity" name="activity_level" required>
                            <option value="">-- Select Activity Level --</option>
                            <?php foreach ($activityLabels as $value => $label): ?>
                                <option
                                    value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo $formData['activity_level'] === $value ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="bmi-submit-btn">Calculate BMI</button>
            </form>
        </div>

        <!-- Result Card -->
        <div class="bmi-card bmi-result">
            <?php if ($bmiResult !== null): ?>
                <div class="bmi-result-hero">
                    <div class="bmi-result-kicker">Your Calculated BMI</div>
                    <div class="bmi-value-display">
                        <?php echo number_format($bmiResult['bmi'], 2); ?>
                    </div>
                    <span class="bmi-category-badge bmi-category-<?php echo htmlspecialchars($bmiResult['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($bmiResult['category'], ENT_QUOTES, 'UTF-8'); ?>
                        (<?php echo htmlspecialchars($bmiResult['range'], ENT_QUOTES, 'UTF-8'); ?>)
                    </span>
                    <p class="bmi-result-summary">
                        <?php echo htmlspecialchars($bmiResult['summary'], ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p class="bmi-healthy-range">
                        Healthy weight range for <?php echo htmlspecialchars((string) $bmiResult['height'], ENT_QUOTES, 'UTF-8'); ?> cm:
                        <strong>
                            <?php echo number_format($bmiResult['min_healthy_weight'], 1); ?> kg –
                            <?php echo number_format($bmiResult['max_healthy_weight'], 1); ?> kg
                        </strong>
                    </p>
                </div>

                <!-- BMI Scale / Meter Visual -->
                <div class="bmi-scale" aria-label="BMI Scale">
                    <div class="bmi-scale-header">
                        <span>BMI Scale Indicator</span>
                        <span><?php echo number_format($bmiResult['bmi'], 2); ?> kg/m&sup2;</span>
                    </div>
                    <div class="bmi-scale-track">
                        <div class="bmi-scale-segment bmi-seg-underweight" title="Underweight: < 18.5"></div>
                        <div class="bmi-scale-segment bmi-seg-normal" title="Normal: 18.5 - 24.9"></div>
                        <div class="bmi-scale-segment bmi-seg-overweight" title="Overweight: 25.0 - 29.9"></div>
                        <div class="bmi-scale-segment bmi-seg-obese" title="Obese: >= 30.0"></div>
                        <div
                            class="bmi-scale-marker"
                            style="left: <?php echo htmlspecialchars((string) $bmiResult['scale_percent'], ENT_QUOTES, 'UTF-8'); ?>%;"
                            title="Your BMI: <?php echo number_format($bmiResult['bmi'], 2); ?>"
                        ></div>
                    </div>
                    <div class="bmi-scale-labels">
                        <div><strong>Underweight</strong>&lt; 18.5</div>
                        <div><strong>Normal</strong>18.5 – 24.9</div>
                        <div><strong>Overweight</strong>25.0 – 29.9</div>
                        <div><strong>Obese</strong>&ge; 30.0</div>
                    </div>
                </div>

                <!-- Tailored Health Tips -->
                <div class="bmi-tips">
                    <h3>Recommended Health Tips (<?php echo htmlspecialchars($bmiResult['category'], ENT_QUOTES, 'UTF-8'); ?>)</h3>
                    <ul>
                        <?php foreach ($bmiResult['tips'] as $tip): ?>
                            <li><?php echo htmlspecialchars($tip, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="bmi-result-actions">
                    <?php
                    $dietUrl = '/diet.php';
                    if ($savedRecordId !== null) {
                        $dietUrl .= '?bmi_record_id=' . $savedRecordId;
                    }
                    ?>
                    <a href="<?php echo htmlspecialchars($dietUrl, ENT_QUOTES, 'UTF-8'); ?>" class="bmi-diet-cta">
                        Get personalized diet plan based on your BMI
                    </a>

                    <?php if (!isLoggedIn()): ?>
                        <p class="bmi-guest-note">
                            <a href="/login.php">Login</a> or <a href="/register.php">Register</a> to save your BMI assessments and track progress over time.
                        </p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="bmi-placeholder">
                    <h3>BMI Classification Guide</h3>
                    <p>
                        Submit your height, weight, age, gender, and activity level to receive your official BMI score,
                        visual meter placement, and actionable wellness recommendations.
                    </p>

                    <div class="bmi-scale" aria-hidden="true">
                        <div class="bmi-scale-track">
                            <div class="bmi-scale-segment bmi-seg-underweight"></div>
                            <div class="bmi-scale-segment bmi-seg-normal"></div>
                            <div class="bmi-scale-segment bmi-seg-overweight"></div>
                            <div class="bmi-scale-segment bmi-seg-obese"></div>
                        </div>
                        <div class="bmi-scale-labels">
                            <div><strong>Underweight</strong>&lt; 18.5</div>
                            <div><strong>Normal</strong>18.5 – 24.9</div>
                            <div><strong>Overweight</strong>25.0 – 29.9</div>
                            <div><strong>Obese</strong>&ge; 30.0</div>
                        </div>
                    </div>

                    <table class="bmi-reference-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>BMI Range (kg/m&sup2;)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="bmi-category-badge bmi-category-underweight">Underweight</span></td>
                                <td>Below 18.5</td>
                            </tr>
                            <tr>
                                <td><span class="bmi-category-badge bmi-category-normal">Normal</span></td>
                                <td>18.5 – 24.9</td>
                            </tr>
                            <tr>
                                <td><span class="bmi-category-badge bmi-category-overweight">Overweight</span></td>
                                <td>25.0 – 29.9</td>
                            </tr>
                            <tr>
                                <td><span class="bmi-category-badge bmi-category-obese">Obese</span></td>
                                <td>30.0 and above</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="bmi-result-actions">
                        <a href="/diet.php" class="bmi-diet-cta">
                            Get personalized diet plan based on your BMI
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isLoggedIn()): ?>
        <section class="bmi-card bmi-history" aria-label="BMI History">
            <div class="bmi-history-header">
                <h2>Your BMI History</h2>
                <span class="bmi-history-count">
                    <?php echo count($bmiHistory); ?> recent <?php echo count($bmiHistory) === 1 ? 'record' : 'records'; ?>
                </span>
            </div>

            <?php if (!empty($bmiHistory)): ?>
                <div class="bmi-table-wrap">
                    <table class="bmi-history-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Height</th>
                                <th>Weight</th>
                                <th>Age / Gender</th>
                                <th>Activity Level</th>
                                <th>BMI</th>
                                <th>Category</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bmiHistory as $record): ?>
                                <?php
                                $catRaw  = (string) $record['category'];
                                $catSlug = strtolower($catRaw);
                                if (!in_array($catSlug, ['underweight', 'normal', 'overweight', 'obese'], true)) {
                                    $catSlug = 'normal';
                                }
                                $actKey   = (string) $record['activity_level'];
                                $actLabel = $shortActivityLabels[$actKey] ?? ucfirst($actKey);
                                $dateStr  = date('d M Y, h:i A', strtotime((string) $record['created_at']));
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo number_format((float) $record['height'], 1); ?> cm</td>
                                    <td><?php echo number_format((float) $record['weight'], 1); ?> kg</td>
                                    <td>
                                        <?php echo (int) $record['age']; ?> yrs /
                                        <?php echo htmlspecialchars(ucfirst((string) $record['gender']), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($actLabel, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><strong><?php echo number_format((float) $record['bmi_value'], 2); ?></strong></td>
                                    <td>
                                        <span class="bmi-category-badge bmi-category-<?php echo htmlspecialchars($catSlug, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($catRaw, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/diet.php?bmi_record_id=<?php echo (int) $record['id']; ?>">
                                            Generate Diet Plan
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="bmi-history-empty">
                    No BMI records saved yet. Calculate your BMI above to start tracking your progress!
                </p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
