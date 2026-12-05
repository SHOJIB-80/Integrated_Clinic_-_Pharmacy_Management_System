
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist']);

// Search
$search = trim($_GET['search'] ?? '');

// Pagination
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

// Convert PT-000001 into internal patient ID
$searchId = 0;

if (preg_match('/^PT-(\d+)$/i', $search, $matches)) {
    $searchId = (int) $matches[1];
}

$searchLike = "%" . $search . "%";

// Search conditions
$where = "WHERE (
    patient_id = ?
    OR full_name LIKE ?
    OR phone_number LIKE ?
)";

// Count matching patients
$countSql = "SELECT COUNT(*) AS total FROM patients $where";

$countStmt = $conn->prepare($countSql);

$countStmt->bind_param(
    "iss",
    $searchId,
    $searchLike,
    $searchLike
);

$countStmt->execute();

$totalPatients = (int) $countStmt
    ->get_result()
    ->fetch_assoc()['total'];

$countStmt->close();

$totalPages = max(1, (int) ceil($totalPatients / $perPage));

// Fetch patients
$sql = "
    SELECT
        patient_id,
        full_name,
        date_of_birth,
        gender,
        phone_number,
        email,
        created_at
    FROM patients
    $where
    ORDER BY patient_id DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "issii",
    $searchId,
    $searchLike,
    $searchLike,
    $perPage,
    $offset
);

$stmt->execute();

$result = $stmt->get_result();

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Patient Management | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Patient Management</h1>

        <p>
            View, search and manage registered patients.
        </p>

        <hr>

        <p>
            <strong>Total Patients:</strong>
            <?php echo $totalPatients; ?>
        </p>

        <a href="<?php echo BASE_URL; ?>/modules/patients/create.php">
            <button type="button">
                + Register New Patient
            </button>
        </a>

        <hr>

        <h3>Search Patients</h3>

        <form method="GET" action="">

            <label for="search">
                Patient ID, Name or Phone Number
            </label>

            <br>

            <input
                type="text"
                id="search"
                name="search"
                placeholder="Example: PT-000001 or patient name"
                value="<?php echo e($search); ?>"
            >

            <br><br>

            <button type="submit">Search</button>

            <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
                Clear Search
            </a>

        </form>

        <hr>

        <h3>Registered Patients</h3>

        <?php if ($result->num_rows > 0): ?>

            <table border="1" cellpadding="10" cellspacing="0">

                <thead>

                    <tr>
                        <th>Patient ID</th>
                        <th>Full Name</th>
                        <th>Date of Birth</th>
                        <th>Gender</th>
                        <th>Phone Number</th>
                        <th>Email</th>
                        <th>Registration Date</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php while ($patient = $result->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?php
                                    echo 'PT-' . str_pad(
                                        $patient['patient_id'],
                                        6,
                                        '0',
                                        STR_PAD_LEFT
                                    );
                                    ?>
                                </strong>
                            </td>

                            <td>
                                <?php echo e($patient['full_name']); ?>
                            </td>

                            <td>
                                <?php echo date(
                                    'd M Y',
                                    strtotime($patient['date_of_birth'])
                                ); ?>
                            </td>

                            <td>
                                <?php echo e(
                                    ucwords(str_replace('_', ' ', $patient['gender']))
                                ); ?>
                            </td>

                            <td>
                                <?php echo e($patient['phone_number']); ?>
                            </td>

                            <td>
                                <?php echo e(
                                    $patient['email'] ?: 'Not provided'
                                ); ?>
                            </td>

                            <td>
                                <?php echo date(
                                    'd M Y',
                                    strtotime($patient['created_at'])
                                ); ?>
                            </td>

                            <td>
                                <a href="<?php echo BASE_URL; ?>/modules/patients/view.php?id=<?php echo (int) $patient['patient_id']; ?>">
                                    View Details
                                </a>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

            <br>

            <!-- Pagination -->

            <?php if ($page > 1): ?>

                <a href="?search=<?php echo urlencode($search); ?>&page=<?php echo $page - 1; ?>">
                    Previous
                </a>

            <?php endif; ?>

            Page <?php echo $page; ?> of <?php echo $totalPages; ?>

            <?php if ($page < $totalPages): ?>

                <a href="?search=<?php echo urlencode($search); ?>&page=<?php echo $page + 1; ?>">
                    Next
                </a>

            <?php endif; ?>

        <?php else: ?>

            <p>No patients found.</p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>

<?php

$stmt->close();

?>
