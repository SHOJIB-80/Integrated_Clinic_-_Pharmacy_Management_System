<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/audit.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin']);
sched_require_post_csrf();

$scheduleId = filter_var($_POST['schedule_id'] ?? '', FILTER_VALIDATE_INT);

if (!$scheduleId || $scheduleId <= 0) {
    http_response_code(400);
    exit("Invalid schedule ID.");
}

$stmt = $conn->prepare(
    "SELECT doctor_id FROM doctor_schedules WHERE schedule_id = ? LIMIT 1"
);
$stmt->bind_param("i", $scheduleId);
$stmt->execute();
$found = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$found) {
    http_response_code(404);
    exit("Schedule not found.");
}

$doctorId = (int) $found['doctor_id'];
$back = BASE_URL . "/modules/doctors/schedules/index.php?doctor_id=" . $doctorId;

$conn->begin_transaction();

try {

    $stmt = $conn->prepare(
        "SELECT doctor_id FROM doctors WHERE doctor_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $doctorId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT day_of_week, start_time, end_time, is_active
         FROM doctor_schedules WHERE schedule_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $scheduleId);
    $stmt->execute();
    $s = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$s) {
        throw new Exception("Schedule no longer exists.");
    }

    $newStatus = ((int) $s['is_active'] === 1) ? 0 : 1;

    // Re-activating must not create an overlap
    if ($newStatus === 1 &&
        sched_overlap_exists(
            $conn,
            $doctorId,
            (int) $s['day_of_week'],
            $s['start_time'],
            $s['end_time'],
            $scheduleId
        )) {
        $conn->rollback();
        sched_flash('error', "Cannot activate: it overlaps another active schedule of this doctor on the same day.");
        header("Location: " . $back);
        exit;
    }

    $stmt = $conn->prepare(
        "UPDATE doctor_schedules SET is_active = ? WHERE schedule_id = ?"
    );
    $stmt->bind_param("ii", $newStatus, $scheduleId);

    if (!$stmt->execute()) {
        throw new Exception("Status update failed.");
    }

    $stmt->close();

    log_audit(
        $newStatus ? "SCHEDULE_ACTIVATED" : "SCHEDULE_DEACTIVATED",
        "doctor_schedule",
        $scheduleId,
        "Schedule #" . $scheduleId . ($newStatus ? " activated" : " deactivated")
    );

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Schedule status change failed: " . $e->getMessage());
    sched_flash('error', "Unable to change the schedule status.");
    header("Location: " . $back);
    exit;
}

sched_flash('success', $newStatus ? "Schedule activated." : "Schedule deactivated.");
header("Location: " . $back);
exit;
