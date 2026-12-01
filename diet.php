<?php
/**
 * AI-Based Diet Generator Page
 *
 * Integrates with the Python ML diet recommendation engine (ml/diet_generator.py)
 * to generate personalized Indian meal plans based on BMI, age, gender, activity level,
 * fitness goal, and dietary preference. Saves plans to MySQL for logged-in users.
 */

require_once __DIR__ . '/config/session.php';
$pdo = require __DIR__ . '/config/database.php';

$pageTitle = 'AI Diet Generator - NutraForge';

// Allowed option sets for strict validation
$allowedGenders = ['male', 'female'];
$allowedActivities = [
    'sedentary'   => 'Sedentary (Little or no exercise)',
    'light'       => 'Lightly Active (1-3 days/week)',
    'moderate'    => 'Moderately Active (3-5 days/week)',
    'active'      => 'Active (6-7 days/week)',
    'very_active' => 'Very Active (Intense daily training)',
];
$allowedGoals = [
    'weight_loss' => 'Weight Loss',
    'weight_gain' => 'Weight Gain',
    'maintain'    => 'Maintain Weight',
];
$allowedDiets = [
    'vegetarian'     => 'Vegetarian',
    'non_vegetarian' => 'Non-Vegetarian',
];

/**
 * Locate a working Python 3 executable on Windows or Unix-like systems.
 *
 * @return string|null Command prefix (ready for shell execution) or null if unavailable.
 */
function findPythonExecutable(): ?string
{
    if (!function_exists('exec')) {
        return null;
    }

    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (in_array('exec', $disabled, true)) {
        return null;
    }

    $candidates = ['python', 'python3', 'py -3'];
    if (PHP_OS_FAMILY === 'Windows') {
        $candidates = array_merge($candidates, [
            'C:\\Python313\\python.exe',
            'C:\\Python312\\python.exe',
            'C:\\Python311\\python.exe',
            'C:\\Python310\\python.exe',
            'C:\\Python39\\python.exe',
        ]);
    } else {
        $candidates = array_merge($candidates, [
            '/usr/bin/python3',
            '/usr/local/bin/python3',
        ]);
    }

    foreach ($candidates as $candidate) {
        $isAbsolutePath = strpos($candidate, '\\') !== false || strpos($candidate, '/') === 0;
        if ($isAbsolutePath) {
            if (!is_file($candidate)) {
                continue;
            }
            $cmdPrefix = escapeshellarg($candidate);
        } else {
            $cmdPrefix = $candidate;
        }

        $out = [];
        $code = 1;
        @exec($cmdPrefix . ' --version 2>&1', $out, $code);
        $joined = trim(implode(' ', $out));
        if ($code === 0 && preg_match('/^Python\s+\d+\.\d+/i', $joined)) {
            return $cmdPrefix;
        }
    }

    return null;
}

/**
 * Classify BMI value into standard category label (max 20 chars for DB compatibility).
 */
function classifyBmiLabel(float $bmi): string
{
    if ($bmi < 18.5) {
        return 'Underweight';
    }
    if ($bmi < 25.0) {
        return 'Normal';
    }
    if ($bmi < 30.0) {
        return 'Overweight';
    }
    return 'Obese';
}

// Default / pre-filled form values
$formData = [
    'bmi'           => '',
    'age'           => '',
    'gender'        => 'male',
    'activity'      => 'moderate',
    'goal'          => 'maintain',
    'diet'          => 'vegetarian',
    'bmi_record_id' => 0,
];

// Auto-fill from GET parameters (e.g., redirected from bmi.php)
if (isset($_GET['bmi']) && is_numeric($_GET['bmi'])) {
    $formData['bmi'] = (string) round((float) $_GET['bmi'], 1);
}
if (isset($_GET['age']) && is_numeric($_GET['age'])) {
    $formData['age'] = (string) (int) $_GET['age'];
}
if (isset($_GET['gender']) && in_array($_GET['gender'], $allowedGenders, true)) {
    $formData['gender'] = $_GET['gender'];
}
if (isset($_GET['activity']) && array_key_exists($_GET['activity'], $allowedActivities)) {
    $formData['activity'] = $_GET['activity'];
}
if (isset($_GET['goal']) && array_key_exists($_GET['goal'], $allowedGoals)) {
    $formData['goal'] = $_GET['goal'];
}
if (isset($_GET['bmi_record_id']) && is_numeric($_GET['bmi_record_id'])) {
    $formData['bmi_record_id'] = (int) $_GET['bmi_record_id'];
} elseif (isset($_GET['bmi_id']) && is_numeric($_GET['bmi_id'])) {
    $formData['bmi_record_id'] = (int) $_GET['bmi_id'];
}

$errors = [];
$successMessage = '';
$dietPlan = null;

// If logged in and no GET BMI passed, pre-fill from user's latest BMI record (if any)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isLoggedIn() && $formData['bmi'] === '') {
    try {
        if ($formData['bmi_record_id'] > 0) {
            $stmt = $pdo->prepare(
                'SELECT id, bmi_value, age, gender, activity_level FROM bmi_records WHERE id = ? AND user_id = ? LIMIT 1'
            );
            $stmt->execute([$formData['bmi_record_id'], getCurrentUserId()]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, bmi_value, age, gender, activity_level FROM bmi_records WHERE user_id = ? ORDER BY created_at DESC LIMIT 1'
            );
            $stmt->execute([getCurrentUserId()]);
        }
        $latestBmi = $stmt->fetch();
        if ($latestBmi) {
            $formData['bmi'] = (string) round((float) $latestBmi['bmi_value'], 1);
            $formData['age'] = (string) (int) $latestBmi['age'];
            $formData['gender'] = $latestBmi['gender'];
            $formData['activity'] = $latestBmi['activity_level'];
            $formData['bmi_record_id'] = (int) $latestBmi['id'];
        }
    } catch (Throwable $e) {
        error_log('Failed to fetch latest BMI record: ' . $e->getMessage());
    }
}

// Allow logged-in users to view a previously saved diet plan via ?plan_id=...
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isLoggedIn() && isset($_GET['plan_id']) && is_numeric($_GET['plan_id'])) {
    try {
        $stmt = $pdo->prepare(
            'SELECT dp.id, dp.plan_data, dp.created_at
             FROM diet_plans dp
             WHERE dp.id = ? AND dp.user_id = ?
             LIMIT 1'
        );
        $stmt->execute([(int) $_GET['plan_id'], getCurrentUserId()]);
        $savedRow = $stmt->fetch();
        if ($savedRow) {
            $decodedSaved = json_decode($savedRow['plan_data'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedSaved)) {
                $dietPlan = $decodedSaved;
                if (!empty($decodedSaved['inputs'])) {
                    $formData['bmi'] = (string) ($decodedSaved['inputs']['bmi'] ?? $formData['bmi']);
                    $formData['age'] = (string) ($decodedSaved['inputs']['age'] ?? $formData['age']);
                    $formData['gender'] = $decodedSaved['inputs']['gender'] ?? $formData['gender'];
                    $formData['activity'] = $decodedSaved['inputs']['activity'] ?? $formData['activity'];
                    $formData['goal'] = $decodedSaved['inputs']['goal'] ?? $formData['goal'];
                    $formData['diet'] = $decodedSaved['inputs']['diet_preference'] ?? $formData['diet'];
                }
                $successMessage = 'Loaded saved diet plan from ' . date('d M Y, h:i A', strtotime($savedRow['created_at'])) . '.';
            }
        }
    } catch (Throwable $e) {
        error_log('Failed to load saved diet plan: ' . $e->getMessage());
    }
}

// Handle Diet Generation Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['bmi'] = trim((string) ($_POST['bmi'] ?? ''));
    $formData['age'] = trim((string) ($_POST['age'] ?? ''));
    $formData['gender'] = trim((string) ($_POST['gender'] ?? ''));
    $formData['activity'] = trim((string) ($_POST['activity'] ?? ''));
    $formData['goal'] = trim((string) ($_POST['goal'] ?? ''));
    $formData['diet'] = trim((string) ($_POST['diet'] ?? ''));
    $formData['bmi_record_id'] = (int) ($_POST['bmi_record_id'] ?? 0);

    // Server-side validation
    if ($formData['bmi'] === '' || !is_numeric($formData['bmi'])) {
        $errors[] = 'Please enter a valid numeric BMI value.';
    } else {
        $bmiVal = (float) $formData['bmi'];
        if ($bmiVal < 10.0 || $bmiVal > 80.0) {
            $errors[] = 'BMI value must be between 10.0 and 80.0.';
        }
    }

    if ($formData['age'] === '' || !ctype_digit($formData['age'])) {
        $errors[] = 'Please enter a valid age in years.';
    } else {
        $ageVal = (int) $formData['age'];
        if ($ageVal < 10 || $ageVal > 100) {
            $errors[] = 'Age must be between 10 and 100 years.';
        }
    }

    if (!in_array($formData['gender'], $allowedGenders, true)) {
        $errors[] = 'Please select a valid gender.';
    }
    if (!array_key_exists($formData['activity'], $allowedActivities)) {
        $errors[] = 'Please select a valid activity level.';
    }
    if (!array_key_exists($formData['goal'], $allowedGoals)) {
        $errors[] = 'Please select a fitness goal.';
    }
    if (!array_key_exists($formData['diet'], $allowedDiets)) {
        $errors[] = 'Please select a dietary preference.';
    }

    if (empty($errors)) {
        $scriptPath = __DIR__ . '/ml/diet_generator.py';
        if (!is_file($scriptPath)) {
            $errors[] = 'Diet generator ML script not found at ml/diet_generator.py.';
        } else {
            $pythonBin = findPythonExecutable();
            if ($pythonBin === null) {
                $errors[] = 'Python 3 runtime is not available on this server. Please install Python 3 and ensure python/python3 is in PATH (and exec() is enabled).';
            } else {
                $cmd = $pythonBin
                    . ' ' . escapeshellarg($scriptPath)
                    . ' --bmi ' . escapeshellarg((string) (float) $formData['bmi'])
                    . ' --age ' . escapeshellarg((string) (int) $formData['age'])
                    . ' --gender ' . escapeshellarg($formData['gender'])
                    . ' --activity ' . escapeshellarg($formData['activity'])
                    . ' --goal ' . escapeshellarg($formData['goal'])
                    . ' --diet ' . escapeshellarg($formData['diet']);

                $output = [];
                $exitCode = 1;
                exec($cmd, $output, $exitCode);
                $rawJson = trim(implode("\n", $output));

                // Fallback capture with stderr if stdout was empty or command failed
                if ($exitCode !== 0 || $rawJson === '') {
                    $errOut = [];
                    $errCode = 1;
                    exec($cmd . ' 2>&1', $errOut, $errCode);
                    $errText = trim(implode("\n", $errOut));
                    error_log('diet_generator.py execution error (code ' . $exitCode . '): ' . $errText);
                    $errors[] = 'Could not generate diet plan using the ML engine. '
                        . ($errText !== '' ? 'Details: ' . $errText : 'Please try again.');
                } else {
                    $decoded = json_decode($rawJson, true);
                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                        error_log('Invalid JSON from diet_generator.py: ' . $rawJson);
                        $errors[] = 'Received an invalid response from the AI diet generator.';
                    } elseif (($decoded['status'] ?? '') !== 'success') {
                        $errors[] = $decoded['message'] ?? 'Diet generation failed.';
                    } else {
                        $dietPlan = $decoded;
                        $successMessage = 'Your personalized AI diet plan is ready!';

                        // Persist diet plan to database if user is logged in
                        if (isLoggedIn()) {
                            $userId = getCurrentUserId();
                            try {
                                $pdo->beginTransaction();

                                $resolvedBmiRecordId = 0;
                                if ($formData['bmi_record_id'] > 0) {
                                    $checkStmt = $pdo->prepare(
                                        'SELECT id, bmi_value FROM bmi_records WHERE id = ? AND user_id = ? LIMIT 1'
                                    );
                                    $checkStmt->execute([$formData['bmi_record_id'], $userId]);
                                    $existingRec = $checkStmt->fetch();
                                    if ($existingRec && abs((float) $existingRec['bmi_value'] - (float) $formData['bmi']) < 0.05) {
                                        $resolvedBmiRecordId = (int) $existingRec['id'];
                                    }
                                }

                                // Ensure valid foreign key reference in bmi_records
                                if ($resolvedBmiRecordId === 0) {
                                    $estHeight = (float) ($dietPlan['inputs']['estimated_height_cm'] ?? ($formData['gender'] === 'male' ? 170.0 : 158.0));
                                    $estWeight = (float) ($dietPlan['inputs']['estimated_weight_kg'] ?? ((float) $formData['bmi'] * (($estHeight / 100.0) ** 2)));
                                    $bmiCat = classifyBmiLabel((float) $formData['bmi']);

                                    $insertBmiStmt = $pdo->prepare(
                                        'INSERT INTO bmi_records (user_id, height, weight, age, gender, activity_level, bmi_value, category)
                                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                                    );
                                    $insertBmiStmt->execute([
                                        $userId,
                                        round($estHeight, 2),
                                        round($estWeight, 2),
                                        (int) $formData['age'],
                                        $formData['gender'],
                                        $formData['activity'],
                                        round((float) $formData['bmi'], 2),
                                        $bmiCat,
                                    ]);
                                    $resolvedBmiRecordId = (int) $pdo->lastInsertId();
                                    $formData['bmi_record_id'] = $resolvedBmiRecordId;
                                }

                                $insertPlanStmt = $pdo->prepare(
                                    'INSERT INTO diet_plans (user_id, bmi_record_id, plan_data) VALUES (?, ?, ?)'
                                );
                                $insertPlanStmt->execute([
                                    $userId,
                                    $resolvedBmiRecordId,
                                    json_encode($dietPlan, JSON_UNESCAPED_UNICODE),
                                ]);

                                $pdo->commit();
                                $successMessage = 'Your personalized AI diet plan has been generated and saved to your history!';
                            } catch (Throwable $e) {
                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }
                                error_log('Failed to save diet plan: ' . $e->getMessage());
                            }
                        }
                    }
                }
            }
        }
    }
}

// Load saved diet history for logged-in users
$dietHistory = [];
if (isLoggedIn()) {
    try {
        $histStmt = $pdo->prepare(
            'SELECT dp.id, dp.plan_data, dp.created_at, br.bmi_value, br.category
             FROM diet_plans dp
             INNER JOIN bmi_records br ON dp.bmi_record_id = br.id
             WHERE dp.user_id = ?
             ORDER BY dp.created_at DESC
             LIMIT 10'
        );
        $histStmt->execute([getCurrentUserId()]);
        $dietHistory = $histStmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Failed to load diet history: ' . $e->getMessage());
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .diet-container {
        max-width: 1180px;
        margin: 2rem auto;
        padding: 0 1.25rem 3rem;
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        color: #1f2937;
    }

    .diet-hero {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(0, 0.85fr);
        gap: 1.75rem;
        align-items: center;
        background: linear-gradient(135deg, #0f5132 0%, #198754 60%, #20c997 100%);
        color: #ffffff;
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 12px 30px rgba(25, 135, 84, 0.18);
    }

    .diet-hero-visual {
        border-radius: 12px;
        overflow: hidden;
        aspect-ratio: 16 / 10;
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.22);
        border: 2px solid rgba(255, 255, 255, 0.28);
    }

    .diet-hero-visual img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    @media (max-width: 768px) {
        .diet-hero {
            grid-template-columns: 1fr;
            padding: 1.5rem;
        }
    }

    .diet-hero h1 {
        margin: 0 0 0.5rem;
        font-size: 2rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: #ffffff;
    }

    .diet-hero p {
        margin: 0;
        opacity: 0.94;
        max-width: 720px;
        line-height: 1.6;
        color: #ffffff;
    }

    .diet-alert {
        padding: 1rem 1.25rem;
        border-radius: 10px;
        margin-bottom: 1.5rem;
        font-size: 0.96rem;
    }

    .diet-alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }

    .diet-alert-error ul {
        margin: 0.35rem 0 0 1.25rem;
        padding: 0;
    }

    .diet-alert-success {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #065f46;
        font-weight: 500;
    }

    .diet-form {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 2.25rem;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
    }

    .diet-form-title {
        margin: 0 0 1.25rem;
        font-size: 1.35rem;
        font-weight: 700;
        color: #111827;
    }

    .diet-form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .form-group label,
    .radio-group-label {
        font-weight: 600;
        font-size: 0.92rem;
        color: #374151;
    }

    .form-group input,
    .form-group select {
        padding: 0.72rem 0.9rem;
        border: 1px solid #d1d5db;
        border-radius: 10px;
        font-size: 0.96rem;
        background: #f9fafb;
        color: #111827;
        transition: border-color 0.2s, box-shadow 0.2s, background-color 0.2s;
    }

    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        background: #ffffff;
        border-color: #198754;
        box-shadow: 0 0 0 3px rgba(25, 135, 84, 0.15);
    }

    .diet-radio-sections {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 1.5rem;
        margin-bottom: 1.75rem;
    }

    .radio-card-group {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-top: 0.5rem;
    }

    .radio-pill {
        position: relative;
        flex: 1 1 130px;
    }

    .radio-pill input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .radio-pill span {
        display: block;
        text-align: center;
        padding: 0.75rem 1rem;
        border: 1.5px solid #d1d5db;
        border-radius: 10px;
        background: #f9fafb;
        font-weight: 600;
        font-size: 0.92rem;
        color: #374151;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .radio-pill input[type="radio"]:checked + span {
        background: #ecfdf5;
        border-color: #198754;
        color: #0f5132;
        box-shadow: 0 0 0 2px rgba(25, 135, 84, 0.15);
    }

    .radio-pill input[type="radio"]:focus-visible + span {
        outline: 2px solid #198754;
        outline-offset: 2px;
    }

    .diet-form-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 1rem;
    }

    .btn-generate {
        background: linear-gradient(135deg, #198754, #146c43);
        color: #ffffff;
        border: none;
        border-radius: 10px;
        padding: 0.85rem 1.85rem;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: transform 0.15s, box-shadow 0.2s;
    }

    .btn-generate:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(25, 135, 84, 0.25);
    }

    .bmi-helper-link {
        color: #198754;
        font-weight: 600;
        text-decoration: none;
        font-size: 0.93rem;
    }

    .bmi-helper-link:hover {
        text-decoration: underline;
    }

    .diet-result {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 2.5rem;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.06);
    }

    .result-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 1.25rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        margin-bottom: 1.75rem;
    }

    .calorie-highlight {
        display: flex;
        align-items: baseline;
        gap: 0.5rem;
    }

    .calorie-number {
        font-size: 2.5rem;
        font-weight: 800;
        color: #198754;
        line-height: 1;
    }

    .calorie-unit {
        font-size: 1rem;
        color: #6b7280;
        font-weight: 600;
    }

    .result-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
    }

    .diet-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.4rem 0.85rem;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 600;
        background: #f3f4f6;
        color: #374151;
    }

    .diet-badge-green {
        background: #dcfce7;
        color: #166534;
    }

    .diet-badge-orange {
        background: #ffedd5;
        color: #9a3412;
    }

    .diet-badge-blue {
        background: #dbeafe;
        color: #1e40af;
    }

    .macro-bars {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 1.35rem 1.5rem;
        margin-bottom: 2rem;
    }

    .macro-bars h3 {
        margin: 0 0 1rem;
        font-size: 1.1rem;
        color: #111827;
    }

    .macro-list {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1.25rem;
    }

    .macro-item-header {
        display: flex;
        justify-content: space-between;
        font-size: 0.92rem;
        font-weight: 600;
        margin-bottom: 0.45rem;
    }

    .macro-track {
        width: 100%;
        height: 11px;
        background: #e5e7eb;
        border-radius: 999px;
        overflow: hidden;
    }

    .macro-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.4s ease;
    }

    .macro-fill-protein { background: #198754; }
    .macro-fill-carbs   { background: #f59e0b; }
    .macro-fill-fat     { background: #3b82f6; }

    .section-subtitle {
        margin: 0 0 1.1rem;
        font-size: 1.25rem;
        font-weight: 700;
        color: #111827;
    }

    .meal-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2rem;
    }

    .meal-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-top: 4px solid #198754;
        border-radius: 14px;
        padding: 1.35rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
    }

    .meal-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.65rem;
    }

    .meal-slot-label {
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        font-weight: 700;
        color: #198754;
    }

    .meal-cal-pill {
        background: #fff7ed;
        color: #c2410c;
        border: 1px solid #fed7aa;
        font-weight: 700;
        font-size: 0.82rem;
        padding: 0.25rem 0.6rem;
        border-radius: 999px;
    }

    .meal-card h4 {
        margin: 0 0 0.75rem;
        font-size: 1.08rem;
        color: #111827;
    }

    .meal-items {
        margin: 0 0 1rem;
        padding-left: 1.2rem;
        color: #4b5563;
        font-size: 0.93rem;
        line-height: 1.55;
    }

    .meal-items li + li {
        margin-top: 0.3rem;
    }

    .meal-macros {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        padding-top: 0.75rem;
        border-top: 1px dashed #e5e7eb;
        font-size: 0.83rem;
        font-weight: 600;
        color: #374151;
    }

    .tips-box {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-radius: 14px;
        padding: 1.35rem 1.5rem;
    }

    .tips-box h3 {
        margin: 0 0 0.75rem;
        font-size: 1.1rem;
        color: #166534;
    }

    .tips-box ul {
        margin: 0;
        padding-left: 1.25rem;
        color: #1f2937;
        line-height: 1.6;
    }

    .tips-box li + li {
        margin-top: 0.4rem;
    }

    .diet-history {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 1.75rem 2rem;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
    }

    .diet-history h2 {
        margin: 0 0 1.1rem;
        font-size: 1.3rem;
        color: #111827;
    }

    .history-table-wrap {
        overflow-x: auto;
    }

    .history-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.93rem;
    }

    .history-table th,
    .history-table td {
        text-align: left;
        padding: 0.8rem 0.9rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .history-table th {
        color: #6b7280;
        font-weight: 600;
        font-size: 0.84rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .history-view-btn {
        display: inline-block;
        padding: 0.38rem 0.8rem;
        background: #ecfdf5;
        color: #198754;
        border: 1px solid #a7f3d0;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .history-view-btn:hover {
        background: #198754;
        color: #ffffff;
    }
</style>

<section class="diet-container">
    <div class="diet-hero">
        <div>
            <h1>AI-Powered Personalized Diet Generator</h1>
            <p>
                Powered by NutraForge's ML recommendation engine and Harris-Benedict metabolic profiling.
                Enter your BMI, age, activity level, and dietary preference to generate a customized Indian meal plan.
            </p>
        </div>
        <div class="diet-hero-visual">
            <img src="/assets/images/sections/diet-meals.jpg" alt="Healthy berry and grain meal bowl">
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="diet-alert diet-alert-error" role="alert">
            <strong>Unable to generate diet plan:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>
        <div class="diet-alert diet-alert-success" role="status">
            <?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/diet.php" class="diet-form" novalidate>
        <h2 class="diet-form-title">Your Body &amp; Nutrition Profile</h2>
        <input type="hidden" name="bmi_record_id" value="<?php echo (int) $formData['bmi_record_id']; ?>">

        <div class="diet-form-grid">
            <div class="form-group">
                <label for="bmi">BMI Value</label>
                <input
                    type="number"
                    id="bmi"
                    name="bmi"
                    step="0.1"
                    min="10"
                    max="80"
                    placeholder="e.g., 23.5"
                    value="<?php echo htmlspecialchars($formData['bmi'], ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="age">Age (Years)</label>
                <input
                    type="number"
                    id="age"
                    name="age"
                    min="10"
                    max="100"
                    placeholder="e.g., 26"
                    value="<?php echo htmlspecialchars($formData['age'], ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="male" <?php echo $formData['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                    <option value="female" <?php echo $formData['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                </select>
            </div>

            <div class="form-group">
                <label for="activity">Activity Level</label>
                <select id="activity" name="activity" required>
                    <?php foreach ($allowedActivities as $actKey => $actLabel): ?>
                        <option value="<?php echo htmlspecialchars($actKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $formData['activity'] === $actKey ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($actLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="diet-radio-sections">
            <div>
                <span class="radio-group-label">Fitness Goal</span>
                <div class="radio-card-group" role="radiogroup" aria-label="Fitness Goal">
                    <?php foreach ($allowedGoals as $goalKey => $goalLabel): ?>
                        <label class="radio-pill">
                            <input
                                type="radio"
                                name="goal"
                                value="<?php echo htmlspecialchars($goalKey, ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo $formData['goal'] === $goalKey ? 'checked' : ''; ?>
                                required
                            >
                            <span><?php echo htmlspecialchars($goalLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <span class="radio-group-label">Dietary Preference</span>
                <div class="radio-card-group" role="radiogroup" aria-label="Dietary Preference">
                    <?php foreach ($allowedDiets as $dietKey => $dietLabel): ?>
                        <label class="radio-pill">
                            <input
                                type="radio"
                                name="diet"
                                value="<?php echo htmlspecialchars($dietKey, ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo $formData['diet'] === $dietKey ? 'checked' : ''; ?>
                                required
                            >
                            <span><?php echo htmlspecialchars($dietLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="diet-form-actions">
            <button type="submit" class="btn-generate">Generate AI Diet Plan</button>
            <a href="/bmi.php" class="bmi-helper-link">Don't know your BMI? Calculate it first &rarr;</a>
        </div>
    </form>

    <?php if ($dietPlan !== null): ?>
        <?php
            $macros = $dietPlan['macros'] ?? ['protein' => 0, 'carbs' => 0, 'fat' => 0, 'protein_pct' => 30, 'carbs_pct' => 40, 'fat_pct' => 30];
            $planGoalKey = $dietPlan['inputs']['goal'] ?? $formData['goal'];
            $planDietKey = $dietPlan['inputs']['diet_preference'] ?? $formData['diet'];
            $planBmiVal  = $dietPlan['inputs']['bmi'] ?? $formData['bmi'];
            $planBmiCat  = $dietPlan['bmi_category'] ?? classifyBmiLabel((float) $planBmiVal);
        ?>
        <div class="diet-result" id="diet-result">
            <div class="result-header">
                <div>
                    <div style="font-size: 0.88rem; color: #6b7280; font-weight: 600; margin-bottom: 0.25rem;">
                        Recommended Daily Energy Target
                    </div>
                    <div class="calorie-highlight">
                        <span class="calorie-number"><?php echo (int) ($dietPlan['daily_calories'] ?? 0); ?></span>
                        <span class="calorie-unit">kcal / day</span>
                    </div>
                    <div style="font-size: 0.86rem; color: #6b7280; margin-top: 0.35rem;">
                        BMR: <strong><?php echo htmlspecialchars((string) ($dietPlan['bmr'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?> kcal</strong>
                        &bull;
                        Maintenance TDEE: <strong><?php echo htmlspecialchars((string) ($dietPlan['tdee'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?> kcal</strong>
                    </div>
                </div>

                <div class="result-badges">
                    <span class="diet-badge diet-badge-blue">
                        BMI: <?php echo htmlspecialchars((string) $planBmiVal, ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($planBmiCat, ENT_QUOTES, 'UTF-8'); ?>)
                    </span>
                    <span class="diet-badge diet-badge-orange">
                        Goal: <?php echo htmlspecialchars($allowedGoals[$planGoalKey] ?? ucfirst($planGoalKey), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="diet-badge diet-badge-green">
                        <?php echo htmlspecialchars($allowedDiets[$planDietKey] ?? ucfirst($planDietKey), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
            </div>

            <div class="macro-bars">
                <h3>Daily Macronutrient Breakdown</h3>
                <div class="macro-list">
                    <div class="macro-item">
                        <div class="macro-item-header">
                            <span>Protein</span>
                            <span><?php echo (int) $macros['protein']; ?>g (<?php echo (int) ($macros['protein_pct'] ?? 30); ?>%)</span>
                        </div>
                        <div class="macro-track">
                            <div class="macro-fill macro-fill-protein" style="width: <?php echo (int) ($macros['protein_pct'] ?? 30); ?>%;"></div>
                        </div>
                    </div>

                    <div class="macro-item">
                        <div class="macro-item-header">
                            <span>Carbohydrates</span>
                            <span><?php echo (int) $macros['carbs']; ?>g (<?php echo (int) ($macros['carbs_pct'] ?? 45); ?>%)</span>
                        </div>
                        <div class="macro-track">
                            <div class="macro-fill macro-fill-carbs" style="width: <?php echo (int) ($macros['carbs_pct'] ?? 45); ?>%;"></div>
                        </div>
                    </div>

                    <div class="macro-item">
                        <div class="macro-item-header">
                            <span>Healthy Fats</span>
                            <span><?php echo (int) $macros['fat']; ?>g (<?php echo (int) ($macros['fat_pct'] ?? 25); ?>%)</span>
                        </div>
                        <div class="macro-track">
                            <div class="macro-fill macro-fill-fat" style="width: <?php echo (int) ($macros['fat_pct'] ?? 25); ?>%;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <h3 class="section-subtitle">Your 5-Meal Daily Plan</h3>
            <div class="meal-grid">
                <?php foreach (($dietPlan['meals'] ?? []) as $meal): ?>
                    <article class="meal-card">
                        <div>
                            <div class="meal-card-top">
                                <span class="meal-slot-label">
                                    <?php echo htmlspecialchars((string) ($meal['meal_type'] ?? 'Meal'), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="meal-cal-pill">
                                    <?php echo (int) ($meal['calories'] ?? 0); ?> kcal
                                </span>
                            </div>
                            <h4><?php echo htmlspecialchars((string) ($meal['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <ul class="meal-items">
                                <?php foreach (($meal['items'] ?? []) as $item): ?>
                                    <li><?php echo htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8'); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <div class="meal-macros">
                            <span>Protein: <?php echo (int) ($meal['protein'] ?? 0); ?>g</span>
                            <span>Carbs: <?php echo (int) ($meal['carbs'] ?? 0); ?>g</span>
                            <span>Fat: <?php echo (int) ($meal['fat'] ?? 0); ?>g</span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($dietPlan['tips'])): ?>
                <div class="tips-box">
                    <h3>Personalized Nutrition &amp; Lifestyle Tips (<?php echo htmlspecialchars($planBmiCat, ENT_QUOTES, 'UTF-8'); ?> BMI)</h3>
                    <ul>
                        <?php foreach ($dietPlan['tips'] as $tip): ?>
                            <li><?php echo htmlspecialchars((string) $tip, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isLoggedIn()): ?>
        <section class="diet-history">
            <h2>Your Past Diet Plans</h2>
            <?php if (empty($dietHistory)): ?>
                <p style="color: #6b7280; margin: 0;">
                    You haven't generated any saved diet plans yet. Submit the form above to create and save your first personalized plan!
                </p>
            <?php else: ?>
                <div class="history-table-wrap">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>BMI</th>
                                <th>Goal</th>
                                <th>Preference</th>
                                <th>Daily Calories</th>
                                <th>Macros (P / C / F)</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dietHistory as $entry): ?>
                                <?php
                                    $entryData = json_decode($entry['plan_data'], true) ?: [];
                                    $entryGoal = $entryData['inputs']['goal'] ?? 'maintain';
                                    $entryDiet = $entryData['inputs']['diet_preference'] ?? 'vegetarian';
                                    $entryMacros = $entryData['macros'] ?? ['protein' => 0, 'carbs' => 0, 'fat' => 0];
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(date('d M Y, h:i A', strtotime($entry['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars(number_format((float) $entry['bmi_value'], 1), ENT_QUOTES, 'UTF-8'); ?>
                                        (<?php echo htmlspecialchars($entry['category'], ENT_QUOTES, 'UTF-8'); ?>)
                                    </td>
                                    <td><?php echo htmlspecialchars($allowedGoals[$entryGoal] ?? ucfirst($entryGoal), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($allowedDiets[$entryDiet] ?? ucfirst($entryDiet), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><strong><?php echo (int) ($entryData['daily_calories'] ?? 0); ?> kcal</strong></td>
                                    <td>
                                        <?php echo (int) ($entryMacros['protein'] ?? 0); ?>g /
                                        <?php echo (int) ($entryMacros['carbs'] ?? 0); ?>g /
                                        <?php echo (int) ($entryMacros['fat'] ?? 0); ?>g
                                    </td>
                                    <td>
                                        <a href="/diet.php?plan_id=<?php echo (int) $entry['id']; ?>#diet-result" class="history-view-btn">
                                            View Plan
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
