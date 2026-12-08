<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/audit.php";

// Any logged-in staff member may change their OWN password
function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$errors = [];
$success = false;

if (empty($_SESSION['password_csrf'])) {
    $_SESSION['password_csrf'] = bin2hex(random_bytes(32));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['password_csrf'], $token)
    ) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }

    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (strlen($new) < 8 || strlen($new) > 72) {
        $errors[] = "New password must be 8 to 72 characters long.";
    }

    if ($new !== $confirm) {
        $errors[] = "New password and confirmation do not match.";
    }

    if ($new === $current && $new !== '') {
        $errors[] = "New password must be different from the current password.";
    }

    if (!$errors) {

        $userId = (int) $_SESSION['user_id'];

        $stmt = $conn->prepare(
            "SELECT password_hash FROM users WHERE user_id = ? LIMIT 1"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors[] = "Current password is incorrect.";
        } else {

            $hash = password_hash($new, PASSWORD_DEFAULT);

            $conn->begin_transaction();

            try {

                $stmt = $conn->prepare(
                    "UPDATE users SET password_hash = ? WHERE user_id = ?"
                );
                $stmt->bind_param("si", $hash, $userId);

                if (!$stmt->execute()) {
                    throw new Exception("Password update failed.");
                }

                $stmt->close();

                log_audit(
                    "PASSWORD_CHANGED",
                    "user",
                    $userId,
                    "User changed their own password"
                );

                $conn->commit();
                $success = true;

                // New session id after a credential change
                session_regenerate_id(true);
                $_SESSION['password_csrf'] = bin2hex(random_bytes(32));

            } catch (Throwable $ex) {
                $conn->rollback();
                error_log("Password change failed: " . $ex->getMessage());
                $errors[] = "Unable to change the password. Please try again.";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password | Clinic & Pharmacy</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Change My Password</h1>

        <?php if ($success): ?>
            <p style="color:#146c2e;"><strong>Password changed successfully.</strong></p>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div style="color:#b00020;">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?php echo e($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token"
                   value="<?php echo e($_SESSION['password_csrf']); ?>">

            <label for="current_password">Current password</label><br>
            <input type="password" id="current_password" name="current_password"
                   required autocomplete="current-password">
            <br><br>

            <label for="new_password">New password (8-72 characters)</label><br>
            <input type="password" id="new_password" name="new_password"
                   required minlength="8" maxlength="72" autocomplete="new-password">
            <br><br>

            <label for="confirm_password">Confirm new password</label><br>
            <input type="password" id="confirm_password" name="confirm_password"
                   required minlength="8" maxlength="72" autocomplete="new-password">
            <br><br>

            <button type="submit">Change Password</button>

        </form>

        <hr>

        <a href="<?php echo BASE_URL; ?>/index.php">Back to Home</a>

    </section>

</main>

</body>
</html>
