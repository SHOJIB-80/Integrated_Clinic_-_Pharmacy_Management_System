<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin']);

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$scheduleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$scheduleId || $scheduleId <= 0) {
    http_response_code(400);
    exit("Invalid schedule ID.");
}

// Schedule + doctor
$stmt = $conn->prepare(
    "SELECT s.schedule_id, s.doctor_id, s.day_of_week, s.start_time, s.end_time,
            s.daily_appointment_limit, s.is_active,
            d.full_name, d.specialization
     FROM doctor_schedules s
     INNER JOIN doctors d ON d.doctor_id = s.doctor_id
     WHERE s.schedule_id = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to retrieve schedule.");
}

$stmt->bind_param("i", $scheduleId);
$stmt->execute();
$schedule = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$schedule) {
    http_response_code(404);
    exit("Schedule not found.");
}

// Breaks
$stmt = $conn->prepare(
    "SELECT break_start, break_end
     FROM doctor_schedule_breaks
     WHERE schedule_id = ?
     ORDER BY break_start ASC"
);
$stmt->bind_param("i", $scheduleId);
$stmt->execute();
$breaks = [];

foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
    $breaks[] = [$b['break_start'], $b['break_end']];
}

$stmt->close();

$values = [
    'doctor_id' => (int) $schedule['doctor_id'],
    'day_of_week' => (int) $schedule['day_of_week'],
    'start_time' => $schedule['start_time'],
    'end_time' => $schedule['end_time'],
    'daily_appointment_limit' => $schedule['daily_appointment_limit'] ?? '',
    'is_active' => (int) $schedule['is_active'],
    'breaks' => $breaks
];

$flash = sched_take_flash();

if ($flash && is_array($flash['old'])) {
    $values = array_merge($values, $flash['old']);
    $values['doctor_id'] = (int) $schedule['doctor_id'];
}

$formAction = BASE_URL . "/modules/doctors/schedules/update.php";
$isEdit = true;
$formDoctor = [
    'doctor_id' => $schedule['doctor_id'],
    'full_name' => $schedule['full_name']
];
$formDoctors = [];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Doctor Schedule | Clinic & Pharmacy</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Edit Doctor Schedule</h1>

        <p>Schedule #<?php echo (int) $scheduleId; ?></p>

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

        <?php require __DIR__ . "/_schedule_form.php"; ?>

    </section>

</main>

</body>
</html>
