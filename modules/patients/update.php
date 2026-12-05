
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/audit.php";

require_role(['admin', 'receptionist']);

// STEP 1: Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 2: Verify CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['patient_edit_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid CSRF token.");
}

// STEP 3: Get and validate patient ID
$patientId = filter_var(
    $_POST['patient_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$patientId || $patientId <= 0) {
    exit("Invalid patient ID.");
}

// STEP 4: Collect form data
$fullName = trim($_POST['full_name'] ?? '');
$dateOfBirth = trim($_POST['date_of_birth'] ?? '');
$gender = $_POST['gender'] ?? '';
$phoneNumber = trim($_POST['phone_number'] ?? '');
$email = trim($_POST['email'] ?? '');
$address = trim($_POST['address'] ?? '');

// STEP 5: Validate full name
if (
    $fullName === '' ||
    mb_strlen($fullName) > 150
) {
    exit("Invalid patient name.");
}

// STEP 6: Validate date of birth
$dateObject = DateTime::createFromFormat(
    '!Y-m-d',
    $dateOfBirth
);

$dateErrors = DateTime::getLastErrors();

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $dateOfBirth ||
    (
        $dateErrors !== false &&
        (
            $dateErrors['warning_count'] > 0 ||
            $dateErrors['error_count'] > 0
        )
    )
) {
    exit("Invalid date of birth.");
}

if ($dateOfBirth > date('Y-m-d')) {
    exit("Date of birth cannot be in the future.");
}

// STEP 7: Validate gender
$allowedGenders = [
    'male',
    'female',
    'other',
    'prefer_not_to_say'
];

if (!in_array($gender, $allowedGenders, true)) {
    exit("Invalid gender.");
}

// STEP 8: Normalize and validate phone number
$phoneNumber = preg_replace('/[\s-]+/', '', $phoneNumber);

if (str_starts_with($phoneNumber, '+8801')) {
    $phoneNumber = '0' . substr($phoneNumber, 4);
}

if (!preg_match('/^01[3-9][0-9]{8}$/', $phoneNumber)) {
    exit("Invalid Bangladeshi phone number.");
}

// STEP 9: Validate optional email
if ($email === '') {
    $email = null;
} else {
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        mb_strlen($email) > 100
    ) {
        exit("Invalid email address.");
    }
}

// STEP 10: Validate optional address
if ($address === '') {
    $address = null;
} elseif (mb_strlen($address) > 5000) {
    exit("Address is too long.");
}

// STEP 11: Check whether patient exists
$checkStmt = $conn->prepare(
    "SELECT patient_id
     FROM patients
     WHERE patient_id = ?
     LIMIT 1"
);

if (!$checkStmt) {
    http_response_code(500);
    exit("Unable to verify patient.");
}

$checkStmt->bind_param("i", $patientId);
$checkStmt->execute();

$patientExists = $checkStmt->get_result()->fetch_assoc();

$checkStmt->close();

if (!$patientExists) {
    http_response_code(404);
    exit("Patient not found.");
}

// STEP 12: Check duplicate phone number
// Duplicate phone numbers are allowed, but we show a warning.

$duplicatePhone = false;

$duplicateStmt = $conn->prepare(
    "SELECT patient_id
     FROM patients
     WHERE phone_number = ?
       AND patient_id != ?
     LIMIT 1"
);

if (!$duplicateStmt) {
    http_response_code(500);
    exit("Unable to check duplicate phone number.");
}

$duplicateStmt->bind_param(
    "si",
    $phoneNumber,
    $patientId
);

$duplicateStmt->execute();

$duplicatePhone = (
    $duplicateStmt->get_result()->num_rows > 0
);

$duplicateStmt->close();

// STEP 13: Start database transaction
$conn->begin_transaction();

try {

    // Lock patient record before comparing/updating
    $lockStmt = $conn->prepare(
        "SELECT
            full_name,
            date_of_birth,
            gender,
            phone_number,
            email,
            address
         FROM patients
         WHERE patient_id = ?
         FOR UPDATE"
    );

    if (!$lockStmt) {
        throw new Exception("Unable to lock patient record.");
    }

    $lockStmt->bind_param("i", $patientId);
    $lockStmt->execute();

    $currentPatient = $lockStmt
        ->get_result()
        ->fetch_assoc();

    $lockStmt->close();

    if (!$currentPatient) {
        throw new Exception("Patient not found.");
    }

    // STEP 14: Compare old and submitted values
    // Only field names will be stored in history.

    $submittedData = [
        'full_name' => $fullName,
        'date_of_birth' => $dateOfBirth,
        'gender' => $gender,
        'phone_number' => $phoneNumber,
        'email' => $email,
        'address' => $address
    ];

    $changedFields = [];

    foreach ($submittedData as $fieldName => $newValue) {

        $oldValue = $currentPatient[$fieldName];

        if ($oldValue !== $newValue) {
            $changedFields[] = $fieldName;
        }
    }

    // STEP 15: Update only if something actually changed
    if (!empty($changedFields)) {

        $updateStmt = $conn->prepare(
            "UPDATE patients
             SET
                full_name = ?,
                date_of_birth = ?,
                gender = ?,
                phone_number = ?,
                email = ?,
                address = ?,
                updated_by = ?
             WHERE patient_id = ?"
        );

        if (!$updateStmt) {
            throw new Exception("Unable to prepare patient update.");
        }

        $updatedBy = (int) $_SESSION['user_id'];

        $updateStmt->bind_param(
            "ssssssii",
            $fullName,
            $dateOfBirth,
            $gender,
            $phoneNumber,
            $email,
            $address,
            $updatedBy,
            $patientId
        );

        if (!$updateStmt->execute()) {
            throw new Exception("Patient update failed.");
        }

        $updateStmt->close();

        // STEP 16: Insert changed field names into history
        $historyStmt = $conn->prepare(
            "INSERT INTO patient_change_history
                (patient_id, changed_by, field_name)
             VALUES (?, ?, ?)"
        );

        if (!$historyStmt) {
            throw new Exception("Unable to prepare history insertion.");
        }

        foreach ($changedFields as $fieldName) {

            $historyStmt->bind_param(
                "iis",
                $patientId,
                $updatedBy,
                $fieldName
            );

            if (!$historyStmt->execute()) {
                throw new Exception("Patient change history insertion failed.");
            }
        }

        $historyStmt->close();

        // STEP 17: Record general audit activity
        $changedFieldList = implode(', ', $changedFields);

        $auditSuccess = log_audit(
            'PATIENT_UPDATED',
            'patient',
            $patientId,
            'Patient information updated. Changed fields: ' . $changedFieldList
        );

        if (!$auditSuccess) {
            throw new Exception("Patient audit logging failed.");
        }
    }

    // STEP 18: Commit transaction
    $conn->commit();

    // Clear CSRF token after successful submission
    unset($_SESSION['patient_edit_csrf']);

    // STEP 19: Generate patient code
    $patientCode = 'PT-' . str_pad(
        $patientId,
        6,
        '0',
        STR_PAD_LEFT
    );

} catch (Exception $e) {

    // Rollback everything if any operation fails
    $conn->rollback();

    error_log("Patient update error: " . $e->getMessage());

    http_response_code(500);
    exit("Unable to update patient information. Please try again.");
}

// STEP 20: Safe output helper
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Patient Update Result</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <?php if (!empty($changedFields)): ?>

            <h1>Patient Updated Successfully!</h1>

            <p>
                Patient information has been updated.
            </p>

            <p>
                <strong>Changed fields:</strong>
                <?php echo e(implode(', ', $changedFields)); ?>
            </p>

        <?php else: ?>

            <h1>No Changes Detected</h1>

            <p>
                The submitted information was identical
                to the existing patient information.
            </p>

            <p>
                No unnecessary update or history record was created.
            </p>

        <?php endif; ?>

        <h2><?php echo e($patientCode); ?></h2>

        <?php if ($duplicatePhone): ?>

            <p>
                <strong>Warning:</strong>
                Another patient already uses this phone number.
                The update was allowed.
            </p>

        <?php endif; ?>

        <hr>

        <a href="<?php echo BASE_URL; ?>/modules/patients/view.php?id=<?php echo (int) $patientId; ?>">
            View Patient Details
        </a>

        <br><br>

        <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
            Back to Patient List
        </a>

    </section>

</main>

</body>

</html>
