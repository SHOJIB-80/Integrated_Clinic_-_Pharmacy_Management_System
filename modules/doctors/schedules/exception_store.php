<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/audit.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

// STEP 1-3: role, POST, CSRF
require_role(['admin']);
sched_require_post_csrf();

$kind = $_POST['kind'] ?? '';

if (!in_array($kind, ['leave', 'special_hours', 'daily_limit'], true)) {
    http_response_code(400);
    exit("Invalid request.");
}

$doctorId = filter_var($_POST['doctor_id'] ?? '', FILTER_VALIDATE_INT);

if (!$doctorId || $doctorId <= 0) {
    http_response_code(400);
    exit("Invalid doctor.");
}

$back = BASE_URL . "/modules/doctors/schedules/exceptions.php?doctor_id=" . $doctorId;
$today = date('Y-m-d');
$errors = [];

// STEP 4: validation
$startDate = sched_parse_date($_POST['start_date'] ?? '');
$endDate = $startDate;
$startTime = null;
$endTime = null;
$maxAppointments = null;
$reason = trim((string) ($_POST['reason'] ?? ''));

$old = [
    'start_date' => (string) ($_POST['start_date'] ?? ''),
    'end_date' => (string) ($_POST['end_date'] ?? ''),
    'start_time' => (string) ($_POST['start_time'] ?? ''),
    'end_time' => (string) ($_POST['end_time'] ?? ''),
    'max_appointments' => (string) ($_POST['max_appointments'] ?? ''),
    'reason' => $reason
];

if ($startDate === null) {
    $errors[] = "Please enter a valid date.";
} elseif ($startDate < $today) {
    $errors[] = "The date cannot be in the past.";
}

if (mb_strlen($reason) > 255) {
    $errors[] = "Reason cannot exceed 255 characters.";
}

if ($reason === '') {
    $reason = null;
}

if ($kind === 'leave') {

    $endDate = sched_parse_date($_POST['end_date'] ?? '');

    if ($endDate === null) {
        $errors[] = "Please enter a valid end date.";
    } elseif ($startDate !== null && $endDate < $startDate) {
        $errors[] = "Leave end date cannot be before the start date.";
    }
}

if ($kind === 'special_hours') {

    $startTime = sched_parse_time($_POST['start_time'] ?? '');
    $endTime = sched_parse_time($_POST['end_time'] ?? '');

    if ($startTime === null || $endTime === null) {
        $errors[] = "Please enter valid start and end times.";
    } elseif ($endTime <= $startTime) {
        $errors[] = "End time must be later than start time.";
    }
}

if ($kind === 'daily_limit') {

    $maxAppointments = filter_var($_POST['max_appointments'] ?? '', FILTER_VALIDATE_INT);

    if ($maxAppointments === false || $maxAppointments < 1 || $maxAppointments > 1000) {
        $errors[] = "Appointment limit must be a whole number between 1 and 1000.";
        $maxAppointments = null;
    }
}

if ($errors) {
    sched_flash('error', $errors, $old);
    header("Location: " . $back);
    exit;
}

// STEP 5 + 6: transaction
$conn->begin_transaction();

try {

    $stmt = $conn->prepare(
        "SELECT full_name, daily_appointment_limit
         FROM doctors WHERE doctor_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $doctorId);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$doctor) {
        $errors[] = "The selected doctor does not exist.";
    }

    if (!$errors && $kind === 'leave') {

        // Overlapping leave?
        $stmt = $conn->prepare(
            "SELECT exception_id FROM doctor_schedule_exceptions
             WHERE doctor_id = ? AND exception_type = 'leave'
               AND start_date <= ? AND end_date >= ? LIMIT 1"
        );
        $stmt->bind_param("iss", $doctorId, $endDate, $startDate);
        $stmt->execute();
        $clash = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($clash) {
            $errors[] = "This leave overlaps an existing leave of the same doctor.";
        }

        // Special hours inside the leave range?
        $stmt = $conn->prepare(
            "SELECT exception_id FROM doctor_schedule_exceptions
             WHERE doctor_id = ? AND exception_type = 'special_hours'
               AND start_date BETWEEN ? AND ? LIMIT 1"
        );
        $stmt->bind_param("iss", $doctorId, $startDate, $endDate);
        $stmt->execute();
        $clash = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($clash) {
            $errors[] = "Special hours already exist inside this leave period. Delete them first.";
        }
    }

    if (!$errors && $kind === 'special_hours') {

        $stmt = $conn->prepare(
            "SELECT exception_type FROM doctor_schedule_exceptions
             WHERE doctor_id = ? AND start_date <= ? AND end_date >= ?"
        );
        $stmt->bind_param("iss", $doctorId, $startDate, $startDate);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($existing as $ex) {
            if ($ex['exception_type'] === 'leave') {
                $errors[] = "The doctor is on leave on this date.";
                break;
            }
            if ($ex['exception_type'] === 'special_hours') {
                $errors[] = "Special hours already exist for this date. Delete them first.";
                break;
            }
        }
    }

    if (!$errors && $kind === 'daily_limit') {

        if ($maxAppointments > (int) $doctor['daily_appointment_limit']) {
            $errors[] = "Limit cannot exceed the doctor's daily appointment limit ("
                . (int) $doctor['daily_appointment_limit'] . ").";
        }

        $stmt = $conn->prepare(
            "SELECT limit_id FROM doctor_daily_limits
             WHERE doctor_id = ? AND limit_date = ? LIMIT 1"
        );
        $stmt->bind_param("is", $doctorId, $startDate);
        $stmt->execute();
        $clash = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($clash) {
            $errors[] = "A limit already exists for this date. Delete it first.";
        }
    }

    if ($errors) {
        $conn->rollback();
        sched_flash('error', $errors, $old);
        header("Location: " . $back);
        exit;
    }

    $createdBy = (int) $_SESSION['user_id'];

    if ($kind === 'daily_limit') {

        $stmt = $conn->prepare(
            "INSERT INTO doctor_daily_limits
                (doctor_id, limit_date, max_appointments, created_by)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param("isii", $doctorId, $startDate, $maxAppointments, $createdBy);

        if (!$stmt->execute()) {
            throw new Exception("Daily limit insert failed.");
        }

        $newId = (int) $conn->insert_id;
        $stmt->close();

        log_audit(
            "DAILY_LIMIT_SET",
            "doctor_daily_limit",
            $newId,
            "Date limit for " . $doctor['full_name'] . " on " . $startDate
                . ": " . $maxAppointments . " appointments"
        );

        $successMessage = "Date limit saved.";

    } else {

        $stmt = $conn->prepare(
            "INSERT INTO doctor_schedule_exceptions
                (doctor_id, exception_type, start_date, end_date,
                 start_time, end_time, reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "issssssi",
            $doctorId,
            $kind,
            $startDate,
            $endDate,
            $startTime,
            $endTime,
            $reason,
            $createdBy
        );

        if (!$stmt->execute()) {
            throw new Exception("Exception insert failed.");
        }

        $newId = (int) $conn->insert_id;
        $stmt->close();

        if ($kind === 'leave') {
            log_audit(
                "LEAVE_CREATED",
                "doctor_schedule_exception",
                $newId,
                "Leave for " . $doctor['full_name'] . ": " . $startDate . " to " . $endDate
            );
            $successMessage = "Leave added.";
        } else {
            log_audit(
                "SPECIAL_HOURS_CREATED",
                "doctor_schedule_exception",
                $newId,
                "Special hours for " . $doctor['full_name'] . " on " . $startDate . ": "
                    . substr($startTime, 0, 5) . "-" . substr($endTime, 0, 5)
            );
            $successMessage = "Special hours added.";
        }
    }

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Schedule exception save failed: " . $e->getMessage());
    sched_flash('error', ["Unable to save. Please try again."], $old);
    header("Location: " . $back);
    exit;
}

sched_flash('success', $successMessage);
header("Location: " . $back);
exit;
