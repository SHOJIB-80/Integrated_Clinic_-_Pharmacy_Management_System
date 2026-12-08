<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin']);

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Doctors
$formDoctors = [];
$res = $conn->query(
    "SELECT doctor_id, full_name, specialization
     FROM doctors
     ORDER BY full_name ASC"
);

if (!$res) {
    http_response_code(500);
    exit("Unable to retrieve doctors.");
}

while ($row = $res->fetch_assoc()) {
    $formDoctors[] = $row;
}

// Values (defaults, GET preselection, or the previous failed submission)
$values = [
    'doctor_id' => max(0, (int) ($_GET['doctor_id'] ?? 0)),
    'day_of_week' => 0,
    'start_time' => '',
    'end_time' => '',
    'daily_appointment_limit' => '',
    'is_active' => 1,
    'breaks' => []
];

$flash = sched_take_flash();

if ($flash && is_array($flash['old'])) {
    $values = array_merge($values, $flash['old']);
}

$formAction = BASE_URL . "/modules/doctors/schedules/store.php";
$isEdit = false;
$scheduleId = 0;
$formDoctor = null;

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Doctor Schedule | Clinic & Pharmacy</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Create Doctor Schedule</h1>

        <p>Add a weekly working session for a doctor.</p>

        <hr>

        <?php if ($flash && $flash['type'] === 'error'): ?>
            <div style="color:#b00020;">
                <strong>Please fix the following:</strong>
                <ul>
                    <?php foreach ($flash['messages'] as $m): ?>
                        <li><?php echo e($m); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (count($formDoctors) === 0): ?>

            <p>No doctor profiles exist yet. Create a doctor profile first.</p>

        <?php else: ?>

            <?php require __DIR__ . "/_schedule_form.php"; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
