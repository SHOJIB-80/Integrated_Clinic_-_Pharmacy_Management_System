
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/audit.php";

require_role(['admin']);

// STEP 1: Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 2: CSRF verification
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['doctor_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid CSRF token.");
}

// STEP 3: Collect form data
$userId = filter_var(
    $_POST['user_id'] ?? '',
    FILTER_VALIDATE_INT
);

$fullName = trim($_POST['full_name'] ?? '');
$specialization = trim($_POST['specialization'] ?? '');
$qualification = trim($_POST['qualification'] ?? '');
$experienceInput = trim($_POST['experience_years'] ?? '');
$feeInput = trim($_POST['consultation_fee'] ?? '');

$duration = filter_var(
    $_POST['default_consultation_minutes'] ?? '',
    FILTER_VALIDATE_INT
);

$dailyLimit = filter_var(
    $_POST['daily_appointment_limit'] ?? '',
    FILTER_VALIDATE_INT
);

$bio = trim($_POST['professional_bio'] ?? '');

// STEP 4: Validate inputs

if (!$userId || $userId <= 0) {
    exit("Please select a valid Doctor staff account.");
}

if ($fullName === '' || mb_strlen($fullName) > 150) {
    exit("Doctor name is required and must not exceed 150 characters.");
}

if ($specialization === '' || mb_strlen($specialization) > 150) {
    exit("Specialization is required and must not exceed 150 characters.");
}

if ($qualification === '' || mb_strlen($qualification) > 255) {
    exit("Qualification is required and must not exceed 255 characters.");
}

// Experience validation
$experience = null;

if ($experienceInput !== '') {
    $experience = filter_var(
        $experienceInput,
        FILTER_VALIDATE_INT
    );

    if (
        $experience === false ||
        $experience < 0 ||
        $experience > 100
    ) {
        exit("Experience must be between 0 and 100 years.");
    }
}

// Consultation fee validation
if (
    $feeInput === '' ||
    !is_numeric($feeInput) ||
    !is_finite((float) $feeInput)
) {
    exit("Please enter a valid consultation fee.");
}

$consultationFee = (float) $feeInput;

if (
    $consultationFee < 0 ||
    $consultationFee > 99999999.99 ||
    round($consultationFee, 2) != $consultationFee
) {
    exit("Consultation fee must be valid and have at most 2 decimal places.");
}

// Consultation duration validation
if (
    $duration === false ||
    $duration < 1 ||
    $duration > 1440
) {
    exit("Consultation duration must be between 1 and 1440 minutes.");
}

// Daily appointment limit validation
if (
    $dailyLimit === false ||
    $dailyLimit < 1 ||
    $dailyLimit > 1000
) {
    exit("Daily appointment limit must be between 1 and 1000.");
}

if (mb_strlen($bio) > 10000) {
    exit("Professional biography must not exceed 10000 characters.");
}

// STEP 5: Start database transaction
$conn->begin_transaction();

try {

    // Verify selected account is an active Doctor staff account
    $accountStmt = $conn->prepare(
        "SELECT user_id
         FROM users
         WHERE user_id = ?
           AND role = 'doctor'
           AND status = 'active'
         FOR UPDATE"
    );

    if (!$accountStmt) {
        throw new Exception("Unable to verify Doctor account.");
    }

    $accountStmt->bind_param("i", $userId);
    $accountStmt->execute();

    $account = $accountStmt->get_result()->fetch_assoc();
    $accountStmt->close();

    if (!$account) {
        throw new Exception(
            "The selected account is not an active Doctor account."
        );
    }

    // Check whether a profile already exists
    $checkStmt = $conn->prepare(
        "SELECT doctor_id
         FROM doctors
         WHERE user_id = ?
         LIMIT 1"
    );

    if (!$checkStmt) {
        throw new Exception("Unable to check existing Doctor profile.");
    }

    $checkStmt->bind_param("i", $userId);
    $checkStmt->execute();

    $existingDoctor = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if ($existingDoctor) {
        throw new Exception(
            "A Doctor profile already exists for this staff account."
        );
    }

    // STEP 6: Insert Doctor profile
    $insertStmt = $conn->prepare(
        "INSERT INTO doctors (
            user_id,
            full_name,
            specialization,
            qualification,
            experience_years,
            consultation_fee,
            default_consultation_minutes,
            daily_appointment_limit,
            professional_bio
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$insertStmt) {
        throw new Exception("Unable to prepare Doctor profile.");
    }

    // Correct bind_param type string: 9 parameters
    $insertStmt->bind_param(
        "isssidiis",
        $userId,
        $fullName,
        $specialization,
        $qualification,
        $experience,
        $consultationFee,
        $duration,
        $dailyLimit,
        $bio
    );

    if (!$insertStmt->execute()) {
        throw new Exception("Unable to save Doctor profile.");
    }

    $doctorId = $conn->insert_id;
    $insertStmt->close();

    // STEP 7: Record audit log
    $auditSuccess = log_audit(
        'DOCTOR_CREATED',
        'doctor',
        $doctorId,
        'Doctor profile created for ' . $fullName
    );

    if (!$auditSuccess) {
        throw new Exception("Doctor audit logging failed.");
    }

    // STEP 8: Commit transaction
    $conn->commit();

    unset($_SESSION['doctor_csrf']);

    $doctorCode = 'DOC-' . str_pad(
        $doctorId,
        6,
        '0',
        STR_PAD_LEFT
    );

    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Doctor Profile Created</title>

        <link rel="stylesheet"
              href="<?php echo BASE_URL; ?>/assets/css/style.css">
    </head>

    <body>

    <main class="container">

        <section class="welcome">

            <h1>Doctor Profile Created Successfully!</h1>

            <p>The Doctor professional profile has been saved.</p>

            <hr>

            <h2>
                <?php echo htmlspecialchars($doctorCode, ENT_QUOTES, 'UTF-8'); ?>
            </h2>

            <p>
                <strong>Doctor Name:</strong>
                <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <p>
                <strong>Specialization:</strong>
                <?php echo htmlspecialchars($specialization, ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <p>
                <strong>Consultation Fee:</strong>
                ৳<?php echo number_format($consultationFee, 2); ?>
            </p>

            <p>
                <strong>Default Duration:</strong>
                <?php echo (int) $duration; ?> minutes
            </p>

            <p>
                <strong>Daily Appointment Limit:</strong>
                <?php echo (int) $dailyLimit; ?>
            </p>

            <hr>

            <a href="<?php echo BASE_URL; ?>/modules/doctors/index.php">
                Back to Doctor List
            </a>

        </section>

    </main>

    </body>
    </html>

    <?php

} catch (Throwable $e) {

    $conn->rollback();

    error_log(
        "Doctor profile creation failed: " . $e->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to create Doctor profile. Please check the submitted information and try again."
    );
}

?>
