
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";

require_role(['admin']);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard</title>
</head>

<body>

    <h1>Admin Dashboard</h1>

    <p>
        Welcome,
        <?php echo htmlspecialchars($_SESSION['username']); ?>
    </p>

    <p>
        Role:
        <?php echo htmlspecialchars($_SESSION['role']); ?>
    </p>

    <hr>

    <h2>Management</h2>

    <ul>

        <li>
            <a href="<?php echo BASE_URL; ?>/modules/admin/staff/index.php">
                Staff Management
            </a>
        </li>

        <li>
            <a href="<?php echo BASE_URL; ?>/modules/admin/audit_logs/index.php">
                Audit Logs
            </a>
        </li>

        <li>
            <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
                Patient Management
            </a>
        </li>
        <li>
            <a href="<?php echo BASE_URL; ?>/modules/doctors/index.php">
                Doctor Management
            </a>
        </li>

        <li>
            <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/index.php">
                Doctor Schedules
            </a>
        </li>
        <li>View Reports (Coming Soon)</li>

        <li>
            <a href="<?php echo BASE_URL; ?>/modules/auth/change_password.php">
                Change My Password
            </a>
        </li>

    </ul>

    <hr>

    <a href="<?php echo BASE_URL; ?>/index.php">
        Back to Home
    </a>

    <form
        action="<?php echo BASE_URL; ?>/modules/auth/logout.php"
        method="POST"
        style="display: inline;"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION['logout_csrf']); ?>"
        >

        <button type="submit">Logout</button>

    </form>

</body>

</html>
