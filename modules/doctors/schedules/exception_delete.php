<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../includes/audit.php";
require_once __DIR__ . "/../../../includes/schedule_helpers.php";

require_role(['admin']);
sched_require_post_csrf();

$kind = $_POST['kind'] ?? '';
$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

if (!in_array($kind, ['exception', 'limit'], true) || !$id || $id <= 0) {
    http_response_code(400);
    exit("Invalid request.");
}

$conn->begin_transaction();

try {

    if ($kind === 'exception') {

        $stmt = $conn->prepare(
            "SELECT e.doctor_id, e.exception_type, e.start_date, e.end_date, d.full_name
             FROM doctor_schedule_exceptions e
             INNER JOIN doctors d ON d.doctor_id = e.doctor_id
             WHERE e.exception_id = ? FOR UPDATE"
        );
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $conn->rollback();
            http_response_code(404);
            exit("Record not found.");
        }

        $stmt = $conn->prepare(
            "DELETE FROM doctor_schedule_exceptions WHERE exception_id = ?"
        );
        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            throw new Exception("Delete failed.");
        }

        $stmt->close();

        log_audit(
            $row['exception_type'] === 'leave' ? "LEAVE_DELETED" : "SPECIAL_HOURS_DELETED",
            "doctor_schedule_exception",
            $id,
            ucfirst(str_replace('_', ' ', $row['exception_type'])) . " deleted for "
                . $row['full_name'] . ": " . $row['start_date']
                . ($row['end_date'] !== $row['start_date'] ? " to " . $row['end_date'] : "")
        );

    } else {

        $stmt = $conn->prepare(
            "SELECT l.doctor_id, l.limit_date, d.full_name
             FROM doctor_daily_limits l
             INNER JOIN doctors d ON d.doctor_id = l.doctor_id
             WHERE l.limit_id = ? FOR UPDATE"
        );
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $conn->rollback();
            http_response_code(404);
            exit("Record not found.");
        }

        $stmt = $conn->prepare("DELETE FROM doctor_daily_limits WHERE limit_id = ?");
        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            throw new Exception("Delete failed.");
        }

        $stmt->close();

        log_audit(
            "DAILY_LIMIT_DELETED",
            "doctor_daily_limit",
            $id,
            "Date limit deleted for " . $row['full_name'] . " on " . $row['limit_date']
        );
    }

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Schedule exception delete failed: " . $e->getMessage());
    sched_flash('error', "Unable to delete. Please try again.");
    header("Location: " . BASE_URL . "/modules/doctors/schedules/exceptions.php");
    exit;
}

sched_flash('success', "Deleted.");
header(
    "Location: " . BASE_URL
    . "/modules/doctors/schedules/exceptions.php?doctor_id=" . (int) $row['doctor_id']
);
exit;
