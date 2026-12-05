
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');


echo "CHECK 1: PHP is running.<br>";

require_once __DIR__ . "/../../../includes/auth_check.php";

echo "CHECK 2: Authentication passed.<br>";

require_once __DIR__ . "/../../../config/app.php";

echo "CHECK 3: App config loaded.<br>";

require_once __DIR__ . "/../../../config/database.php";

echo "CHECK 4: Database connected.<br>";

echo "CHECK 5: Continuing execution.<br>";


// Allowed roles
require_role(['admin', 'receptionist', 'doctor']);

// Determine which doctor profile to display
$doctorId = 0;

if ($_SESSION['role'] === 'doctor') {

    // A doctor can only view their own schedule
    $stmt = $conn->prepare(
        "SELECT doctor_id
         FROM doctors
         WHERE user_id = ?
         LIMIT 1"
    );

    if (!$stmt) {
        http_response_code(500);
        exit("Unable to retrieve doctor profile.");
    }

    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();

    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$doctor) {
        http_response_code(404);
        exit("Doctor profile not found.");
    }

    $doctorId = (int) $doctor['doctor_id'];

} else {

    // Admin and Receptionist select a doctor
    $doctorId = max(0, (int) ($_GET['doctor_id'] ?? 0));
}

// Fetch doctor list for Admin and Receptionist
$doctors = [];

if ($_SESSION['role'] !== 'doctor') {

    $doctorResult = $conn->query(
        "SELECT doctor_id, full_name, specialization
         FROM doctors
         ORDER BY full_name ASC"
    );

    if (!$doctorResult) {
        http_response_code(500);
        exit("Unable to retrieve doctors.");
    }

    while ($row = $doctorResult->fetch_assoc()) {
        $doctors[] = $row;
    }

    // If no doctor selected, show first doctor
    if ($doctorId === 0 && count($doctors) > 0) {
        $doctorId = (int) $doctors[0]['doctor_id'];
    }
}

// Fetch selected doctor details
$selectedDoctor = null;

if ($doctorId > 0) {

    $stmt = $conn->prepare(
        "SELECT doctor_id, full_name, specialization
         FROM doctors
         WHERE doctor_id = ?
         LIMIT 1"
    );

    if (!$stmt) {
        http_response_code(500);
        exit("Unable to retrieve doctor information.");
    }

    $stmt->bind_param("i", $doctorId);
    $stmt->execute();

    $selectedDoctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$selectedDoctor) {
        http_response_code(404);
        exit("Doctor not found.");
    }
}

// Fetch weekly schedules
$schedules = [];

if ($selectedDoctor) {

    $stmt = $conn->prepare(
        "SELECT
            schedule_id,
            day_of_week,
            start_time,
            end_time,
            is_active
         FROM doctor_schedules
         WHERE doctor_id = ?
         ORDER BY day_of_week ASC, start_time ASC"
    );

    if (!$stmt) {
        http_response_code(500);
        exit("Unable to retrieve doctor schedules.");
    }

    $stmt->bind_param("i", $doctorId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $schedules[] = $row;
    }

    $stmt->close();
}

// Day names
$dayNames = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday'
];

// Escape output
function e($value): string {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Format time
function formatTime($time): string {
    return date('h:i A', strtotime($time));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Doctor Schedules | Clinic & Pharmacy</title>

    <link rel="stylesheet"
          href="<?php echo BASE_URL; ?>/assets/css/style.css">

</head>

<body>

<main class="container">

    <section class="welcome">

        <h1>Doctor Schedule Management</h1>

        <p>
            View weekly availability and working sessions
            of registered doctors.
        </p>

        <hr>

        <?php if ($_SESSION['role'] !== 'doctor'): ?>

            <form method="GET" action="">

                <label for="doctor_id">
                    Select Doctor
                </label>

                <br>

                <select
                    name="doctor_id"
                    id="doctor_id"
                    required
                >

                    <?php foreach ($doctors as $doctor): ?>

                        <option
                            value="<?php echo (int) $doctor['doctor_id']; ?>"
                            <?php echo (
                                $doctorId === (int) $doctor['doctor_id']
                            ) ? 'selected' : ''; ?>
                        >

                            <?php
                            echo e($doctor['full_name']);
                            echo ' - ';
                            echo e($doctor['specialization']);
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit">
                    View Schedule
                </button>

            </form>

            <hr>

        <?php endif; ?>

        <?php if ($selectedDoctor): ?>

            <h2>
                <?php echo e($selectedDoctor['full_name']); ?>
            </h2>

            <p>
                <strong>Specialization:</strong>
                <?php echo e($selectedDoctor['specialization']); ?>
            </p>

            <h3>Weekly Schedule</h3>

            <?php if ($_SESSION['role'] === 'admin'): ?>

                <p>
                    <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/create.php?doctor_id=<?php echo $doctorId; ?>">
                        + Add Schedule
                    </a>
                </p>

            <?php endif; ?>

            <?php if (count($schedules) > 0): ?>

                <table border="1" cellpadding="10" cellspacing="0">

                    <thead>

                        <tr>
                            <th>Day</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($schedules as $schedule): ?>

                            <tr>

                                <td>
                                    <?php
                                    echo e(
                                        $dayNames[
                                            (int) $schedule['day_of_week']
                                        ]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo formatTime(
                                        $schedule['start_time']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo formatTime(
                                        $schedule['end_time']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo $schedule['is_active']
                                        ? 'Active'
                                        : 'Inactive';
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <p>
                    No weekly schedule has been created
                    for this doctor yet.
                </p>

            <?php endif; ?>

        <?php else: ?>

            <p>
                No doctor profile is currently available.
            </p>

        <?php endif; ?>

        <hr>

        <a href="<?php echo BASE_URL; ?>/modules/doctors/index.php">
            Back to Doctor Management
        </a>

    </section>

</main>

</body>

</html>
