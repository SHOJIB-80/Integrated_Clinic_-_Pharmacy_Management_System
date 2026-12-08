
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/session.php';

// Generate CSRF token for logout
if (isset($_SESSION['user_id'])) {

    if (empty($_SESSION['logout_csrf'])) {
        $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
    }
}

?>

<nav class="site-nav" aria-label="Main navigation">
    <div class="site-nav-links">
        <a href="<?php echo BASE_URL; ?>/index.php">Home</a>
        <a href="<?php echo BASE_URL; ?>/index.php#about">About</a>
        <a href="<?php echo BASE_URL; ?>/index.php#contact">Contact</a>

        <?php if (isset($_SESSION['user_id'])): ?>

            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>

                <a href="<?php echo BASE_URL; ?>/modules/admin/dashboard.php">
                    Admin Dashboard
                </a>

            <?php endif; ?>

            <form
                class="nav-logout"
                action="<?php echo BASE_URL; ?>/modules/auth/logout.php"
                method="POST"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['logout_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <button type="submit">Logout</button>

            </form>

        <?php else: ?>

            <a href="<?php echo BASE_URL; ?>/modules/auth/login.php">
                Staff Login
            </a>

        <?php endif; ?>
    </div>

</nav>
