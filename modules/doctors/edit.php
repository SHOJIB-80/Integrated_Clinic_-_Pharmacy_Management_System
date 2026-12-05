
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin']);

// STEP 1: Validate Doctor ID
$doctorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$doctorId || $doctorId <= 0) {
    http_response_code(400);
    exit("Invalid Doctor ID.");
}

// STEP 2: Fetch existing Doctor information
$stmt = $conn->prepare(
    "SELECT
        doctor_id,
        user_id,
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

if (!$doctor) {
    http_response_code(404);
    exit("Doctor profile not found.");
}

// STEP 3: Generate CSRF token
if (empty($_SESSION['doctor_edit_csrf'])) {
    $_SESSION['doctor_edit_csrf'] = bin2hex(random_bytes(32));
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

    <title>Edit Doctor Profile | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Edit Doctor Profile</h1>

        <p>Update the professional information of this Doctor.</p>

        <hr>

        <h2><?php echo e($doctorCode); ?></h2>

        <form
            method="POST"
            action="<?php echo BASE_URL; ?>/modules/doctors/update.php"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION['doctor_edit_csrf']); ?>"
            >

            <input
                type="hidden"
                name="doctor_id"
                value="<?php echo (int) $doctor['doctor_id']; ?>"
            >

            <h3>Professional Information</h3>

            <label for="full_name">Doctor Full Name</label><br>

            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="150"
                value="<?php echo e($doctor['full_name']); ?>"
                required
            >

            <br><br>

            <label for="specialization">Specialization</label><br>

            <input
                type="text"
                id="specialization"
                name="specialization"
                maxlength="150"
                value="<?php echo e($doctor['specialization']); ?>"
                required
            >

            <br><br>

            <label for="qualification">Qualification</label><br>

            <input
                type="text"
                id="qualification"
                name="qualification"
                maxlength="255"
                value="<?php echo e($doctor['qualification']); ?>"
                required
            >

            <br><br>

            <label for="experience_years">Experience (Years)</label><br>

            <input
                type="number"
                id="experience_years"
                name="experience_years"
                min="0"
                max="100"
                value="<?php echo e($doctor['experience_years']); ?>"
            >

            <br><br>

            <label for="consultation_fee">Consultation Fee (BDT)</label><br>

            <input
                type="number"
                id="consultation_fee"
                name="consultation_fee"
                min="0"
                max="99999999.99"
                step="0.01"
                value="<?php echo e($doctor['consultation_fee']); ?>"
                required
            >

            <br><br>

            <label for="default_consultation_minutes">
                Default Consultation Duration (Minutes)
            </label><br>

            <input
                type="number"
                id="default_consultation_minutes"
                name="default_consultation_minutes"
                min="1"
                max="1440"
                value="<?php echo e($doctor['default_consultation_minutes']); ?>"
                required
            >

            <br><br>

            <label for="daily_appointment_limit">
                Daily Appointment Limit
            </label><br>

            <input
                type="number"
                id="daily_appointment_limit"
                name="daily_appointment_limit"
                min="1"
                max="1000"
                value="<?php echo e($doctor['daily_appointment_limit']); ?>"
                required
            >

            <br><br>

            <label for="professional_bio">Professional Bio</label><br>

            <textarea
                id="professional_bio"
                name="professional_bio"
                rows="5"
                maxlength="10000"
            ><?php echo e($doctor['professional_bio']); ?></textarea>

            <br><br>

            <button type="submit">
                Update Doctor Profile
            </button>

        </form>

        <br>

        <a href="<?php echo BASE_URL; ?>/modules/doctors/view.php?id=<?php echo (int) $doctor['doctor_id']; ?>">
            Cancel and Return to Doctor Details
        </a>

    </section>

</main>

</body>
</html>
