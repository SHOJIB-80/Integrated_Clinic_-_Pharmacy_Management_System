
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist']);

// Generate CSRF token
if (empty($_SESSION['patient_edit_csrf'])) {
    $_SESSION['patient_edit_csrf'] = bin2hex(random_bytes(32));
}

// Get patient ID
$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$patientId || $patientId <= 0) {
    http_response_code(400);
    exit("Invalid patient ID.");
}

// Fetch patient information
$stmt = $conn->prepare(
    "SELECT
        patient_id,
        full_name,
        date_of_birth,
        gender,
        phone_number,
        email,
        address,
        status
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

$result = $stmt->get_result();
$patient = $result->fetch_assoc();

$stmt->close();

if (!$patient) {
    http_response_code(404);
    exit("Patient not found.");
}

// Generate Patient Code
$patientCode = 'PT-' . str_pad(
    $patient['patient_id'],
    6,
    '0',
    STR_PAD_LEFT
);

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

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Patient | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Edit Patient Information</h1>

        <p>
            Update the information of an existing patient.
        </p>

        <hr>

        <h3><?php echo e($patientCode); ?></h3>

        <form
            action="<?php echo BASE_URL; ?>/modules/patients/update.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION['patient_edit_csrf']); ?>"
            >

            <input
                type="hidden"
                name="patient_id"
                value="<?php echo (int) $patient['patient_id']; ?>"
            >

            <h3>Personal Information</h3>

            <label for="full_name">Full Name</label>
            <br>

            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="150"
                value="<?php echo e($patient['full_name']); ?>"
                required
            >

            <br><br>

            <label for="date_of_birth">Date of Birth</label>
            <br>

            <input
                type="date"
                id="date_of_birth"
                name="date_of_birth"
                max="<?php echo date('Y-m-d'); ?>"
                value="<?php echo e($patient['date_of_birth']); ?>"
                required
            >

            <br><br>

            <label for="gender">Gender</label>
            <br>

            <select id="gender" name="gender" required>

                <option value="male"
                    <?php echo $patient['gender'] === 'male' ? 'selected' : ''; ?>>
                    Male
                </option>

                <option value="female"
                    <?php echo $patient['gender'] === 'female' ? 'selected' : ''; ?>>
                    Female
                </option>

                <option value="other"
                    <?php echo $patient['gender'] === 'other' ? 'selected' : ''; ?>>
                    Other
                </option>

                <option value="prefer_not_to_say"
                    <?php echo $patient['gender'] === 'prefer_not_to_say' ? 'selected' : ''; ?>>
                    Prefer not to say
                </option>

            </select>

            <br><br>

            <h3>Contact Information</h3>

            <label for="phone_number">Phone Number</label>
            <br>

            <input
                type="tel"
                id="phone_number"
                name="phone_number"
                maxlength="20"
                value="<?php echo e($patient['phone_number']); ?>"
                required
            >

            <br><br>

            <label for="email">Email Address (Optional)</label>
            <br>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="100"
                value="<?php echo e($patient['email']); ?>"
            >

            <br><br>

            <label for="address">Address (Optional)</label>
            <br>

            <textarea
                id="address"
                name="address"
                rows="4"
            ><?php echo e($patient['address']); ?></textarea>

            <br><br>

            <button type="submit">
                Update Patient
            </button>

        </form>

        <br>

        <a href="<?php echo BASE_URL; ?>/modules/patients/view.php?id=<?php echo (int) $patient['patient_id']; ?>">
            Cancel and Go Back
        </a>

    </section>

</main>

</body>

</html>
