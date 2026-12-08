<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin', 'receptionist', 'doctor']);

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$role = $_SESSION['role'];
$isAdmin = ($role === 'admin');

// Which doctor?
$doctorId = 0;

if ($role === 'doctor') {

    // A doctor can only see their own leave / special hours
    $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $own = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$own) {
        http_response_code(404);
        exit("Doctor profile not found.");
    }

    $doctorId = (int) $own['doctor_id'];

} else {
    $doctorId = max(0, (int) ($_GET['doctor_id'] ?? 0));
}

// Doctor list (admin / receptionist)
$doctors = [];

if ($role !== 'doctor') {

    $res = $conn->query(
        "SELECT doctor_id, full_name, specialization
         FROM doctors ORDER BY full_name ASC"
    );

    if (!$res) {
        http_response_code(500);
        exit("Unable to retrieve doctors.");
    }

    while ($row = $res->fetch_assoc()) {
        $doctors[] = $row;
    }

    if ($doctorId === 0 && count($doctors) > 0) {
        $doctorId = (int) $doctors[0]['doctor_id'];
    }
}

$selectedDoctor = null;

if ($doctorId > 0) {
    $stmt = $conn->prepare(
        "SELECT doctor_id, full_name, specialization, daily_appointment_limit
         FROM doctors WHERE doctor_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $doctorId);
    $stmt->execute();
    $selectedDoctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$selectedDoctor) {
        http_response_code(404);
        exit("Doctor not found.");
    }
}

$today = date('Y-m-d');
$leaves = [];
$specials = [];
$limits = [];

if ($selectedDoctor) {

    $stmt = $conn->prepare(
        "SELECT exception_id, exception_type, start_date, end_date,
                start_time, end_time, reason
         FROM doctor_schedule_exceptions
         WHERE doctor_id = ? AND end_date >= ?
         ORDER BY start_date ASC, start_time ASC"
    );
    $stmt->bind_param("is", $doctorId, $today);
    $stmt->execute();

    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if ($row['exception_type'] === 'leave') {
            $leaves[] = $row;
        } else {
            $specials[] = $row;
        }
    }

    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT limit_id, limit_date, max_appointments
         FROM doctor_daily_limits
         WHERE doctor_id = ? AND limit_date >= ?
         ORDER BY limit_date ASC"
    );
    $stmt->bind_param("is", $doctorId, $today);
    $stmt->execute();
    $limits = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$flash = sched_take_flash();
$old = ($flash && is_array($flash['old'])) ? $flash['old'] : [];
$csrf = sched_csrf_token();
$base = BASE_URL . "/modules/doctors/schedules";

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave & Special Hours | Clinic & Pharmacy</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Leave, Special Hours & Date Limits</h1>

        <p>
            Dates are in Bangladesh time. Leave blocks a doctor for the whole day.
            Special hours replace the regular weekly hours for that one date.
            A date limit replaces the normal appointment limit for that date.
        </p>

        <hr>

        <?php if ($flash): ?>
            <div style="color:<?php echo $flash['type'] === 'error' ? '#b00020' : '#146c2e'; ?>;">
                <?php foreach ($flash['messages'] as $m): ?>
                    <p><?php echo e($m); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($role !== 'doctor'): ?>

            <form method="GET" action="">
                <label for="doctor_id">Select Doctor</label>
                <br>
                <select name="doctor_id" id="doctor_id">
                    <?php foreach ($doctors as $d): ?>
                        <option value="<?php echo (int) $d['doctor_id']; ?>"
                            <?php echo $doctorId === (int) $d['doctor_id'] ? 'selected' : ''; ?>>
                            <?php echo e($d['full_name'] . ' - ' . $d['specialization']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">View</button>
            </form>

            <hr>

        <?php endif; ?>

        <?php if (!$selectedDoctor): ?>

            <p>No doctor profile is currently available.</p>

        <?php else: ?>

            <h2><?php echo e($selectedDoctor['full_name']); ?></h2>
            <p>
                <strong>Specialization:</strong>
                <?php echo e($selectedDoctor['specialization']); ?>
                &nbsp;|&nbsp;
                <strong>Default daily limit:</strong>
                <?php echo (int) $selectedDoctor['daily_appointment_limit']; ?>
            </p>

            <!-- ============ LEAVE ============ -->
            <h3>Upcoming Leave</h3>

            <?php if ($leaves): ?>
                <table border="1" cellpadding="10" cellspacing="0">
                    <thead>
                        <tr>
                            <th>From</th><th>To</th><th>Reason</th>
                            <?php if ($isAdmin): ?><th>Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($leaves as $row): ?>
                        <tr>
                            <td><?php echo e(sched_format_date($row['start_date'])); ?></td>
                            <td><?php echo e(sched_format_date($row['end_date'])); ?></td>
                            <td><?php echo e($row['reason'] ?: '-'); ?></td>
                            <?php if ($isAdmin): ?>
                                <td>
                                    <form method="POST" action="<?php echo $base; ?>/exception_delete.php"
                                          onsubmit="return confirm('Delete this leave entry?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                                        <input type="hidden" name="kind" value="exception">
                                        <input type="hidden" name="id" value="<?php echo (int) $row['exception_id']; ?>">
                                        <button type="submit">Delete</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No upcoming leave.</p>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <h4>Add Leave</h4>
                <form method="POST" action="<?php echo $base; ?>/exception_store.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="kind" value="leave">
                    <input type="hidden" name="doctor_id" value="<?php echo $doctorId; ?>">
                    From <input type="date" name="start_date" min="<?php echo e($today); ?>" required
                                value="<?php echo e($old['start_date'] ?? ''); ?>">
                    To <input type="date" name="end_date" min="<?php echo e($today); ?>" required
                              value="<?php echo e($old['end_date'] ?? ''); ?>">
                    <br><br>
                    Reason (optional)
                    <input type="text" name="reason" maxlength="255"
                           value="<?php echo e($old['reason'] ?? ''); ?>">
                    <button type="submit">Add Leave</button>
                </form>
            <?php endif; ?>

            <hr>

            <!-- ============ SPECIAL HOURS ============ -->
            <h3>Upcoming Special Hours</h3>

            <?php if ($specials): ?>
                <table border="1" cellpadding="10" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Date</th><th>Start</th><th>End</th><th>Reason</th>
                            <?php if ($isAdmin): ?><th>Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($specials as $row): ?>
                        <tr>
                            <td><?php echo e(sched_format_date($row['start_date'])); ?></td>
                            <td><?php echo e(sched_format_time($row['start_time'])); ?></td>
                            <td><?php echo e(sched_format_time($row['end_time'])); ?></td>
                            <td><?php echo e($row['reason'] ?: '-'); ?></td>
                            <?php if ($isAdmin): ?>
                                <td>
                                    <form method="POST" action="<?php echo $base; ?>/exception_delete.php"
                                          onsubmit="return confirm('Delete these special hours?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                                        <input type="hidden" name="kind" value="exception">
                                        <input type="hidden" name="id" value="<?php echo (int) $row['exception_id']; ?>">
                                        <button type="submit">Delete</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No upcoming special hours.</p>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <h4>Add Special Hours</h4>
                <form method="POST" action="<?php echo $base; ?>/exception_store.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="kind" value="special_hours">
                    <input type="hidden" name="doctor_id" value="<?php echo $doctorId; ?>">
                    Date <input type="date" name="start_date" min="<?php echo e($today); ?>" required
                                value="<?php echo e($old['start_date'] ?? ''); ?>">
                    Start <input type="time" name="start_time" required
                                 value="<?php echo e(substr((string) ($old['start_time'] ?? ''), 0, 5)); ?>">
                    End <input type="time" name="end_time" required
                               value="<?php echo e(substr((string) ($old['end_time'] ?? ''), 0, 5)); ?>">
                    <br><br>
                    Reason (optional)
                    <input type="text" name="reason" maxlength="255"
                           value="<?php echo e($old['reason'] ?? ''); ?>">
                    <button type="submit">Add Special Hours</button>
                </form>
            <?php endif; ?>

            <hr>

            <!-- ============ DATE LIMITS ============ -->
            <h3>Upcoming Date-specific Appointment Limits</h3>

            <?php if ($limits): ?>
                <table border="1" cellpadding="10" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Date</th><th>Max Appointments</th>
                            <?php if ($isAdmin): ?><th>Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($limits as $row): ?>
                        <tr>
                            <td><?php echo e(sched_format_date($row['limit_date'])); ?></td>
                            <td><?php echo (int) $row['max_appointments']; ?></td>
                            <?php if ($isAdmin): ?>
                                <td>
                                    <form method="POST" action="<?php echo $base; ?>/exception_delete.php"
                                          onsubmit="return confirm('Delete this date limit?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                                        <input type="hidden" name="kind" value="limit">
                                        <input type="hidden" name="id" value="<?php echo (int) $row['limit_id']; ?>">
                                        <button type="submit">Delete</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No date-specific limits.</p>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <h4>Set Limit for a Date</h4>
                <form method="POST" action="<?php echo $base; ?>/exception_store.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="kind" value="daily_limit">
                    <input type="hidden" name="doctor_id" value="<?php echo $doctorId; ?>">
                    Date <input type="date" name="start_date" min="<?php echo e($today); ?>" required
                                value="<?php echo e($old['start_date'] ?? ''); ?>">
                    Max appointments
                    <input type="number" name="max_appointments" min="1"
                           max="<?php echo (int) $selectedDoctor['daily_appointment_limit']; ?>" required
                           value="<?php echo e($old['max_appointments'] ?? ''); ?>">
                    <button type="submit">Set Limit</button>
                </form>
            <?php endif; ?>

        <?php endif; ?>

        <hr>

        <a href="<?php echo $base; ?>/index.php?doctor_id=<?php echo (int) $doctorId; ?>">
            Back to Weekly Schedule
        </a>

    </section>

</main>

</body>
</html>
