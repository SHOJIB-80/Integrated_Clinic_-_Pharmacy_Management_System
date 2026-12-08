<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist', 'doctor']);

$role = $_SESSION['role'];

// Search
$search = trim($_GET['search'] ?? '');

// Pagination
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

// Convert DOC-000001 into internal doctor ID
$searchId = 0;

if (preg_match('/^DOC-(\d+)$/i', $search, $matches)) {
    $searchId = (int) $matches[1];
}

$searchLike = "%" . $search . "%";

// Search conditions: Doctor ID, name, specialization, staff username
$where = "WHERE (
    d.doctor_id = ?
    OR d.full_name LIKE ?
    OR d.specialization LIKE ?
    OR u.username LIKE ?
)";

// Count matching doctors
$countStmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM doctors d
     INNER JOIN users u ON d.user_id = u.user_id
     $where"
);

if (!$countStmt) {
    http_response_code(500);
    exit("Unable to retrieve doctors.");
}

$countStmt->bind_param(
    "isss",
    $searchId,
    $searchLike,
    $searchLike,
    $searchLike
);
$countStmt->execute();

$totalDoctors = (int) $countStmt
    ->get_result()
    ->fetch_assoc()['total'];

$countStmt->close();

$totalPages = max(1, (int) ceil($totalDoctors / $perPage));

// Fetch doctors
$stmt = $conn->prepare(
    "SELECT
        d.doctor_id,
        d.full_name,
        d.specialization,
        d.consultation_fee,
        d.default_consultation_minutes,
        d.daily_appointment_limit,
        u.username,
        u.status AS account_status
     FROM doctors d
     INNER JOIN users u ON d.user_id = u.user_id
     $where
     ORDER BY d.doctor_id DESC
     LIMIT ? OFFSET ?"
);

if (!$stmt) {
    http_response_code(500);
    exit("Unable to retrieve doctors.");
}

$stmt->bind_param(
    "isssii",
    $searchId,
    $searchLike,
    $searchLike,
    $searchLike,
    $perPage,
    $offset
);
$stmt->execute();

$result = $stmt->get_result();

function e($value): string {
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

    <title>Doctor Management | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Doctor Management</h1>

        <p>
            View, search and manage registered doctor profiles.
        </p>

        <hr>

        <p>
            <strong>Total Doctors:</strong>
            <?php echo $totalDoctors; ?>
        </p>

        <?php if ($role === 'admin'): ?>

            <a href="<?php echo BASE_URL; ?>/modules/doctors/create.php">
                <button type="button">
                    + Create Doctor Profile
                </button>
            </a>

        <?php endif; ?>

        <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/index.php">
            <button type="button">
                View Doctor Schedules
            </button>
        </a>

        <hr>

        <h3>Search Doctors</h3>

        <form method="GET" action="">

            <label for="search">
                Doctor ID, Name, Specialization or Staff Username
            </label>

            <br>

            <input
                type="text"
                id="search"
                name="search"
                placeholder="Example: DOC-000001 or doctor name"
                value="<?php echo e($search); ?>"
            >

            <br><br>

            <button type="submit">Search</button>

            <a href="<?php echo BASE_URL; ?>/modules/doctors/index.php">
                Clear Search
            </a>

        </form>

        <hr>

        <h3>Registered Doctors</h3>

        <?php if ($result->num_rows > 0): ?>

            <table border="1" cellpadding="10" cellspacing="0">

                <thead>

                    <tr>
                        <th>Doctor ID</th>
                        <th>Doctor Name</th>
                        <th>Specialization</th>
                        <th>Consultation Fee</th>
                        <th>Consultation Duration</th>
                        <th>Daily Limit</th>
                        <th>Staff Username</th>
                        <th>Account Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php while ($doctor = $result->fetch_assoc()): ?>

                        <?php $doctorId = (int) $doctor['doctor_id']; ?>

                        <tr>

                            <td>
                                <strong>
                                    <?php
                                    echo 'DOC-' . str_pad(
                                        (string) $doctorId,
                                        6,
                                        '0',
                                        STR_PAD_LEFT
                                    );
                                    ?>
                                </strong>
                            </td>

                            <td><?php echo e($doctor['full_name']); ?></td>

                            <td><?php echo e($doctor['specialization']); ?></td>

                            <td>
                                ৳<?php echo number_format(
                                    (float) $doctor['consultation_fee'],
                                    2
                                ); ?>
                            </td>

                            <td>
                                <?php echo (int) $doctor['default_consultation_minutes']; ?>
                                minutes
                            </td>

                            <td>
                                <?php echo (int) $doctor['daily_appointment_limit']; ?>
                            </td>

                            <td><?php echo e($doctor['username']); ?></td>

                            <td>
                                <?php echo e(ucfirst($doctor['account_status'])); ?>
                            </td>

                            <td>

                                <?php if ($role !== 'doctor'): ?>

                                    <a href="<?php echo BASE_URL; ?>/modules/doctors/view.php?id=<?php echo $doctorId; ?>">
                                        View Profile
                                    </a>

                                    |

                                <?php endif; ?>

                                <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/index.php?doctor_id=<?php echo $doctorId; ?>">
                                    Schedule
                                </a>

                                <?php if ($role === 'admin'): ?>

                                    |

                                    <a href="<?php echo BASE_URL; ?>/modules/doctors/edit.php?id=<?php echo $doctorId; ?>">
                                        Edit Profile
                                    </a>

                                <?php endif; ?>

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

            <p>No doctors found.</p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>

<?php

$stmt->close();

?>
