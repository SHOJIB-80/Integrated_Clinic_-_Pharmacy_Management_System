
<?php

require_once __DIR__ . "/../../includes/session.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../includes/audit.php";

// STEP 1: Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("405 Method Not Allowed");
}

// STEP 2: Verify CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['logout_csrf'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid CSRF token.");
}

// STEP 3: Record logout activity
if (isset($_SESSION['user_id'])) {

    $userId = (int) $_SESSION['user_id'];
    $username = $_SESSION['username'] ?? 'Unknown';

    $auditSuccess = log_audit(
        'LOGOUT',
        'authentication',
        $userId,
        'User ' . $username . ' logged out successfully.'
    );

    if (!$auditSuccess) {
        error_log("Logout audit logging failed for user ID: " . $userId);
    }
}

// STEP 4: Clear session data
$_SESSION = [];

// STEP 5: Delete session cookie
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// STEP 6: Destroy session
session_destroy();

// STEP 7: Redirect to login page
header("Location: " . BASE_URL . "/modules/auth/login.php");
exit;

?>
