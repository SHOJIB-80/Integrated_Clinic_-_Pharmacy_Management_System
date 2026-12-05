
<?php

// Enable strict session mode
ini_set('session.use_strict_mode', '1');

// Accept session IDs only through cookies
ini_set('session.use_only_cookies', '1');

// Disable transparent session ID in URLs
ini_set('session.use_trans_sid', '0');

// Detect HTTPS connection
$isHttps = (
    isset($_SERVER['HTTPS']) &&
    $_SERVER['HTTPS'] !== 'off'
);

// Configure session cookies
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

?>
