
<?php

require_once "../../../includes/auth_check.php";
require_once "../../../config/database.php";
require_once "../../../config/app.php";

require_role(['admin']);

// Validate staff ID
$staffId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffId || $staffId <= 0) {
    header("Location: " . BASE_URL . "/modules/admin/staff/index.php");
    exit;
}

// Retrieve staff information
$stmt = $conn->prepare(
    "SELECT user_id, username, email, role
     FROM users
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $staffId);
$stmt->execute();

$staff = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Check whether staff exists
if (!$staff) {
    exit("Staff account not found.");
}

// Do not allow editing Admin accounts here
if ($staff['role'] === 'admin') {
    exit("Admin account cannot be edited from Staff Management.");
}

// Generate CSRF token
if (empty($_SESSION['edit_staff_csrf'])) {
    $_SESSION['edit_staff_csrf'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Staff Account | Clinic & Pharmacy</title>

    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

    <main class="container">

        <section class="welcome">

            <h1>Edit Staff Account</h1>

            <p>Update the information of this staff member.</p>

            <hr>

            <form
                action="<?php echo BASE_URL; ?>/modules/admin/staff/update.php"
                method="POST"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['edit_staff_csrf']); ?>"
                >

                <input
                    type="hidden"
                    name="user_id"
                    value="<?php echo (int)$staff['user_id']; ?>"
                >

                <label for="username">Username</label><br>

                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="50"
                    value="<?php echo htmlspecialchars($staff['username']); ?>"
                    required
                >

                <br><br>

                <label for="email">Email Address</label><br>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="100"
                    value="<?php echo htmlspecialchars($staff['email']); ?>"
                    required
                >

                <br><br>

                <label for="role">Staff Role</label><br>

                <select id="role" name="role" required>

                    <option value="receptionist"
                        <?php echo $staff['role'] === 'receptionist' ? 'selected' : ''; ?>>
                        Receptionist
                    </option>

                    <option value="doctor"
                        <?php echo $staff['role'] === 'doctor' ? 'selected' : ''; ?>>
                        Doctor
                    </option>

                    <option value="pharmacist"
                        <?php echo $staff['role'] === 'pharmacist' ? 'selected' : ''; ?>>
                        Pharmacist
                    </option>

                </select>

                <br><br>

                <button type="submit">
                    Save Changes
                </button>

            </form>

            <br>

            <a href="<?php echo BASE_URL; ?>/modules/admin/staff/index.php">
                Cancel and Go Back
            </a>

        </section>

    </main>

</body>

</html>

<?php

$conn->close();

?>
