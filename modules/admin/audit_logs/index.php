
<?php

require_once __DIR__ . "/../../../includes/auth_check.php";
require_once __DIR__ . "/../../../config/app.php";
require_once __DIR__ . "/../../../config/database.php";

require_role(['admin']);

// STEP 1: Available action filters
$allowedActions = [
    'LOGIN_SUCCESS',
    'LOGIN_FAILED',
    'LOGIN_BLOCKED',
    'LOGOUT',
    'STAFF_CREATED',
    'STAFF_UPDATED',
    'STAFF_ACTIVATED',
    'STAFF_DEACTIVATED',
    'PATIENT_REGISTERED',
    'PATIENT_UPDATED',
    'DOCTOR_CREATED',
    'DOCTOR_UPDATED',
    'SCHEDULE_CREATED',
    'SCHEDULE_UPDATED',
    'SCHEDULE_ACTIVATED',
    'SCHEDULE_DEACTIVATED',
    'SCHEDULE_DELETED',
    'LEAVE_CREATED',
    'LEAVE_DELETED',
    'SPECIAL_HOURS_CREATED',
    'SPECIAL_HOURS_DELETED',
    'DAILY_LIMIT_SET',
    'DAILY_LIMIT_DELETED',
    'PASSWORD_CHANGED'
];

// STEP 2: Helper functions

function e($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function validDate(string $date): bool {

    if ($date === '') {
        return true;
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    return (
        $dateObject !== false &&
        $dateObject->format('Y-m-d') === $date
    );
}

function bindDynamicParams(
    mysqli_stmt $stmt,
    string $types,
    array &$params
): void {

    if ($types === '') {
        return;
    }

    $bindParams = [];

    foreach ($params as $key => &$value) {
        $bindParams[$key] = &$value;
    }

    array_unshift($bindParams, $types);

    call_user_func_array(
        [$stmt, 'bind_param'],
        $bindParams
    );
}

// STEP 3: Get filter and search values

$selectedAction = $_GET['action'] ?? '';
$searchTerm = $_GET['search'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$selectedAction = is_string($selectedAction)
    ? $selectedAction
    : '';

$searchTerm = is_string($searchTerm)
    ? trim($searchTerm)
    : '';

$dateFrom = is_string($dateFrom)
    ? $dateFrom
    : '';

$dateTo = is_string($dateTo)
    ? $dateTo
    : '';

// Validate action
if (
    $selectedAction !== '' &&
    !in_array($selectedAction, $allowedActions, true)
) {
    $selectedAction = '';
}

// Limit search length
if (strlen($searchTerm) > 100) {
    $searchTerm = substr($searchTerm, 0, 100);
}

// STEP 4: Validate date filters

$dateError = '';

if (
    !validDate($dateFrom) ||
    !validDate($dateTo)
) {
    $dateError = "Invalid date format. Please select valid dates.";

    $dateFrom = '';
    $dateTo = '';
}

if (
    $dateFrom !== '' &&
    $dateTo !== '' &&
    $dateFrom > $dateTo
) {
    $dateError = "Date From cannot be later than Date To.";

    $dateFrom = '';
    $dateTo = '';
}

// STEP 5: Pagination settings

$recordsPerPage = 20;

$currentPage = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

if (!$currentPage || $currentPage < 1) {
    $currentPage = 1;
}

// STEP 6: Build WHERE conditions

$conditions = [];
$params = [];
$types = "";

// Action filter
if ($selectedAction !== '') {

    $conditions[] = "a.action = ?";

    $params[] = $selectedAction;
    $types .= "s";
}

// Search filter
if ($searchTerm !== '') {

    $conditions[] = "
        (
            u.username LIKE ?
            OR a.action LIKE ?
            OR a.description LIKE ?
            OR a.ip_address LIKE ?
        )
    ";

    $searchValue = "%" . $searchTerm . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= "ssss";
}

// Date From filter
if ($dateFrom !== '') {

    $conditions[] = "a.created_at >= ?";

    $params[] = $dateFrom . " 00:00:00";
    $types .= "s";
}

// Date To filter
if ($dateTo !== '') {

    $nextDay = new DateTime($dateTo);
    $nextDay->modify('+1 day');

    $conditions[] = "a.created_at < ?";

    $params[] = $nextDay->format('Y-m-d') . " 00:00:00";
    $types .= "s";
}

// Build WHERE clause
$whereSQL = '';

if (!empty($conditions)) {
    $whereSQL = " WHERE " . implode(" AND ", $conditions);
}

// STEP 7: Count matching records

$countSQL = "
    SELECT COUNT(*) AS total_records
    FROM audit_logs a
    LEFT JOIN users u ON a.user_id = u.user_id
" . $whereSQL;

$countStmt = $conn->prepare($countSQL);

if (!$countStmt) {
    http_response_code(500);
    exit("Could not count audit logs.");
}

$countParams = $params;

bindDynamicParams(
    $countStmt,
    $types,
    $countParams
);

if (!$countStmt->execute()) {
    http_response_code(500);
    exit("Could not count audit logs.");
}

$countResult = $countStmt->get_result();
$countData = $countResult->fetch_assoc();

$totalRecords = (int)$countData['total_records'];

$countStmt->close();

// STEP 8: Calculate total pages

$totalPages = max(
    1,
    (int)ceil($totalRecords / $recordsPerPage)
);

if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}

$offset = ($currentPage - 1) * $recordsPerPage;

// STEP 9: Fetch current page records

$sql = "
    SELECT
        a.log_id,
        a.user_id,
        u.username,
        a.action,
        a.entity_type,
        a.entity_id,
        a.description,
        a.ip_address,
        a.created_at
    FROM audit_logs a
    LEFT JOIN users u ON a.user_id = u.user_id
" . $whereSQL . "
    ORDER BY a.created_at DESC, a.log_id DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit("Could not retrieve audit logs.");
}

// Prepare parameters
$fetchParams = $params;
$fetchTypes = $types . "ii";

$fetchParams[] = $recordsPerPage;
$fetchParams[] = $offset;

bindDynamicParams(
    $stmt,
    $fetchTypes,
    $fetchParams
);

if (!$stmt->execute()) {
    http_response_code(500);
    exit("Could not retrieve audit logs.");
}

$result = $stmt->get_result();

$auditLogs = [];

while ($row = $result->fetch_assoc()) {
    $auditLogs[] = $row;
}

$stmt->close();

// STEP 10: Record range

$firstRecord = $totalRecords > 0
    ? $offset + 1
    : 0;

$lastRecord = min(
    $offset + $recordsPerPage,
    $totalRecords
);

// STEP 11: Pagination URL

function pageUrl(
    int $page,
    string $action,
    string $search,
    string $dateFrom,
    string $dateTo
): string {

    $queryParams = [
        'page' => $page
    ];

    if ($action !== '') {
        $queryParams['action'] = $action;
    }

    if ($search !== '') {
        $queryParams['search'] = $search;
    }

    if ($dateFrom !== '') {
        $queryParams['date_from'] = $dateFrom;
    }

    if ($dateTo !== '') {
        $queryParams['date_to'] = $dateTo;
    }

    return BASE_URL .
        "/modules/admin/audit_logs/index.php?" .
        http_build_query($queryParams);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Audit Logs | Admin</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background: #f8fafc;
            margin: 0;
            padding: 30px;
            color: #1e293b;
        }

        .container {
            max-width: 1400px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }

        h1 {
            margin: 0;
            color: #0f172a;
        }

        .subtitle {
            color: #64748b;
            margin-top: 8px;
        }

        .back-link {
            text-decoration: none;
            background: #2563eb;
            color: white;
            padding: 10px 16px;
            border-radius: 6px;
        }

        /* Filter section */

        .filter-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }

        .filter-form {
            display: flex;
            align-items: end;
            gap: 15px;
            flex-wrap: wrap;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            flex: 1;
            min-width: 180px;
        }

        label {
            font-size: 14px;
            font-weight: 600;
            color: #334155;
        }

        input,
        select {
            padding: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 14px;
            background: white;
            width: 100%;
            box-sizing: border-box;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #2563eb;
        }

        .filter-button {
            background: #2563eb;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }

        .reset-link {
            text-decoration: none;
            color: #475569;
            padding: 12px 15px;
            font-size: 14px;
        }

        .date-error {
            background: #fef2f2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .count {
            color: #64748b;
            margin-bottom: 15px;
            font-size: 14px;
        }

        /* Table */

        .table-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            overflow-x: auto;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        th,
        td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }

        th {
            background: #f1f5f9;
            color: #334155;
            font-weight: 600;
        }

        tr:hover {
            background: #f8fafc;
        }

        .action {
            font-weight: 600;
            color: #2563eb;
            white-space: nowrap;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #64748b;
        }

        /* Pagination */

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .pagination a,
        .pagination span {
            padding: 9px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            text-decoration: none;
            color: #334155;
            font-size: 14px;
        }

        .pagination a:hover {
            background: #eff6ff;
            border-color: #2563eb;
        }

        .pagination .active {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
            font-weight: 600;
        }

        .pagination .disabled {
            color: #94a3b8;
            background: #f1f5f9;
            cursor: not-allowed;
        }

        .page-info {
            text-align: center;
            color: #64748b;
            font-size: 13px;
            margin-top: 15px;
        }

    </style>

</head>

<body>

<div class="container">

    <!-- Header -->

    <div class="header">

        <div>

            <h1>Audit Logs</h1>

            <p class="subtitle">
                Monitor system activities and user actions.
            </p>

        </div>

        <a
            class="back-link"
            href="<?php echo BASE_URL; ?>/modules/admin/dashboard.php"
        >
            Back to Dashboard
        </a>

    </div>


    <!-- Search and Filters -->

    <div class="filter-container">

        <?php if ($dateError !== ''): ?>

            <div class="date-error">
                <?php echo e($dateError); ?>
            </div>

        <?php endif; ?>

        <form method="GET" class="filter-form">

            <div class="form-group">

                <label for="action">
                    Filter by Action
                </label>

                <select name="action" id="action">

                    <option value="">
                        All Activities
                    </option>

                    <?php foreach ($allowedActions as $action): ?>

                        <option
                            value="<?php echo e($action); ?>"
                            <?php echo $selectedAction === $action ? 'selected' : ''; ?>
                        >
                            <?php echo e($action); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="form-group">

                <label for="search">
                    Search Activity
                </label>

                <input
                    type="text"
                    name="search"
                    id="search"
                    placeholder="Username, description or IP"
                    value="<?php echo e($searchTerm); ?>"
                    maxlength="100"
                >

            </div>


            <div class="form-group">

                <label for="date_from">
                    Date From
                </label>

                <input
                    type="date"
                    name="date_from"
                    id="date_from"
                    value="<?php echo e($dateFrom); ?>"
                >

            </div>


            <div class="form-group">

                <label for="date_to">
                    Date To
                </label>

                <input
                    type="date"
                    name="date_to"
                    id="date_to"
                    value="<?php echo e($dateTo); ?>"
                >

            </div>


            <button type="submit" class="filter-button">
                Apply Filter
            </button>

            <a
                href="<?php echo BASE_URL; ?>/modules/admin/audit_logs/index.php"
                class="reset-link"
            >
                Reset
            </a>

        </form>

    </div>


    <!-- Record Count -->

    <div class="count">

        Showing <?php echo $firstRecord; ?>–<?php echo $lastRecord; ?>

        of <?php echo $totalRecords; ?> matching records.

    </div>


    <!-- Audit Table -->

    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>Log ID</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Description</th>
                    <th>IP Address</th>
                    <th>Date & Time</th>
                </tr>

            </thead>

            <tbody>

                <?php if (empty($auditLogs)): ?>

                    <tr>

                        <td colspan="7" class="empty">
                            No matching audit records found.
                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($auditLogs as $log): ?>

                        <tr>

                            <td><?php echo e($log['log_id']); ?></td>

                            <td>
                                <?php
                                echo $log['username'] !== null
                                    ? e($log['username'])
                                    : 'Unknown / Unauthenticated';
                                ?>
                            </td>

                            <td class="action">
                                <?php echo e($log['action']); ?>
                            </td>

                            <td>
                                <?php echo e($log['entity_type'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php echo e($log['description'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php echo e($log['ip_address'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php echo e($log['created_at']); ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>


    <!-- Pagination -->

    <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php if ($currentPage > 1): ?>

                <a href="<?php echo e(pageUrl($currentPage - 1, $selectedAction, $searchTerm, $dateFrom, $dateTo)); ?>">
                    Previous
                </a>

            <?php else: ?>

                <span class="disabled">Previous</span>

            <?php endif; ?>


            <?php

            $startPage = max(1, $currentPage - 2);
            $endPage = min($totalPages, $currentPage + 2);

            ?>


            <?php if ($startPage > 1): ?>

                <a href="<?php echo e(pageUrl(1, $selectedAction, $searchTerm, $dateFrom, $dateTo)); ?>">
                    1
                </a>

                <?php if ($startPage > 2): ?>
                    <span>...</span>
                <?php endif; ?>

            <?php endif; ?>


            <?php for ($page = $startPage; $page <= $endPage; $page++): ?>

                <?php if ($page === $currentPage): ?>

                    <span class="active">
                        <?php echo $page; ?>
                    </span>

                <?php else: ?>

                    <a href="<?php echo e(pageUrl($page, $selectedAction, $searchTerm, $dateFrom, $dateTo)); ?>">
                        <?php echo $page; ?>
                    </a>

                <?php endif; ?>

            <?php endfor; ?>


            <?php if ($endPage < $totalPages): ?>

                <?php if ($endPage < $totalPages - 1): ?>
                    <span>...</span>
                <?php endif; ?>

                <a href="<?php echo e(pageUrl($totalPages, $selectedAction, $searchTerm, $dateFrom, $dateTo)); ?>">
                    <?php echo $totalPages; ?>
                </a>

            <?php endif; ?>


            <?php if ($currentPage < $totalPages): ?>

                <a href="<?php echo e(pageUrl($currentPage + 1, $selectedAction, $searchTerm, $dateFrom, $dateTo)); ?>">
                    Next
                </a>

            <?php else: ?>

                <span class="disabled">Next</span>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <div class="page-info">

        Page <?php echo $currentPage; ?>
        of <?php echo $totalPages; ?>

        | 20 records per page

    </div>

</div>

</body>
</html>
