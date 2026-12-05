
<?php

require_once "../../includes/session.php";
require_once "../../config/app.php";

// Redirect already logged-in users
if (isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/index.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Login | Clinic & Pharmacy</title>

    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

    <main class="container">

        <section class="welcome">

            <h1>Staff Login</h1>

            <p>Clinic & Pharmacy Management System</p>

            <?php if ($error !== ''): ?>
                <p style="color: red;">
                    <?php echo htmlspecialchars($error); ?>
                </p>
            <?php endif; ?>

            <form action="<?php echo BASE_URL; ?>/modules/auth/process_login.php"
                  method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['login_csrf']); ?>"
                >

                <label>Username</label><br>

                <input
                    type="text"
                    name="username"
                    required
                    autocomplete="username"
                >

                <br><br>

                <label>Password</label><br>

                <input
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >

                <br><br>

                <button type="submit">Login</button>

            </form>

        </section>

    </main>

</body>
</html>
