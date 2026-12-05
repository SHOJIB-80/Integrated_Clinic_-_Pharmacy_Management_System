
<?php

require_once "../../../includes/auth_check.php";
require_once "../../../config/database.php";
require_once "../../../config/app.php";
require_once "../../../includes/audit.php";

// STEP 1: Admin only
require_role(['admin']);

// STEP 2: POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 3: CSRF verification
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['status_csrf']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['status_csrf'], $token)
) {
    http_response_code(403);
    exit("Invalid request. Please try again.");
}

unset($_SESSION['status_csrf']);

// STEP 4: Validate staff ID
$staffId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

if (!$staffId || $staffId <= 0) {
    exit("Invalid staff ID.");
}

// STEP 5: Start transaction
$conn->begin_transaction();

try {

    // Retrieve target account and lock row
    $stmt = $conn->prepare(
        "SELECT user_id, username, role, status
         FROM users
         WHERE user_id = ?
         FOR UPDATE"
    );

    if (!$stmt) {
        throw new Exception("Account lookup preparation failed.");
    }

    $stmt->bind_param("i", $staffId);
    $stmt->execute();

    $staff = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$staff) {
        throw new Exception("Staff account not found.");
    }

    // Protect Admin accounts
    if ($staff['role'] === 'admin') {
        throw new Exception("Admin account status cannot be changed here.");
    }

    // Determine new status
    $oldStatus = $staff['status'];

    $newStatus = ($oldStatus === 'active')
        ? 'inactive'
        : 'active';

    // Update account status
    $update = $conn->prepare(
        "UPDATE users
         SET status = ?
         WHERE user_id = ?"
    );

    if (!$update) {
        throw new Exception("Status update preparation failed.");
    }

    $update->bind_param("si", $newStatus, $staffId);

    if (!$update->execute()) {
        throw new Exception("Failed to update staff status.");
    }

    $update->close();

    // Determine audit action
    $auditAction = ($newStatus === 'active')
        ? 'STAFF_ACTIVATED'
        : 'STAFF_DEACTIVATED';

    // Create audit log
    $description = sprintf(
        'Staff account %s was changed from %s to %s.',
        $staff['username'],
        $oldStatus,
        $newStatus
    );

    $auditSuccess = log_audit(
        $auditAction,
        'user',
        $staffId,
        $description
    );

    if (!$auditSuccess) {
        throw new Exception("Audit logging failed.");
    }

    // Commit transaction
    $conn->commit();
    $conn->close();

    // Return to Staff Management
    header(
        "Location: " . BASE_URL .
        "/modules/admin/staff/index.php"
    );

    exit;

} catch (Throwable $e) {

    $conn->rollback();

    error_log("Staff status update error: " . $e->getMessage());

    $conn->close();

    http_response_code(500);
    exit("Staff status update failed. Please try again.");
}

?>
