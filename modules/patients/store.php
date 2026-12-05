
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../includes/audit.php";

// STEP 1: Only Admin and Receptionist can register patients
require_role(['admin', 'receptionist']);

// STEP 2: Only POST requests are allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 3: Verify CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['patient_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid CSRF token.");
}

// STEP 4: Collect form data
$fullName = trim($_POST['full_name'] ?? '');
$dateOfBirth = trim($_POST['date_of_birth'] ?? '');
$gender = trim($_POST['gender'] ?? '');
$phoneNumber = trim($_POST['phone_number'] ?? '');
$email = trim($_POST['email'] ?? '');
$address = trim($_POST['address'] ?? '');

$errors = [];

// STEP 5: Validate full name
if ($fullName === '') {
    $errors[] = "Full name is required.";
} elseif (mb_strlen($fullName) > 150) {
    $errors[] = "Full name cannot exceed 150 characters.";
}

// STEP 6: Validate date of birth
$dateObject = DateTime::createFromFormat('!Y-m-d', $dateOfBirth);
$dateErrors = DateTime::getLastErrors();

$validDate = (
    $dateObject !== false &&
    ($dateErrors === false ||
        ($dateErrors['warning_count'] === 0 &&
         $dateErrors['error_count'] === 0)) &&
    $dateObject->format('Y-m-d') === $dateOfBirth
);

if (!$validDate) {
    $errors[] = "Please enter a valid date of birth.";
} elseif ($dateOfBirth > date('Y-m-d')) {
    $errors[] = "Date of birth cannot be in the future.";
}

// STEP 7: Validate gender
$allowedGenders = [
    'male',
    'female',
    'other',
    'prefer_not_to_say'
];

if (!in_array($gender, $allowedGenders, true)) {
    $errors[] = "Please select a valid gender.";
}

// STEP 8: Normalize and validate Bangladesh phone number
$phoneNumber = preg_replace('/[\s-]+/', '', $phoneNumber);

if (str_starts_with($phoneNumber, '+8801')) {
    $phoneNumber = '0' . substr($phoneNumber, 4);
}

if (!preg_match('/^01[3-9][0-9]{8}$/', $phoneNumber)) {
    $errors[] = "Please enter a valid Bangladesh phone number.";
}

// STEP 9: Validate optional email
if ($email !== '') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email cannot exceed 100 characters.";
    }
} else {
    $email = null;
}

// STEP 10: Validate optional address
if (mb_strlen($address) > 5000) {
    $errors[] = "Address is too long.";
}

if ($address === '') {
    $address = null;
}

// STEP 11: Stop if validation fails
if (!empty($errors)) {

    http_response_code(422);

    echo "<h2>Patient Registration Failed</h2>";

    foreach ($errors as $error) {
        echo "<p>" . htmlspecialchars($error) . "</p>";
    }

    echo '<a href="' . BASE_URL . '/modules/patients/create.php">Go Back</a>';

    exit;
}

// STEP 12: Check whether this phone number already exists
// Duplicate phone numbers are allowed.
$duplicatePhone = false;

$duplicateStmt = $conn->prepare(
    "SELECT patient_id
     FROM patients
     WHERE phone_number = ?
     LIMIT 1"
);

if (!$duplicateStmt) {
    error_log("Duplicate check preparation failed: " . $conn->error);
    http_response_code(500);
    exit("Unable to process patient registration.");
}

$duplicateStmt->bind_param("s", $phoneNumber);
$duplicateStmt->execute();

$duplicateResult = $duplicateStmt->get_result();

if ($duplicateResult->num_rows > 0) {
    $duplicatePhone = true;
}

$duplicateStmt->close();

// STEP 13: Insert patient using a database transaction
$conn->begin_transaction();

try {

    $createdBy = (int) $_SESSION['user_id'];

    $stmt = $conn->prepare(
        "INSERT INTO patients (
            full_name,
            date_of_birth,
            gender,
            phone_number,
            email,
            address,
            registration_source,
            created_by
        )
        VALUES (?, ?, ?, ?, ?, ?, 'receptionist', ?)"
    );

    if (!$stmt) {
        throw new Exception("Patient insert preparation failed.");
    }

    $stmt->bind_param(
        "ssssssi",
        $fullName,
        $dateOfBirth,
        $gender,
        $phoneNumber,
        $email,
        $address,
        $createdBy
    );

    if (!$stmt->execute()) {
        throw new Exception("Patient insertion failed.");
    }

    // Get automatically generated patient ID
    $patientId = (int) $conn->insert_id;

    $stmt->close();

    // STEP 14: Generate Patient ID
    $patientCode = 'PT-' . str_pad(
        (string) $patientId,
        6,
        '0',
        STR_PAD_LEFT
    );

    // STEP 15: Record audit activity
    $auditSuccess = log_audit(
        'PATIENT_REGISTERED',
        'patient',
        $patientId,
        'Patient ' . $patientCode . ' registered successfully.'
    );

    if (!$auditSuccess) {
        throw new Exception("Patient audit logging failed.");
    }

    // STEP 16: Commit transaction
    $conn->commit();

} catch (Throwable $e) {

    // Roll back patient insertion if anything fails
    $conn->rollback();

    error_log("Patient registration error: " . $e->getMessage());

    http_response_code(500);
    exit("Patient registration failed. Please try again.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Patient Registered | Clinic & Pharmacy</title>

    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

    <main class="container">

        <section class="welcome">

            <h1>Patient Registered Successfully!</h1>

            <p>
                The patient record has been saved successfully.
            </p>

            <hr>

            <h3>Patient ID</h3>

            <h1>
                <?php echo htmlspecialchars($patientCode); ?>
            </h1>

            <?php if ($duplicatePhone): ?>

                <p>
                    <strong>Notice:</strong>
                    Another patient record already uses this phone number.
                    The registration was allowed because family members
                    may share the same phone number.
                </p>

            <?php endif; ?>

            <p>
                Please keep this Patient ID for future reference.
            </p>

            <a href="<?php echo BASE_URL; ?>/modules/patients/create.php">
                Register Another Patient
            </a>

        </section>

    </main>

</body>

</html>
