
<?php

require_once "../../../includes/auth_check.php";
require_once "../../../config/database.php";
require_once "../../../config/app.php";
require_once "../../../includes/audit.php";

// STEP 1: Only Admin can create staff accounts
require_role(['admin']);

// STEP 2: Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 3: Verify CSRF token
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['staff_csrf']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['staff_csrf'], $token)
) {
    http_response_code(403);
    exit("Invalid request. Please go back and try again.");
}

unset($_SESSION['staff_csrf']);

// STEP 4: Get form data
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$role = $_POST['role'] ?? '';

// STEP 5: Validate username
if (
    !is_string($username) ||
    strlen($username) < 3 ||
    strlen($username) > 50 ||
    !preg_match('/^[a-zA-Z0-9_]+$/', $username)
) {
    exit("Username must be 3-50 characters and contain only letters, numbers, and underscores.");
}

// STEP 6: Validate email
if (
    !is_string($email) ||
    strlen($email) > 100 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    exit("Invalid email address.");
}

// STEP 7: Validate password
if (
    !is_string($password) ||
    strlen($password) < 8 ||
    strlen($password) > 72
) {
    exit("Password must contain 8-72 bytes.");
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

// STEP 9: Check duplicate username or email
$check = $conn->prepare(
    "SELECT user_id
     FROM users
     WHERE username = ? OR email = ?
     LIMIT 1"
);

if (!$check) {
    http_response_code(500);
    exit("Database operation failed.");
}

$check->bind_param("ss", $username, $email);
$check->execute();

$existingUser = $check->get_result()->fetch_assoc();
$check->close();

if ($existingUser) {
    exit("Username or email already exists.");
}

// STEP 10: Hash password
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

if ($passwordHash === false) {
    http_response_code(500);
    exit("Password processing failed.");
}

// STEP 11: Get Admin ID
$createdBy = $_SESSION['user_id'];

// STEP 12: Start database transaction
$conn->begin_transaction();

try {

    // Insert staff account
    $stmt = $conn->prepare(
        "INSERT INTO users
            (username, email, password_hash, role, status, created_by)
         VALUES (?, ?, ?, ?, 'active', ?)"
    );

    if (!$stmt) {
        throw new Exception("Staff insertion preparation failed.");
    }

    $stmt->bind_param(
        "ssssi",
        $username,
        $email,
        $passwordHash,
        $role,
        $createdBy
    );

    if (!$stmt->execute()) {
        throw new Exception("Staff insertion failed.");
    }

    $newStaffId = $conn->insert_id;
    $stmt->close();

    // Create audit log
    $auditSuccess = log_audit(
        'STAFF_CREATED',
        'user',
        $newStaffId,
        'Created a new ' . $role . ' account.'
    );

    if (!$auditSuccess) {
        throw new Exception("Audit logging failed.");
    }

    // Commit both operations
    $conn->commit();

    $conn->close();

    header(
        "Location: " . BASE_URL .
        "/modules/admin/staff/index.php"
    );

    exit;

} catch (Throwable $e) {

    $conn->rollback();
    error_log("Staff creation error: " . $e->getMessage());

    $conn->close();

    http_response_code(500);
    exit("Staff account creation failed. Please try again.");
}

?>
