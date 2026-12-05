<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist']);

// STEP 1: Validate Doctor ID
$doctorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$doctorId || $doctorId <= 0) {
    http_response_code(400);
    exit("Invalid Doctor ID.");
}

// STEP 2: Fetch Doctor information
$stmt = $conn->prepare(
    "SELECT
        d.doctor_id,
        d.user_id,
        d.full_name,
        d.specialization,
        d.qualification,
        d.experience_years,
        d.consultation_fee,
        d.default_consultation_minutes,
        d.daily_appointment_limit,
        d.professional_bio,
        d.created_at,
        d.updated_at,
        u.username,
        u.email,
        u.status AS account_status
     FROM doctors d
     INNER JOIN users u
        ON d.user_id = u.user_id
     WHERE d.doctor_id = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to retrieve Doctor information.");
}

$stmt->bind_param("i", $doctorId);
$stmt->execute();

$doctor = $stmt->get_result()->fetch_assoc();

$stmt->close();

// STEP 3: Check whether Doctor exists
if (!$doctor) {
    http_response_code(404);
    exit("Doctor profile not found.");
}

// STEP 4: Generate Doctor Code
$doctorCode = 'DOC-' . str_pad(
    $doctor['doctor_id'],
    6,
    '0',
    STR_PAD_LEFT
);

// STEP 5: Escape output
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

    <title>Doctor Details | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Doctor Details</h1>

        <p>
            Complete professional information about the registered Doctor.
        </p>

        <hr>

        <h2><?php echo e($doctorCode); ?></h2>

        <h3>Professional Information</h3>

        <p>
            <strong>Doctor Name:</strong>
            <?php echo e($doctor['full_name']); ?>
        </p>

        <p>
            <strong>Specialization:</strong>
            <?php echo e($doctor['specialization']); ?>
        </p>

        <p>
            <strong>Qualification:</strong>
            <?php echo e($doctor['qualification']); ?>
        </p>

        <p>
            <strong>Experience:</strong>

            <?php
            echo $doctor['experience_years'] !== null
                ? e($doctor['experience_years']) . ' years'
                : 'Not provided';
            ?>

        </p>

        <p>
            <strong>Consultation Fee:</strong>
            ৳<?php echo number_format((float) $doctor['consultation_fee'], 2); ?>
        </p>

        <p>
            <strong>Default Consultation Duration:</strong>
            <?php echo (int) $doctor['default_consultation_minutes']; ?>
            minutes
        </p>

        <p>
            <strong>Daily Appointment Limit:</strong>
            <?php echo (int) $doctor['daily_appointment_limit']; ?>
        </p>

        <p>
            <strong>Professional Bio:</strong>
            <br>

            <?php
            echo $doctor['professional_bio'] !== ''
                ? nl2br(e($doctor['professional_bio']))
                : 'Not provided';
            ?>

        </p>

        <hr>

        <h3>Staff Account Information</h3>

        <p>
            <strong>Username:</strong>
            <?php echo e($doctor['username']); ?>
        </p>

        <p>
            <strong>Email:</strong>
            <?php echo e($doctor['email']); ?>
        </p>

        <p>
            <strong>Account Status:</strong>
            <?php echo e(ucfirst($doctor['account_status'])); ?>
        </p>

        <hr>

        <h3>Record Information</h3>

        <p>
            <strong>Profile Created:</strong>
            <?php echo date('d M Y, h:i A', strtotime($doctor['created_at'])); ?>
        </p>

        <p>
            <strong>Last Updated:</strong>
            <?php echo date('d M Y, h:i A', strtotime($doctor['updated_at'])); ?>
        </p>

        <hr>

        <a href="<?php echo BASE_URL; ?>/modules/doctors/index.php">
            Back to Doctor List
        </a>

    </section>

</main>

</body>
</html>
