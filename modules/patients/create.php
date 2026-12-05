
<?php

require_once "../../includes/auth_check.php";
require_once "../../config/app.php";

// Only Admin and Receptionist can register patients
require_role(['admin', 'receptionist']);

// Generate CSRF token
if (empty($_SESSION['patient_csrf'])) {
    $_SESSION['patient_csrf'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register Patient | Clinic & Pharmacy</title>

    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

    <main class="container">

        <section class="welcome">

            <h1>Register New Patient</h1>

            <p>
                Enter the patient's information to create a new patient record.
            </p>

            <hr>

            <form
                action="<?php echo BASE_URL; ?>/modules/patients/store.php"
                method="POST"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['patient_csrf']); ?>"
                >

                <h3>Personal Information</h3>

                <label for="full_name">Full Name</label><br>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    required
                >

                <br><br>

                <label for="date_of_birth">Date of Birth</label><br>

                <input
                    type="date"
                    id="date_of_birth"
                    name="date_of_birth"
                    max="<?php echo date('Y-m-d'); ?>"
                    required
                >

                <br><br>

                <label for="gender">Gender</label><br>

                <select id="gender" name="gender" required>

                    <option value="">Select gender</option>

                    <option value="male">Male</option>

                    <option value="female">Female</option>

                    <option value="other">Other</option>

                    <option value="prefer_not_to_say">
                        Prefer not to say
                    </option>

                </select>

                <br><br>

                <h3>Contact Information</h3>

                <label for="phone_number">Phone Number</label><br>

                <input
                    type="tel"
                    id="phone_number"
                    name="phone_number"
                    maxlength="20"
                    placeholder="01XXXXXXXXX"
                    required
                >

                <br><br>

                <label for="email">Email Address (Optional)</label><br>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="100"
                >

                <br><br>

                <label for="address">Address (Optional)</label><br>

                <textarea
                    id="address"
                    name="address"
                    rows="4"
                ></textarea>

                <br><br>

                <button type="submit">
                    Register Patient
                </button>

            </form>

            <br>

            <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
                Back to Patient Management
            </a>

        </section>

    </main>

</body>

</html>
