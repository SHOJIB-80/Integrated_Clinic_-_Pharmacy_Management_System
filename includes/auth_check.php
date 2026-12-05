
<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/../config/app.php";
require_once __DIR__ . "/../config/database.php";

// Step 1: Check whether user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// Step 2: Verify current account status from database
$userId = $_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT user_id, username, role, status
     FROM users
     WHERE user_id = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit("Authentication verification failed.");
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

// Step 3: Block deleted or inactive accounts
if (!$user || $user['status'] !== 'active') {

    // Clear session data
    $_SESSION = [];

    // Delete session cookie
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

    // Destroy session
    session_destroy();

    header("Location: " . BASE_URL . "/modules/auth/login.php");
    exit;
}

// Step 4: Refresh current user information
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

// Step 5: Role-based access control
function require_role(array $allowedRoles): void {

    $userRole = $_SESSION['role'] ?? '';

    if (!in_array($userRole, $allowedRoles, true)) {

        http_response_code(403);

        exit(
            "403 Forbidden: You do not have permission to access this page."
        );
    }
}

?>
