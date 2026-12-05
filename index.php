
<?php

require_once "includes/auth_check.php";
require_once "config/database.php";

include "includes/header.php";
include "includes/navbar.php";

?>

<main class="container">

    <section class="welcome">

        <h1>
            Welcome,
            <?php echo htmlspecialchars($_SESSION['username']); ?>!
        </h1>

        <p>
            Clinic & Pharmacy Management System
        </p>

        <p class="status">
            Logged in as:
            <strong>
                <?php echo htmlspecialchars($_SESSION['role']); ?>
            </strong>
        </p>

        <?php if ($_SESSION['role'] === 'admin'): ?>

            <p>
                <a href="modules/admin/dashboard.php">
                    Go to Admin Dashboard
                </a>
            </p>

        <?php endif; ?>

    </section>

</main>

<?php

include "includes/footer.php";

?>
