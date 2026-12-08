
<?php

require_once "includes/session.php";
require_once "config/app.php";

if (isset($_SESSION['user_id'])) {
    require_once "includes/auth_check.php";
}

include "includes/header.php";
include "includes/navbar.php";

?>

<?php if (!isset($_SESSION['user_id'])): ?>

<main class="landing-page">
    <section class="landing-hero" id="about">
        <div class="landing-copy">
            <p class="eyebrow"><span class="eyebrow-mark"></span> Clinic &amp; Pharmacy Management</p>
            <h1>Better organized care starts <span>here.</span></h1>
            <p class="landing-intro">
                Keep clinic operations connected with one clear place for patient records,
                doctor profiles, and appointment schedules.
            </p>
            <div class="landing-actions">
                <a class="button button-primary" href="<?php echo BASE_URL; ?>/modules/auth/login.php">
                    Staff sign in <span aria-hidden="true">&rarr;</span>
                </a>
                <a class="button button-secondary" href="#services">Explore the system</a>
            </div>
            <p class="landing-note">A secure workspace for authorized clinic staff.</p>
        </div>

        <div class="care-preview" aria-label="Illustration of the clinic management dashboard">
            <div class="preview-topbar">
                <span class="preview-brand"><span class="preview-brand-mark">+</span> CareDesk</span>
                <span class="preview-avatar" aria-hidden="true">CD</span>
            </div>
            <div class="preview-content">
                <p class="preview-kicker">YOUR CLINIC, IN VIEW</p>
                <h2>Care coordination</h2>
                <p class="preview-subtitle">A simpler way to manage the day.</p>

                <div class="preview-summary">
                    <div class="preview-summary-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M8 3v3m8-3v3M4.5 9h15M6 5h12a2 2 0 0 1 2 2v12H4V7a2 2 0 0 1 2-2Z" />
                            <path d="M9 13h2v2H9zm4 0h2v2h-2z" />
                        </svg>
                    </div>
                    <div>
                        <strong>Schedules at a glance</strong>
                        <span>Keep doctor availability organized</span>
                    </div>
                    <span class="preview-arrow" aria-hidden="true">&rarr;</span>
                </div>

                <div class="preview-summary">
                    <div class="preview-summary-icon preview-summary-icon-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <circle cx="9" cy="8" r="3" />
                            <path d="M3.5 20v-1.5A5.5 5.5 0 0 1 9 13h1a5.5 5.5 0 0 1 5.5 5.5V20h-12Z" />
                            <path d="M16 5.3a3 3 0 0 1 0 5.4m2 3a5 5 0 0 1 2.5 4.3V20h-3" />
                        </svg>
                    </div>
                    <div>
                        <strong>Patient information</strong>
                        <span>Find records when your team needs them</span>
                    </div>
                    <span class="preview-arrow" aria-hidden="true">&rarr;</span>
                </div>

                <div class="preview-footer">
                    <span class="preview-status-dot"></span>
                    Designed for your clinic team
                </div>
            </div>
            <div class="preview-decoration preview-decoration-one" aria-hidden="true"></div>
            <div class="preview-decoration preview-decoration-two" aria-hidden="true"></div>
        </div>
    </section>

    <section class="service-section" id="services" aria-labelledby="services-heading">
        <div class="landing-section-heading">
            <p class="eyebrow">One connected workspace</p>
            <h2 id="services-heading">The essentials, all in one place.</h2>
            <p>Purpose-built tools help your staff stay focused on smooth clinic operations.</p>
        </div>

        <div class="service-grid">
            <article class="service-card">
                <div class="service-icon service-icon-blue" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <circle cx="9" cy="8" r="3" />
                        <path d="M3.5 20v-1.5A5.5 5.5 0 0 1 9 13h1a5.5 5.5 0 0 1 5.5 5.5V20h-12Z" />
                        <path d="M16 5.3a3 3 0 0 1 0 5.4m2 3a5 5 0 0 1 2.5 4.3V20h-3" />
                    </svg>
                </div>
                <h3>Patient records</h3>
                <p>Keep patient information organized and accessible to the right team members.</p>
            </article>

            <article class="service-card">
                <div class="service-icon service-icon-teal" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                        <path d="M4 20a8 8 0 0 1 16 0M19 8v6m-3-3h6" />
                    </svg>
                </div>
                <h3>Doctor directory</h3>
                <p>Maintain doctor profiles and give staff a clear view of clinic providers.</p>
            </article>

            <article class="service-card">
                <div class="service-icon service-icon-violet" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M8 3v3m8-3v3M4.5 9h15M6 5h12a2 2 0 0 1 2 2v12H4V7a2 2 0 0 1 2-2Z" />
                        <path d="m9 15 2 2 4-4" />
                    </svg>
                </div>
                <h3>Doctor schedules</h3>
                <p>Review weekly availability, breaks, leave, and special schedule exceptions.</p>
            </article>
        </div>
    </section>

    <section class="landing-cta" id="contact">
        <div>
            <p class="eyebrow">For clinic staff</p>
            <h2>Ready to get to work?</h2>
            <p>Sign in to open the tools available for your role.</p>
        </div>
        <a class="button button-light" href="<?php echo BASE_URL; ?>/modules/auth/login.php">
            Go to staff login <span aria-hidden="true">&rarr;</span>
        </a>
    </section>
</main>

<?php else: ?>

<main class="container home-page">

    <section class="welcome home-hero" id="about">

        <p class="eyebrow">Clinic &amp; Pharmacy Management System</p>

        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?>!</h1>

        <p class="status">
            Logged in as
            <strong><?php echo htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></strong>
        </p>

    </section>

    <section class="home-links-section" aria-labelledby="quick-links-heading">
        <div class="section-heading">
            <h2 id="quick-links-heading">Quick links</h2>
            <p>Go directly to the tools available for your role.</p>
        </div>

        <ul class="quick-links">
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <li>
                    <a class="quick-link-card" href="modules/admin/dashboard.php">
                        <span class="quick-link-title">Admin dashboard</span>
                        <span class="quick-link-description">Manage staff and review system activity.</span>
                    </a>
                </li>
            <?php endif; ?>

            <?php if (in_array($_SESSION['role'], ['admin', 'receptionist'], true)): ?>
                <li>
                    <a class="quick-link-card" href="modules/patients/index.php">
                        <span class="quick-link-title">Patients</span>
                        <span class="quick-link-description">View and manage patient records.</span>
                    </a>
                </li>
            <?php endif; ?>

            <?php if (in_array($_SESSION['role'], ['admin', 'receptionist', 'doctor'], true)): ?>
                <li>
                    <a class="quick-link-card" href="modules/doctors/index.php">
                        <span class="quick-link-title">Doctors</span>
                        <span class="quick-link-description">Browse doctor profiles.</span>
                    </a>
                </li>
                <li>
                    <a class="quick-link-card" href="modules/doctors/schedules/index.php">
                        <span class="quick-link-title"><?php echo $_SESSION['role'] === 'doctor' ? 'My schedule' : 'Doctor schedules'; ?></span>
                        <span class="quick-link-description">Review weekly availability and schedules.</span>
                    </a>
                </li>
            <?php endif; ?>

            <li>
                <a class="quick-link-card" href="modules/auth/change_password.php">
                    <span class="quick-link-title">Change password</span>
                    <span class="quick-link-description">Update your account password.</span>
                </a>
            </li>
        </ul>
    </section>

</main>

<?php endif; ?>

<?php

include "includes/footer.php";

?>
