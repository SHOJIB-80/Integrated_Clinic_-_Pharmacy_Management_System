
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

// STEP 2: Verify CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['doctor_edit_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid CSRF token.");
}

// STEP 3: Collect submitted information
$doctorId = filter_var(
    $_POST['doctor_id'] ?? '',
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

if (!$doctorId || $doctorId <= 0) {
    exit("Invalid Doctor ID.");
}

// STEP 4: Validate inputs

if ($fullName === '' || mb_strlen($fullName) > 150) {
    exit("Doctor name is required and must not exceed 150 characters.");
}

if ($specialization === '' || mb_strlen($specialization) > 150) {
    exit("Specialization is required and must not exceed 150 characters.");
}

if ($qualification === '' || mb_strlen($qualification) > 255) {
    exit("Qualification is required and must not exceed 255 characters.");
}

// Validate experience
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

// Validate consultation fee
if (
    $feeInput === '' ||
    !preg_match('/^\d+(\.\d{1,2})?$/', $feeInput)
) {
    exit("Please enter a valid consultation fee with at most 2 decimal places.");
}

$consultationFee = (float) $feeInput;

if (
    !is_finite($consultationFee) ||
    $consultationFee < 0 ||
    $consultationFee > 99999999.99
) {
    exit("Consultation fee is outside the allowed range.");
}

// Validate consultation duration
if (
    $duration === false ||
    $duration < 1 ||
    $duration > 1440
) {
    exit("Consultation duration must be between 1 and 1440 minutes.");
}

// Validate daily appointment limit
if (
    $dailyLimit === false ||
    $dailyLimit < 1 ||
    $dailyLimit > 1000
) {
    exit("Daily appointment limit must be between 1 and 1000.");
}

// Validate professional bio
if (mb_strlen($bio) > 10000) {
    exit("Professional biography must not exceed 10000 characters.");
}

// Store empty biography as NULL
if ($bio === '') {
    $bio = null;
}

// STEP 5: Start transaction
$conn->begin_transaction();

try {

    // Lock Doctor record while updating
    $selectStmt = $conn->prepare(
        "SELECT
            full_name,
            specialization,
            qualification,
            experience_years,
            consultation_fee,
            default_consultation_minutes,
            daily_appointment_limit,
            professional_bio
         FROM doctors
         WHERE doctor_id = ?
         FOR UPDATE"
    );

    if (!$selectStmt) {
        throw new Exception("Unable to retrieve Doctor profile.");
    }

    $selectStmt->bind_param("i", $doctorId);
    $selectStmt->execute();

    $existingDoctor = $selectStmt->get_result()->fetch_assoc();

    $selectStmt->close();

    if (!$existingDoctor) {
        throw new Exception("Doctor profile not found.");
    }

    // STEP 6: Compare old and new information
    $changedFields = [];

    if ($existingDoctor['full_name'] !== $fullName) {
        $changedFields[] = 'full_name';
    }

    if ($existingDoctor['specialization'] !== $specialization) {
        $changedFields[] = 'specialization';
    }

    if ($existingDoctor['qualification'] !== $qualification) {
        $changedFields[] = 'qualification';
    }

    $oldExperience = $existingDoctor['experience_years'] === null
        ? null
        : (int) $existingDoctor['experience_years'];

    if ($oldExperience !== $experience) {
        $changedFields[] = 'experience_years';
    }

    $oldFee = number_format(
        (float) $existingDoctor['consultation_fee'],
        2,
        '.',
        ''
    );

    $newFee = number_format(
        $consultationFee,
        2,
        '.',
        ''
    );

    if ($oldFee !== $newFee) {
        $changedFields[] = 'consultation_fee';
    }

    if (
        (int) $existingDoctor['default_consultation_minutes']
        !== $duration
    ) {
        $changedFields[] = 'default_consultation_minutes';
    }

    if (
        (int) $existingDoctor['daily_appointment_limit']
        !== $dailyLimit
    ) {
        $changedFields[] = 'daily_appointment_limit';
    }

    $oldBio = $existingDoctor['professional_bio'];

    if ($oldBio === '') {
        $oldBio = null;
    }

    if ($oldBio !== $bio) {
        $changedFields[] = 'professional_bio';
    }

    // STEP 7: Update only if something changed
    if (!empty($changedFields)) {

        $updateStmt = $conn->prepare(
            "UPDATE doctors
             SET
                full_name = ?,
                specialization = ?,
                qualification = ?,
                experience_years = ?,
                consultation_fee = ?,
                default_consultation_minutes = ?,
                daily_appointment_limit = ?,
                professional_bio = ?
             WHERE doctor_id = ?"
        );

        if (!$updateStmt) {
            throw new Exception("Unable to prepare Doctor update.");
        }

        $updateStmt->bind_param(
            "sssidiisi",
            $fullName,
            $specialization,
            $qualification,
            $experience,
            $consultationFee,
            $duration,
            $dailyLimit,
            $bio,
            $doctorId
        );

        if (!$updateStmt->execute()) {
            throw new Exception("Unable to update Doctor profile.");
        }

        $updateStmt->close();

        // STEP 8: Record audit log
        $changedFieldList = implode(', ', $changedFields);

        $auditSuccess = log_audit(
            'DOCTOR_UPDATED',
            'doctor',
            $doctorId,
            'Doctor profile updated. Changed fields: ' . $changedFieldList
        );

        if (!$auditSuccess) {
            throw new Exception("Doctor audit logging failed.");
        }
    }

    // STEP 9: Commit transaction
    $conn->commit();

    unset($_SESSION['doctor_edit_csrf']);

    $doctorCode = 'DOC-' . str_pad(
        $doctorId,
        6,
        '0',
        STR_PAD_LEFT
    );

    $hasChanges = !empty($changedFields);

    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>

        <meta charset="UTF-8">

        <meta name="viewport"
              content="width=device-width, initial-scale=1.0">

        <title>Doctor Profile Update</title>

        <link rel="stylesheet"
              href="<?php echo BASE_URL; ?>/assets/css/style.css">

    </head>

    <body>

    <main class="container">

        <section class="welcome">

            <?php if ($hasChanges): ?>

                <h1>Doctor Profile Updated Successfully!</h1>

                <p>The Doctor information has been updated.</p>

                <h3>Updated Information</h3>

                <ul>
                    <?php foreach ($changedFields as $field): ?>
                        <li>
                            <?php
                            echo htmlspecialchars(
                                ucwords(str_replace('_', ' ', $field)),
                                ENT_QUOTES,
                                'UTF-8'
                            );
                            ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

            <?php else: ?>

                <h1>No Changes Detected</h1>

                <p>
                    The submitted information was identical to the
                    existing Doctor profile. No unnecessary update
                    or audit record was created.
                </p>

            <?php endif; ?>

            <hr>

            <h2><?php echo htmlspecialchars($doctorCode, ENT_QUOTES, 'UTF-8'); ?></h2>

            <a href="<?php echo BASE_URL; ?>/modules/doctors/view.php?id=<?php echo (int) $doctorId; ?>">
                View Doctor Details
            </a>

            <br><br>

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
        "Doctor profile update failed: " . $e->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to update Doctor profile. Please check the submitted information and try again."
    );
}

?>
