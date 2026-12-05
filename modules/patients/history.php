
<?php

require_once __DIR__ . "/../../includes/auth_check.php";
require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../config/database.php";

require_role(['admin', 'receptionist']);

// STEP 1: Get patient ID
$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$patientId || $patientId <= 0) {
    http_response_code(400);
    exit("Invalid patient ID.");
}

// STEP 2: Fetch patient information
$patientStmt = $conn->prepare(
    "SELECT patient_id, full_name
     FROM patients
     WHERE patient_id = ?
     LIMIT 1"
);

if (!$patientStmt) {
    http_response_code(500);
    exit("Unable to retrieve patient information.");
}

$patientStmt->bind_param("i", $patientId);
$patientStmt->execute();

$patient = $patientStmt->get_result()->fetch_assoc();

$patientStmt->close();

if (!$patient) {
    http_response_code(404);
    exit("Patient not found.");
}

// STEP 3: Fetch change history with staff information
$historyStmt = $conn->prepare(
    "SELECT
        h.history_id,
        h.field_name,
        h.changed_at,
        u.username,
        u.role
     FROM patient_change_history h
     LEFT JOIN users u
        ON h.changed_by = u.user_id
     WHERE h.patient_id = ?
     ORDER BY h.changed_at DESC, h.history_id DESC"
);

if (!$historyStmt) {
    http_response_code(500);
    exit("Unable to retrieve patient history.");
}

$historyStmt->bind_param("i", $patientId);
$historyStmt->execute();

$historyResult = $historyStmt->get_result();

// STEP 4: Generate patient code
$patientCode = 'PT-' . str_pad(
    $patient['patient_id'],
    6,
    '0',
    STR_PAD_LEFT
);

// STEP 5: Safe output helper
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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Patient Change History | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Patient Information Change History</h1>

        <p>
            Record of changes made to this patient's information.
        </p>

        <hr>

        <h2><?php echo e($patientCode); ?></h2>

        <p>
            <strong>Patient Name:</strong>
            <?php echo e($patient['full_name']); ?>
        </p>

        <hr>

        <h3>Change Records</h3>

        <?php if ($historyResult->num_rows > 0): ?>

            <table border="1" cellpadding="10" cellspacing="0">

                <thead>

                    <tr>
                        <th>History ID</th>
                        <th>Changed Information</th>
                        <th>Changed By</th>
                        <th>Staff Role</th>
                        <th>Date & Time</th>
                    </tr>

                </thead>

                <tbody>

                    <?php while ($history = $historyResult->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?php echo (int) $history['history_id']; ?>
                            </td>

                            <td>
                                <?php echo e(
                                    ucwords(str_replace(
                                        '_',
                                        ' ',
                                        $history['field_name']
                                    ))
                                ); ?>
                            </td>

                            <td>
                                <?php echo e(
                                    $history['username'] ?? 'Account unavailable'
                                ); ?>
                            </td>

                            <td>
                                <?php echo e(
                                    $history['role']
                                        ? ucfirst($history['role'])
                                        : 'N/A'
                                ); ?>
                            </td>

                            <td>
                                <?php echo date(
                                    'd M Y, h:i A',
                                    strtotime($history['changed_at'])
                                ); ?>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <p>
                No information changes have been recorded for this patient.
            </p>

        <?php endif; ?>

        <hr>

        <a href="<?php echo BASE_URL; ?>/modules/patients/view.php?id=<?php echo (int) $patientId; ?>">
            Back to Patient Details
        </a>

        <br><br>

        <a href="<?php echo BASE_URL; ?>/modules/patients/index.php">
            Back to Patient List
        </a>

    </section>

</main>

</body>

</html>

<?php

$historyStmt->close();

?>
