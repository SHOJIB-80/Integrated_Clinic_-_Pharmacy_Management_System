<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/audit.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

// STEP 1: Authorization
require_role(['admin']);

// STEP 2 + 3: POST and CSRF
sched_require_post_csrf();

$scheduleId = filter_var($_POST['schedule_id'] ?? '', FILTER_VALIDATE_INT);

if (!$scheduleId || $scheduleId <= 0) {
    http_response_code(400);
    exit("Invalid schedule ID.");
}

// Find the owning doctor (needed to lock in a safe order)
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

// The doctor of a schedule cannot be changed here (prevents IDOR / mix-ups)
$_POST['doctor_id'] = (string) $doctorId;

// STEP 4: Validate input
$in = sched_read_schedule_input($_POST);

$old = [
    'day_of_week' => $in['day'],
    'start_time' => $in['start'] ?? '',
    'end_time' => $in['end'] ?? '',
    'daily_appointment_limit' => $in['limit'] ?? '',
    'is_active' => $in['is_active'],
    'breaks' => $in['breaks']
];

$backUrl = BASE_URL . "/modules/doctors/schedules/edit.php?id=" . $scheduleId;

if ($in['errors']) {
    sched_flash('error', $in['errors'], $old);
    header("Location: " . $backUrl);
    exit;
}

// STEP 5 + 6: Transaction
$conn->begin_transaction();

try {

    // Lock doctor, then schedule
    $stmt = $conn->prepare(
        "SELECT full_name, daily_appointment_limit
         FROM doctors WHERE doctor_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $doctorId);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT day_of_week, start_time, end_time, daily_appointment_limit, is_active
         FROM doctor_schedules WHERE schedule_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $scheduleId);
    $stmt->execute();
    $current = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$doctor || !$current) {
        throw new Exception("Schedule or doctor no longer exists.");
    }

    // Current breaks
    $stmt = $conn->prepare(
        "SELECT break_start, break_end
         FROM doctor_schedule_breaks
         WHERE schedule_id = ? ORDER BY break_start ASC"
    );
    $stmt->bind_param("i", $scheduleId);
    $stmt->execute();
    $currentBreaks = [];

    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
        $currentBreaks[] = [$b['break_start'], $b['break_end']];
    }

    $stmt->close();

    // Business rules
    $errors = [];

    if ($in['limit'] !== null &&
        $in['limit'] > (int) $doctor['daily_appointment_limit']) {
        $errors[] = "Session limit cannot exceed the doctor's daily appointment limit ("
            . (int) $doctor['daily_appointment_limit'] . ").";
    }

    if ($in['is_active'] === 1 &&
        sched_overlap_exists(
            $conn,
            $doctorId,
            $in['day'],
            $in['start'],
            $in['end'],
            $scheduleId
        )) {
        $errors[] = "This schedule overlaps another active schedule of the same doctor on the same day.";
    }

    if ($errors) {
        $conn->rollback();
        sched_flash('error', $errors, $old);
        header("Location: " . $backUrl);
        exit;
    }

    // Detect changes
    $changed = [];

    if ((int) $current['day_of_week'] !== $in['day']) {
        $changed[] = 'day';
    }
    if ($current['start_time'] !== $in['start']) {
        $changed[] = 'start time';
    }
    if ($current['end_time'] !== $in['end']) {
        $changed[] = 'end time';
    }
    if ((($current['daily_appointment_limit'] === null)
            ? null : (int) $current['daily_appointment_limit']) !== $in['limit']) {
        $changed[] = 'session limit';
    }
    if ((int) $current['is_active'] !== $in['is_active']) {
        $changed[] = 'status';
    }
    if ($currentBreaks !== $in['breaks']) {
        $changed[] = 'breaks';
    }

    if (!$changed) {
        $conn->rollback();
        sched_flash('info', "No changes were made.");
        header(
            "Location: " . BASE_URL
            . "/modules/doctors/schedules/index.php?doctor_id=" . $doctorId
        );
        exit;
    }

    $stmt = $conn->prepare(
        "UPDATE doctor_schedules
         SET day_of_week = ?, start_time = ?, end_time = ?,
             daily_appointment_limit = ?, is_active = ?
         WHERE schedule_id = ?"
    );

    if (!$stmt) {
        throw new Exception("Schedule update preparation failed.");
    }

    $stmt->bind_param(
        "issiii",
        $in['day'],
        $in['start'],
        $in['end'],
        $in['limit'],
        $in['is_active'],
        $scheduleId
    );

    if (!$stmt->execute()) {
        throw new Exception("Schedule update failed.");
    }

    $stmt->close();

    // Replace breaks only when they changed
    if (in_array('breaks', $changed, true)) {

        $stmt = $conn->prepare(
            "DELETE FROM doctor_schedule_breaks WHERE schedule_id = ?"
        );
        $stmt->bind_param("i", $scheduleId);

        if (!$stmt->execute()) {
            throw new Exception("Unable to replace breaks.");
        }

        $stmt->close();

        sched_insert_breaks($conn, $scheduleId, $in['breaks']);
    }

    // STEP 7: Audit
    log_audit(
        "SCHEDULE_UPDATED",
        "doctor_schedule",
        $scheduleId,
        "Schedule updated for " . $doctor['full_name']
            . ". Changed: " . implode(", ", $changed)
    );

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Schedule update failed: " . $e->getMessage());

    sched_flash('error', ["Unable to update the schedule. Please try again."], $old);
    header("Location: " . $backUrl);
    exit;
}

sched_flash('success', "Schedule updated successfully.");

header(
    "Location: " . BASE_URL
    . "/modules/doctors/schedules/index.php?doctor_id=" . $doctorId
);
exit;
