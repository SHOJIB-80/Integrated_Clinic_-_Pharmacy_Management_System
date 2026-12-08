<?php

/**
 * Shared weekly-schedule form (included by create.php and edit.php).
 *
 * Expected variables:
 *   $formAction   - POST target URL
 *   $formDoctors  - list of doctors (create only)
 *   $formDoctor   - selected doctor row (edit: fixed doctor)
 *   $values       - current field values
 *   $isEdit       - bool
 *   $scheduleId   - int (edit only)
 */

$dayNames = sched_day_names();
$breakRows = $values['breaks'];

while (count($breakRows) < 3) {
    $breakRows[] = ['', ''];
}

?>

<form method="POST" action="<?php echo e($formAction); ?>">

    <input type="hidden" name="csrf_token"
           value="<?php echo e(sched_csrf_token()); ?>">

    <?php if ($isEdit): ?>
        <input type="hidden" name="schedule_id"
               value="<?php echo (int) $scheduleId; ?>">
    <?php endif; ?>

    <label for="doctor_id">Doctor</label>
    <br>

    <?php if ($isEdit): ?>

        <input type="hidden" name="doctor_id"
               value="<?php echo (int) $formDoctor['doctor_id']; ?>">
        <strong>
            <?php echo e($formDoctor['full_name']); ?>
            (DOC-<?php echo str_pad((string) $formDoctor['doctor_id'], 6, '0', STR_PAD_LEFT); ?>)
        </strong>

    <?php else: ?>

        <select name="doctor_id" id="doctor_id" required>
            <option value="">-- Select Doctor --</option>
            <?php foreach ($formDoctors as $d): ?>
                <option value="<?php echo (int) $d['doctor_id']; ?>"
                    <?php echo ((int) $values['doctor_id'] === (int) $d['doctor_id']) ? 'selected' : ''; ?>>
                    <?php echo e($d['full_name'] . ' - ' . $d['specialization']); ?>
                </option>
            <?php endforeach; ?>
        </select>

    <?php endif; ?>

    <br><br>

    <label for="day_of_week">Day of the week</label>
    <br>
    <select name="day_of_week" id="day_of_week" required>
        <option value="">-- Select Day --</option>
        <?php foreach ($dayNames as $num => $name): ?>
            <option value="<?php echo $num; ?>"
                <?php echo ((int) $values['day_of_week'] === $num) ? 'selected' : ''; ?>>
                <?php echo e($name); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <br><br>

    <label for="start_time">Start time</label>
    <br>
    <input type="time" id="start_time" name="start_time" required
           value="<?php echo e(substr((string) $values['start_time'], 0, 5)); ?>">

    <br><br>

    <label for="end_time">End time</label>
    <br>
    <input type="time" id="end_time" name="end_time" required
           value="<?php echo e(substr((string) $values['end_time'], 0, 5)); ?>">

    <br><br>

    <label for="daily_appointment_limit">
        Appointment limit for this session (optional)
    </label>
    <br>
    <input type="number" id="daily_appointment_limit"
           name="daily_appointment_limit" min="1" max="1000"
           placeholder="Leave empty to use the doctor's default"
           value="<?php echo e($values['daily_appointment_limit']); ?>">

    <br><br>

    <strong>Breaks (optional)</strong>
    <br>
    <small>Each break must be inside the working hours.</small>
    <br>

    <?php foreach ($breakRows as $i => $row): ?>
        Break <?php echo $i + 1; ?>:
        <input type="time" name="break_start[]"
               value="<?php echo e(substr((string) $row[0], 0, 5)); ?>">
        to
        <input type="time" name="break_end[]"
               value="<?php echo e(substr((string) $row[1], 0, 5)); ?>">
        <br>
    <?php endforeach; ?>

    <br>

    <label>
        <input type="checkbox" name="is_active" value="1"
            <?php echo !empty($values['is_active']) ? 'checked' : ''; ?>>
        Active
    </label>

    <br><br>

    <button type="submit">
        <?php echo $isEdit ? 'Update Schedule' : 'Create Schedule'; ?>
    </button>

    <a href="<?php echo BASE_URL; ?>/modules/doctors/schedules/index.php?doctor_id=<?php echo (int) $values['doctor_id']; ?>">
        Cancel
    </a>

</form>
