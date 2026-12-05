
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist']);

// STEP 1: Get patient ID
$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$patientId || $patientId <= 0) {
    http_response_code(400);
    exit("Invalid patient ID.");
}

// STEP 2: Fetch patient information
$stmt = $conn->prepare(
    "SELECT
        patient_id,
        full_name,
        date_of_birth,
        gender,
        phone_number,
        email,
        address,
        status,
        registration_source,
        created_at,
        updated_at
     FROM patients
     WHERE patient_id = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to retrieve patient information.");
}

$stmt->bind_param("i", $patientId);
$stmt->execute();

$patient = $stmt->get_result()->fetch_assoc();

$stmt->close();

// STEP 3: Check patient existence
if (!$patient) {
    http_response_code(404);
    exit("Patient not found.");
}

// STEP 4: Generate patient code
$patientCode = 'PT-' . str_pad(
    $patient['patient_id'],
    6,
    '0',
    STR_PAD_LEFT
);

// STEP 5: Safe output helper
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

    <title>Patient Details | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Patient Details</h1>

        <p>
            Complete information about the registered patient.
        </p>

        <hr>

        <h2><?php echo e($patientCode); ?></h2>

        <p>
            <strong>Patient Name:</strong>
            <?php echo e($patient['full_name']); ?>
        </p>

        <p>
            <strong>Date of Birth:</strong>
            <?php echo date(
                'd M Y',
                strtotime($patient['date_of_birth'])
            ); ?>
        </p>

        <p>
            <strong>Gender:</strong>
            <?php echo e(
                ucwords(str_replace('_', ' ', $patient['gender']))
            ); ?>
        </p>

        <p>
            <strong>Phone Number:</strong>
            <?php echo e($patient['phone_number']); ?>
        </p>

        <p>
            <strong>Email:</strong>
            <?php echo e($patient['email'] ?: 'Not provided'); ?>
        </p>

        <p>
            <strong>Address:</strong>
            <?php echo nl2br(e($patient['address'] ?: 'Not provided')); ?>
        </p>

        <p>
            <strong>Status:</strong>
            <?php echo e(ucfirst($patient['status'])); ?>
        </p>

        <p>
            <strong>Registration Source:</strong>
            <?php echo e(ucfirst($patient['registration_source'])); ?>
        </p>

        <p>
            <strong>Registration Date:</strong>
            <?php echo date(
                'd M Y, h:i A',
                strtotime($patient['created_at'])
            ); ?>
        </p>

        <p>
            <strong>Last Updated:</strong>
            <?php echo date(
                'd M Y, h:i A',
                strtotime($patient['updated_at'])
            ); ?>
        </p>

        <hr>

        <!-- Edit Patient -->
        <a href="<?php echo BASE_URL; ?>/modules/patients/edit.php?id=<?php echo (int) $patient['patient_id']; ?>">
            <button type="button">
                Edit Patient
            </button>
        </a>

        <br><br>

        <!-- Patient Change History -->
        <a href="<?php echo BASE_URL; ?>/modules/patients/history.php?id=<?php echo (int) $patient['patient_id']; ?>">
            <button type="button">
                View Change History
            </button>
        </a>

        <br><br>

        <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
            Back to Patient List
        </a>

    </section>

</main>

</body>

</html>
