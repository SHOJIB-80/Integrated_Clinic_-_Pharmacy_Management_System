<?php

/**
 * Doctor schedule helpers (validation, CSRF, flash messages, availability).
 *
 * All functions are prefixed sched_ / doctor_ so they never clash with the
 * e() helper that each page defines for itself.
 *
 * Conventions
 *   day_of_week : 1 = Monday ... 7 = Sunday (same as PHP date('N'))
 *   times       : 'HH:MM:SS' strings (24h) - they compare correctly as text
 *   dates       : 'YYYY-MM-DD'
 */

function sched_day_names(): array
{
    return [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday'
    ];
}

/* ---------- CSRF ---------- */

function sched_csrf_token(): string
{
    if (empty($_SESSION['schedule_csrf'])) {
        $_SESSION['schedule_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['schedule_csrf'];
}

function sched_require_post_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit("405 Method Not Allowed");
    }

    $submitted = $_POST['csrf_token'] ?? '';
    $session = $_SESSION['schedule_csrf'] ?? '';

    if (
        !is_string($submitted) ||
        $submitted === '' ||
        !is_string($session) ||
        $session === '' ||
        !hash_equals($session, $submitted)
    ) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }
}

/* ---------- Flash messages ---------- */

function sched_flash(string $type, $messages, ?array $old = null): void
{
    $_SESSION['sched_flash'] = [
        'type' => $type,
        'messages' => (array) $messages,
        'old' => $old
    ];
}

function sched_take_flash(): ?array
{
    $flash = $_SESSION['sched_flash'] ?? null;
    unset($_SESSION['sched_flash']);

    return is_array($flash) ? $flash : null;
}

/* ---------- Parsing ---------- */

/** Accepts HH:MM or HH:MM:SS, returns HH:MM:00 or null. */
function sched_parse_time($value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);

    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $value, $m)) {
        return null;
    }

    return $m[1] . ':' . $m[2] . ':00';
}

/** Strict YYYY-MM-DD, returns the same string or null. */
function sched_parse_date($value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    if (
        $date === false ||
        ($errors !== false &&
            ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $value;
}

function sched_time_to_minutes(string $time): int
{
    return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
}

function sched_format_time(?string $time): string
{
    return $time === null || $time === ''
        ? ''
        : date('h:i A', strtotime($time));
}

function sched_format_date(string $date): string
{
    return date('d M Y', strtotime($date));
}

/* ---------- Validation ---------- */

/**
 * Validate the optional break rows (break_start[] / break_end[]).
 * Returns [breaks, errors]; breaks are sorted and normalised.
 */
function sched_validate_breaks(
    array $starts,
    array $ends,
    string $sessionStart,
    string $sessionEnd
): array {

    $breaks = [];
    $errors = [];
    $count = max(count($starts), count($ends));

    if ($count > 10) {
        return [[], ["Too many break rows submitted."]];
    }

    for ($i = 0; $i < $count; $i++) {

        $rawStart = trim((string) ($starts[$i] ?? ''));
        $rawEnd = trim((string) ($ends[$i] ?? ''));
        $row = $i + 1;

        // Empty row = no break
        if ($rawStart === '' && $rawEnd === '') {
            continue;
        }

        if ($rawStart === '' || $rawEnd === '') {
            $errors[] = "Break $row: both start and end time are required.";
            continue;
        }

        $start = sched_parse_time($rawStart);
        $end = sched_parse_time($rawEnd);

        if ($start === null || $end === null) {
            $errors[] = "Break $row: invalid time.";
            continue;
        }

        if ($end <= $start) {
            $errors[] = "Break $row: end time must be later than start time.";
            continue;
        }

        if ($start < $sessionStart || $end > $sessionEnd) {
            $errors[] = "Break $row: must fall within the working hours.";
            continue;
        }

        $breaks[] = [$start, $end];
    }

    usort($breaks, fn($a, $b) => strcmp($a[0], $b[0]));

    for ($i = 1; $i < count($breaks); $i++) {
        if ($breaks[$i][0] < $breaks[$i - 1][1]) {
            $errors[] = "Break periods must not overlap each other.";
            break;
        }
    }

    return [$breaks, $errors];
}

/**
 * Is there another ACTIVE session of this doctor on this day that overlaps
 * [start, end)? Call inside a transaction after locking the doctor row.
 */
function sched_overlap_exists(
    mysqli $conn,
    int $doctorId,
    int $day,
    string $start,
    string $end,
    int $excludeScheduleId = 0
): bool {

    $stmt = $conn->prepare(
        "SELECT schedule_id
         FROM doctor_schedules
         WHERE doctor_id = ?
           AND day_of_week = ?
           AND is_active = 1
           AND schedule_id <> ?
           AND start_time < ?
           AND end_time > ?
         LIMIT 1
         FOR UPDATE"
    );

    if (!$stmt) {
        throw new Exception("Unable to check schedule overlap.");
    }

    $stmt->bind_param("iiiss", $doctorId, $day, $excludeScheduleId, $end, $start);
    $stmt->execute();
    $found = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    return $found;
}

/** Load and validate the weekly-schedule form fields shared by store/update. */
function sched_read_schedule_input(array $post): array
{
    $errors = [];

    $doctorId = filter_var($post['doctor_id'] ?? '', FILTER_VALIDATE_INT);
    $day = filter_var($post['day_of_week'] ?? '', FILTER_VALIDATE_INT);
    $start = sched_parse_time($post['start_time'] ?? '');
    $end = sched_parse_time($post['end_time'] ?? '');
    $limitRaw = trim((string) ($post['daily_appointment_limit'] ?? ''));
    $isActive = isset($post['is_active']) && $post['is_active'] === '1' ? 1 : 0;

    if (!$doctorId || $doctorId <= 0) {
        $errors[] = "Please select a valid doctor.";
    }

    if ($day === false || $day < 1 || $day > 7) {
        $errors[] = "Please select a valid day of the week.";
    }

    if ($start === null) {
        $errors[] = "Please enter a valid start time.";
    }

    if ($end === null) {
        $errors[] = "Please enter a valid end time.";
    }

    if ($start !== null && $end !== null && $end <= $start) {
        $errors[] = "End time must be later than start time.";
    }

    $limit = null;

    if ($limitRaw !== '') {
        $limit = filter_var($limitRaw, FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1 || $limit > 1000) {
            $errors[] = "Daily appointment limit must be a whole number between 1 and 1000.";
            $limit = null;
        }
    }

    $breaks = [];

    if ($start !== null && $end !== null && $end > $start) {
        $starts = is_array($post['break_start'] ?? null) ? array_values($post['break_start']) : [];
        $ends = is_array($post['break_end'] ?? null) ? array_values($post['break_end']) : [];

        [$breaks, $breakErrors] = sched_validate_breaks($starts, $ends, $start, $end);
        $errors = array_merge($errors, $breakErrors);
    }

    return [
        'errors' => $errors,
        'doctor_id' => (int) $doctorId,
        'day' => (int) $day,
        'start' => $start,
        'end' => $end,
        'limit' => $limit,
        'is_active' => $isActive,
        'breaks' => $breaks
    ];
}

/** Insert break rows for a schedule (call inside a transaction). */
function sched_insert_breaks(mysqli $conn, int $scheduleId, array $breaks): void
{
    if (!$breaks) {
        return;
    }

    $stmt = $conn->prepare(
        "INSERT INTO doctor_schedule_breaks (schedule_id, break_start, break_end)
         VALUES (?, ?, ?)"
    );

    if (!$stmt) {
        throw new Exception("Unable to save breaks.");
    }

    foreach ($breaks as [$bStart, $bEnd]) {
        $stmt->bind_param("iss", $scheduleId, $bStart, $bEnd);

        if (!$stmt->execute()) {
            throw new Exception("Unable to save break.");
        }
    }

    $stmt->close();
}

/* ---------- Availability (used by the future Appointment module) ---------- */

/**
 * Working windows and daily limit of a doctor on one date.
 *
 * Priority:
 *   1. Leave covering the date            -> unavailable
 *   2. Special hours for the date         -> replace the weekly sessions
 *   3. Active weekly sessions of that day -> with their breaks
 * Daily limit: doctor_daily_limits for the date, otherwise the sum of the
 * session limits (a session without its own limit counts as the doctor's
 * default), capped by the doctor's profile limit.
 *
 * @return array{available:bool,reason:string,windows:array,daily_limit:int}
 */
function doctor_get_availability(mysqli $conn, int $doctorId, string $date): array
{
    $result = [
        'available' => false,
        'reason' => '',
        'windows' => [],
        'daily_limit' => 0
    ];

    if (sched_parse_date($date) === null) {
        $result['reason'] = 'Invalid date.';
        return $result;
    }

    // Doctor profile
    $stmt = $conn->prepare(
        "SELECT daily_appointment_limit FROM doctors WHERE doctor_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $doctorId);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$doctor) {
        $result['reason'] = 'Doctor not found.';
        return $result;
    }

    $profileLimit = (int) $doctor['daily_appointment_limit'];

    // 1 + 2: exceptions covering the date
    $stmt = $conn->prepare(
        "SELECT exception_type, start_time, end_time, reason
         FROM doctor_schedule_exceptions
         WHERE doctor_id = ? AND start_date <= ? AND end_date >= ?"
    );
    $stmt->bind_param("iss", $doctorId, $date, $date);
    $stmt->execute();
    $exceptions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $special = null;

    foreach ($exceptions as $ex) {
        if ($ex['exception_type'] === 'leave') {
            $result['reason'] = 'Doctor is on leave.';
            return $result;
        }

        if ($ex['exception_type'] === 'special_hours') {
            $special = $ex;
        }
    }

    $windows = [];

    if ($special !== null) {

        $windows[] = [
            'start' => $special['start_time'],
            'end' => $special['end_time'],
            'breaks' => [],
            'limit' => null
        ];

    } else {

        $day = (int) date('N', strtotime($date));

        $stmt = $conn->prepare(
            "SELECT schedule_id, start_time, end_time, daily_appointment_limit
             FROM doctor_schedules
             WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1
             ORDER BY start_time ASC"
        );
        $stmt->bind_param("ii", $doctorId, $day);
        $stmt->execute();
        $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $breakStmt = $conn->prepare(
            "SELECT break_start, break_end
             FROM doctor_schedule_breaks
             WHERE schedule_id = ?
             ORDER BY break_start ASC"
        );

        foreach ($sessions as $session) {

            $scheduleId = (int) $session['schedule_id'];
            $breakStmt->bind_param("i", $scheduleId);
            $breakStmt->execute();
            $breaks = $breakStmt->get_result()->fetch_all(MYSQLI_ASSOC);

            $windows[] = [
                'start' => $session['start_time'],
                'end' => $session['end_time'],
                'breaks' => array_map(
                    fn($b) => [$b['break_start'], $b['break_end']],
                    $breaks
                ),
                'limit' => $session['daily_appointment_limit'] === null
                    ? null
                    : (int) $session['daily_appointment_limit']
            ];
        }

        $breakStmt->close();
    }

    if (!$windows) {
        $result['reason'] = 'Doctor has no working hours on this date.';
        return $result;
    }

    // Daily limit
    $stmt = $conn->prepare(
        "SELECT max_appointments
         FROM doctor_daily_limits
         WHERE doctor_id = ? AND limit_date = ?
         LIMIT 1"
    );
    $stmt->bind_param("is", $doctorId, $date);
    $stmt->execute();
    $override = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($override) {
        $limit = (int) $override['max_appointments'];
    } else {
        $sum = 0;

        foreach ($windows as $w) {
            $sum += $w['limit'] ?? $profileLimit;
        }

        $limit = min($sum, $profileLimit);
    }

    $result['available'] = true;
    $result['windows'] = $windows;
    $result['daily_limit'] = $limit;

    return $result;
}

/**
 * Can an appointment start at $time on $date?
 * With $durationMinutes the whole appointment must fit inside one working
 * window and must not touch a break. This checks the SCHEDULE only; counting
 * existing appointments against daily_limit is the Appointment module's job.
 */
function doctor_is_available(
    mysqli $conn,
    int $doctorId,
    string $date,
    string $time,
    int $durationMinutes = 0
): bool {

    $time = sched_parse_time($time);

    if ($time === null) {
        return false;
    }

    $availability = doctor_get_availability($conn, $doctorId, $date);

    if (!$availability['available']) {
        return false;
    }

    $from = sched_time_to_minutes($time);
    $to = $from + max(0, $durationMinutes);

    foreach ($availability['windows'] as $w) {

        $wStart = sched_time_to_minutes($w['start']);
        $wEnd = sched_time_to_minutes($w['end']);

        if ($from < $wStart || $from >= $wEnd) {
            continue;
        }

        if ($durationMinutes > 0 && $to > $wEnd) {
            continue;
        }

        $blocked = false;

        foreach ($w['breaks'] as [$bStart, $bEnd]) {

            $bs = sched_time_to_minutes($bStart);
            $be = sched_time_to_minutes($bEnd);

            // start inside break, or appointment runs into the break
            if (($from >= $bs && $from < $be) ||
                ($durationMinutes > 0 && $from < $bs && $to > $bs)) {
                $blocked = true;
                break;
            }
        }

        if (!$blocked) {
            return true;
        }
    }

    return false;
}

?>
