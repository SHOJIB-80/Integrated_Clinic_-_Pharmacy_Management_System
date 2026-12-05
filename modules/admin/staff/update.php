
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
    empty($_SESSION['edit_staff_csrf']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['edit_staff_csrf'], $token)
) {
    http_response_code(403);
    exit("Invalid request. Please go back and try again.");
}

unset($_SESSION['edit_staff_csrf']);

// STEP 4: Get submitted data
$staffId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$role = $_POST['role'] ?? '';

// STEP 5: Validate staff ID
if (!$staffId || $staffId <= 0) {
    exit("Invalid staff ID.");
}

// STEP 6: Validate username
if (
    !is_string($username) ||
    strlen($username) < 3 ||
    strlen($username) > 50 ||
    !preg_match('/^[a-zA-Z0-9_]+$/', $username)
) {
    exit("Invalid username.");
}

// STEP 7: Validate email
if (
    !is_string($email) ||
    strlen($email) > 100 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    exit("Invalid email address.");
}

// STEP 8: Validate role
$allowedRoles = [
    'receptionist',
    'doctor',
    'pharmacist'
];

if (
    !is_string($role) ||
    !in_array($role, $allowedRoles, true)
) {
    exit("Invalid staff role.");
}

// STEP 9: Start transaction
$conn->begin_transaction();

try {

    // Get current staff information and lock the row
    $check = $conn->prepare(
        "SELECT user_id, username, email, role
         FROM users
         WHERE user_id = ?
         FOR UPDATE"
    );

    if (!$check) {
        throw new Exception("Staff lookup preparation failed.");
    }

    $check->bind_param("i", $staffId);
    $check->execute();

    $existingStaff = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$existingStaff) {
        throw new Exception("Staff account not found.");
    }

    // Prevent editing Admin accounts
    if ($existingStaff['role'] === 'admin') {
        throw new Exception("Admin accounts cannot be edited here.");
    }

    // Check duplicate username/email
    $duplicate = $conn->prepare(
        "SELECT user_id
         FROM users
         WHERE (username = ? OR email = ?)
         AND user_id != ?
         LIMIT 1"
    );

    if (!$duplicate) {
        throw new Exception("Duplicate check preparation failed.");
    }

    $duplicate->bind_param("ssi", $username, $email, $staffId);
    $duplicate->execute();

    $duplicateUser = $duplicate->get_result()->fetch_assoc();
    $duplicate->close();

    if ($duplicateUser) {
        throw new Exception("Username or email already belongs to another account.");
    }

    // Update staff information
    $stmt = $conn->prepare(
        "UPDATE users
         SET username = ?, email = ?, role = ?
         WHERE user_id = ?"
    );

    if (!$stmt) {
        throw new Exception("Update preparation failed.");
    }

    $stmt->bind_param(
        "sssi",
        $username,
        $email,
        $role,
        $staffId
    );

    if (!$stmt->execute()) {
        throw new Exception("Staff update failed.");
    }

    $stmt->close();

    // Record audit log
    $description = sprintf(
        'Updated staff account. Previous username: %s, new username: %s. Previous role: %s, new role: %s.',
        $existingStaff['username'],
        $username,
        $existingStaff['role'],
        $role
    );

    $auditSuccess = log_audit(
        'STAFF_UPDATED',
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

    header(
        "Location: " . BASE_URL .
        "/modules/admin/staff/index.php"
    );

    exit;

} catch (Throwable $e) {

    $conn->rollback();

    error_log("Staff update error: " . $e->getMessage());

    $conn->close();

    http_response_code(500);
    exit("Staff update failed. Please try again.");
}

?>
