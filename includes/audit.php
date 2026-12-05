
<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/../config/database.php";

/**
 * Record an activity in the audit_logs table.
 *
 * @param string      $action
 * @param string|null $entityType
 * @param int|null    $entityId
 * @param string|null $description
 *
 * @return bool
 */
function log_audit(
    string $action,
    ?string $entityType = null,
    ?int $entityId = null,
    ?string $description = null
): bool {

    global $conn;

    // Get currently logged-in user ID
    $userId = $_SESSION['user_id'] ?? null;

    // Get request IP address
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    // Prepare SQL statement
    $stmt = $conn->prepare(
        "INSERT INTO audit_logs
            (user_id, action, entity_type, entity_id, description, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        error_log("Audit log preparation failed: " . $conn->error);
        return false;
    }

    // Bind parameters
    $stmt->bind_param(
        "ississ",
        $userId,
        $action,
        $entityType,
        $entityId,
        $description,
        $ipAddress
    );

    // Execute query
    $success = $stmt->execute();

    if (!$success) {
        error_log("Audit log insertion failed: " . $stmt->error);
    }

    $stmt->close();

    return $success;
}

?>
