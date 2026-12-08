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

// STEP 4: Validate input
$in = sched_read_schedule_input($_POST);

$old = [
    'doctor_id' => $in['doctor_id'],
    'day_of_week' => $in['day'],
    'start_time' => $in['start'] ?? '',
    'end_time' => $in['end'] ?? '',
    'daily_appointment_limit' => $in['limit'] ?? '',
    'is_active' => $in['is_active'],
    'breaks' => $in['breaks']
];

$backUrl = BASE_URL . "/modules/doctors/schedules/create.php?doctor_id=" . $in['doctor_id'];

if ($in['errors']) {
    sched_flash('error', $in['errors'], $old);
    header("Location: " . $backUrl);
    exit;
}

// STEP 5 + 6: Prepared statements inside a transaction
$conn->begin_transaction();

try {

    // Lock the doctor row: serialises concurrent schedule changes
    $stmt = $conn->prepare(
        "SELECT doctor_id, full_name, daily_appointment_limit
         FROM doctors
         WHERE doctor_id = ?
         FOR UPDATE"
    );

    if (!$stmt) {
        throw new Exception("Unable to verify doctor.");
    }

    $stmt->bind_param("i", $in['doctor_id']);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $errors = [];

    if (!$doctor) {
        $errors[] = "The selected doctor does not exist.";
    } else {

        if ($in['limit'] !== null &&
            $in['limit'] > (int) $doctor['daily_appointment_limit']) {
            $errors[] = "Session limit cannot exceed the doctor's daily appointment limit ("
                . (int) $doctor['daily_appointment_limit'] . ").";
        }

        if ($in['is_active'] === 1 &&
            sched_overlap_exists(
                $conn,
                $in['doctor_id'],
                $in['day'],
                $in['start'],
                $in['end']
            )) {
            $errors[] = "This schedule overlaps an existing active schedule of the same doctor on the same day.";
        }
    }

    if ($errors) {
        $conn->rollback();
        sched_flash('error', $errors, $old);
        header("Location: " . $backUrl);
        exit;
    }

    $createdBy = (int) $_SESSION['user_id'];

    $stmt = $conn->prepare(
        "INSERT INTO doctor_schedules
            (doctor_id, day_of_week, start_time, end_time,
             daily_appointment_limit, is_active, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        throw new Exception("Schedule insert preparation failed.");
    }

    $stmt->bind_param(
        "iissiii",
        $in['doctor_id'],
        $in['day'],
        $in['start'],
        $in['end'],
        $in['limit'],
        $in['is_active'],
        $createdBy
    );

    if (!$stmt->execute()) {
        throw new Exception("Schedule insert failed.");
    }

    $scheduleId = (int) $conn->insert_id;
    $stmt->close();

    sched_insert_breaks($conn, $scheduleId, $in['breaks']);

    // STEP 7: Audit
    $dayNames = sched_day_names();

    log_audit(
        "SCHEDULE_CREATED",
        "doctor_schedule",
        $scheduleId,
        "Schedule created for " . $doctor['full_name'] . ": "
            . $dayNames[$in['day']] . " "
            . substr($in['start'], 0, 5) . "-" . substr($in['end'], 0, 5)
            . ", breaks: " . count($in['breaks'])
            . ", " . ($in['is_active'] ? "active" : "inactive")
    );

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Schedule creation failed: " . $e->getMessage());

    sched_flash('error', ["Unable to save the schedule. Please try again."], $old);
    header("Location: " . $backUrl);
    exit;
}

sched_flash('success', "Schedule created successfully.");

header(
    "Location: " . BASE_URL
    . "/modules/doctors/schedules/index.php?doctor_id=" . $in['doctor_id']
);
exit;
