
<?php

require_once "../../../includes/auth_check.php";
require_once "../../../config/database.php";
require_once "../../../config/app.php";

require_role(['admin']);

// Retrieve all staff accounts
$sql = "SELECT
            user_id,
            username,
            email,
            role,
            status,
            created_at
        FROM users
        ORDER BY user_id ASC";

$result = $conn->query($sql);

if (!$result) {
    die("Failed to retrieve staff accounts.");
}

// Generate CSRF token for status changes
if (empty($_SESSION['status_csrf'])) {
    $_SESSION['status_csrf'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Management | Clinic & Pharmacy</title>

    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

    <main class="container">

        <section class="welcome">

            <h1>Staff Management</h1>

            <p>Manage staff accounts in your clinic and pharmacy system.</p>

            <hr>

            <h2>Staff Accounts</h2>

            <p>
                Total Accounts:
                <strong><?php echo $result->num_rows; ?></strong>
            </p>

            <p>
                <a href="<?php echo BASE_URL; ?>/modules/admin/staff/create.php">
                    + Create New Staff
                </a>
            </p>

            <table border="1" cellpadding="10" cellspacing="0">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($staff = $result->fetch_assoc()): ?>

                            <tr>

                                <td><?php echo (int)$staff['user_id']; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($staff['username']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($staff['email']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars(ucfirst($staff['role'])); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars(ucfirst($staff['status'])); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($staff['created_at']); ?>
                                </td>

                                <td>

                                    <?php if ($staff['role'] !== 'admin'): ?>

                                        <a href="<?php echo BASE_URL; ?>/modules/admin/staff/edit.php?id=<?php echo (int)$staff['user_id']; ?>">
                                            Edit
                                        </a>

                                        <form
                                            action="<?php echo BASE_URL; ?>/modules/admin/staff/toggle_status.php"
                                            method="POST"
                                            style="display:inline;"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo htmlspecialchars($_SESSION['status_csrf']); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?php echo (int)$staff['user_id']; ?>"
                                            >

                                            <button type="submit">
                                                <?php echo $staff['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        Admin Account

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7">No staff accounts found.</td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

            <br>

            <a href="<?php echo BASE_URL; ?>/modules/admin/dashboard.php">
                Back to Dashboard
            </a>

        </section>

    </main>

</body>

</html>

<?php

$result->free();
$conn->close();

?>
