<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/audit.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin']);

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/*
 * GET  : confirmation page
 * POST : delete (CSRF protected)
 *
 * Deleting a weekly schedule also deletes its breaks (ON DELETE CASCADE).
 * Deactivating is the safer option once appointments exist, so the
 * confirmation page recommends it.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    sched_require_post_csrf();

    $scheduleId = filter_var($_POST['schedule_id'] ?? '', FILTER_VALIDATE_INT);

    if (!$scheduleId || $scheduleId <= 0) {
        http_response_code(400);
        exit("Invalid schedule ID.");
    }

    $conn->begin_transaction();

    try {

        $stmt = $conn->prepare(
            "SELECT s.doctor_id, s.day_of_week, s.start_time, s.end_time, d.full_name
             FROM doctor_schedules s
             INNER JOIN doctors d ON d.doctor_id = s.doctor_id
             WHERE s.schedule_id = ?
             FOR UPDATE"
        );
        $stmt->bind_param("i", $scheduleId);
        $stmt->execute();
        $s = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$s) {
            $conn->rollback();
            http_response_code(404);
            exit("Schedule not found.");
        }

        $stmt = $conn->prepare("DELETE FROM doctor_schedules WHERE schedule_id = ?");
        $stmt->bind_param("i", $scheduleId);

        if (!$stmt->execute()) {
            throw new Exception("Delete failed.");
        }

        $stmt->close();

        $dayNames = sched_day_names();

        log_audit(
            "SCHEDULE_DELETED",
            "doctor_schedule",
            $scheduleId,
            "Schedule deleted for " . $s['full_name'] . ": "
                . $dayNames[(int) $s['day_of_week']] . " "
                . substr($s['start_time'], 0, 5) . "-" . substr($s['end_time'], 0, 5)
        );

        $conn->commit();

    } catch (Throwable $e) {

        $conn->rollback();
        error_log("Schedule delete failed: " . $e->getMessage());
        sched_flash(
            'error',
            "This schedule could not be deleted because other records depend on it. Deactivate it instead."
        );
        header("Location: " . BASE_URL . "/modules/doctors/schedules/index.php");
        exit;
    }

    sched_flash('success', "Schedule deleted.");
    header(
        "Location: " . BASE_URL
        . "/modules/doctors/schedules/index.php?doctor_id=" . (int) $s['doctor_id']
    );
    exit;
}

// ---- GET: confirmation ----
$scheduleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$scheduleId || $scheduleId <= 0) {
    http_response_code(400);
    exit("Invalid schedule ID.");
}

$stmt = $conn->prepare(
    "SELECT s.schedule_id, s.doctor_id, s.day_of_week, s.start_time, s.end_time,
            d.full_name
     FROM doctor_schedules s
     INNER JOIN doctors d ON d.doctor_id = s.doctor_id
     WHERE s.schedule_id = ?
     LIMIT 1"
);
$stmt->bind_param("i", $scheduleId);
$stmt->execute();
$s = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$s) {
    http_response_code(404);
    exit("Schedule not found.");
}

$dayNames = sched_day_names();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Schedule | Clinic & Pharmacy</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Delete Schedule</h1>

        <p>
            Are you sure you want to permanently delete this schedule?
            Its breaks will be deleted too. This cannot be undone.
        </p>

        <p>
            <strong>Doctor:</strong> <?php echo e($s['full_name']); ?><br>
            <strong>Day:</strong> <?php echo e($dayNames[(int) $s['day_of_week']]); ?><br>
            <strong>Time:</strong>
            <?php echo e(sched_format_time($s['start_time'])); ?> -
            <?php echo e(sched_format_time($s['end_time'])); ?>
        </p>

        <p><small>To keep the record, use "Deactivate" instead.</small></p>

        <form method="POST"
              action="<?php echo BASE_URL; ?>/modules/doctors/schedules/delete.php">
            <input type="hidden" name="csrf_token"
                   value="<?php echo e(sched_csrf_token()); ?>">
            <input type="hidden" name="schedule_id"
                   value="<?php echo (int) $s['schedule_id']; ?>">
            <button type="submit">Yes, Delete Schedule</button>
            <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/index.php?doctor_id=<?php echo (int) $s['doctor_id']; ?>">
                Cancel
            </a>
        </form>

    </section>

</main>

</body>
</html>
