
<?php

require_once __DIR__ . "/../../includes/session.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/audit.php";

// STEP 1: POST request check
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 2: CSRF verification
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['login_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    $_SESSION['login_error'] = "Invalid login request. Please try again.";
    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// STEP 3: Get login information
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (
    $username === '' ||
    $password === '' ||
    strlen($username) > 50 ||
    strlen($ipAddress) > 45
) {
    $_SESSION['login_error'] = "Invalid username or password.";
    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// STEP 4: Check rate limit
$checkStmt = $conn->prepare(
    "SELECT
        failed_attempts,
        (locked_until IS NOT NULL AND locked_until > UTC_TIMESTAMP())
            AS is_locked
     FROM login_attempts
     WHERE username = ? AND ip_address = ?
     LIMIT 1"
);

if (!$checkStmt) {
    http_response_code(500);
    exit("Login service temporarily unavailable.");
}

$checkStmt->bind_param("ss", $username, $ipAddress);
$checkStmt->execute();

$attemptResult = $checkStmt->get_result();
$attemptData = $attemptResult->fetch_assoc();

$checkStmt->close();

// STEP 5: Block locked users
if ($attemptData && (int)$attemptData['is_locked'] === 1) {

    log_audit(
        'LOGIN_BLOCKED',
        'authentication',
        null,
        'Login blocked by rate limiting for username: ' . $username
    );

    $_SESSION['login_error'] =
        "Too many failed login attempts. Please try again after 15 minutes.";

    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// STEP 6: Find user
$userStmt = $conn->prepare(
    "SELECT
        user_id,
        username,
        password_hash,
        role,
        status
     FROM users
     WHERE username = ?
     LIMIT 1"
);

if (!$userStmt) {
    http_response_code(500);
    exit("Login service temporarily unavailable.");
}

$userStmt->bind_param("s", $username);
$userStmt->execute();

$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();

$userStmt->close();

// STEP 7: Verify password and status
$loginSuccessful = (
    $user &&
    $user['status'] === 'active' &&
    password_verify($password, $user['password_hash'])
);

// STEP 8: Failed login
if (!$loginSuccessful) {

    // Update failed login attempts
    $insertStmt = $conn->prepare(
        "INSERT INTO login_attempts
            (username, ip_address, failed_attempts,
             window_started_at, locked_until)
         VALUES
            (?, ?, 1, UTC_TIMESTAMP(), NULL)
         ON DUPLICATE KEY UPDATE
            locked_until = IF(
                IF(
                    window_started_at < DATE_SUB(
                        UTC_TIMESTAMP(), INTERVAL 15 MINUTE
                    ),
                    1,
                    failed_attempts + 1
                ) >= 5,
                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                NULL
            ),
            failed_attempts = IF(
                window_started_at < DATE_SUB(
                    UTC_TIMESTAMP(), INTERVAL 15 MINUTE
                ),
                1,
                failed_attempts + 1
            ),
            window_started_at = IF(
                window_started_at < DATE_SUB(
                    UTC_TIMESTAMP(), INTERVAL 15 MINUTE
                ),
                UTC_TIMESTAMP(),
                window_started_at
            )"
    );

    if (!$insertStmt) {
        http_response_code(500);
        exit("Login service temporarily unavailable.");
    }

    $insertStmt->bind_param("ss", $username, $ipAddress);

    if (!$insertStmt->execute()) {
        $insertStmt->close();
        http_response_code(500);
        exit("Login service temporarily unavailable.");
    }

    $insertStmt->close();

    // Record failed login in audit log
    $failedDescription =
        'Failed login attempt for username: ' . $username;

    log_audit(
        'LOGIN_FAILED',
        'authentication',
        $user ? (int)$user['user_id'] : null,
        $failedDescription
    );

    // Check whether account is now locked
    $statusStmt = $conn->prepare(
        "SELECT locked_until > UTC_TIMESTAMP() AS is_locked
         FROM login_attempts
         WHERE username = ? AND ip_address = ?
         LIMIT 1"
    );

    if (!$statusStmt) {
        http_response_code(500);
        exit("Login service temporarily unavailable.");
    }

    $statusStmt->bind_param("ss", $username, $ipAddress);
    $statusStmt->execute();

    $statusResult = $statusStmt->get_result();
    $statusData = $statusResult->fetch_assoc();

    $statusStmt->close();

    if ($statusData && (int)$statusData['is_locked'] === 1) {
        $_SESSION['login_error'] =
            "Too many failed login attempts. Please try again after 15 minutes.";
    } else {
        $_SESSION['login_error'] =
            "Invalid username or password, or account inactive.";
    }

    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// STEP 9: Clear failed attempts after successful login
$deleteStmt = $conn->prepare(
    "DELETE FROM login_attempts
     WHERE username = ? AND ip_address = ?"
);

if (!$deleteStmt) {
    http_response_code(500);
    exit("Login service temporarily unavailable.");
}

$deleteStmt->bind_param("ss", $username, $ipAddress);

if (!$deleteStmt->execute()) {
    http_response_code(500);
    exit("Could not clear login attempts.");
}

$deleteStmt->close();

// STEP 10: Regenerate session ID
session_regenerate_id(true);

// STEP 11: Store session information
$_SESSION['user_id'] = $user['user_id'];
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

// STEP 12: Update last login time
$updateStmt = $conn->prepare(
    "UPDATE users
     SET last_login_at = CURRENT_TIMESTAMP
     WHERE user_id = ?"
);

if ($updateStmt) {
    $updateStmt->bind_param("i", $user['user_id']);
    $updateStmt->execute();
    $updateStmt->close();
}

// STEP 13: Record successful login
log_audit(
    'LOGIN_SUCCESS',
    'authentication',
    (int)$user['user_id'],
    'Successful login by ' . $user['username'] .
    ' with role ' . $user['role'] . '.'
);

// STEP 14: Redirect to homepage
header("Location: " . BASE_URL . "/index.php");
exit;

?>
