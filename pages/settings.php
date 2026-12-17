<?php
/** Settings for the installed timer controller. Historical keys stay in SQL. */
require_once __DIR__ . '/../includes/functions.php';
require_valid_csrf();
$page_title = 'Settings';
$success = '';
$error = '';
$setting_options = [
    'portal_device_id' => ['label' => 'Assigned dispenser', 'help' => 'Choose the real dispenser used by the Execution Portal. Unassigned disables new requests.', 'min' => 0],
    'container_cup_target_ml' => ['label' => 'Cup amount (mL)', 'help' => 'Water to dispense for a Cup. Pump time follows automatically. Set 0 to disable Cup dispensing.', 'min' => 0, 'max' => 2000],
    'container_tumbler_target_ml' => ['label' => 'Tumbler amount (mL)', 'help' => 'Water to dispense for a Tumbler. Pump time follows automatically. Set 0 to disable Tumbler dispensing.', 'min' => 0, 'max' => 2000],
    'system_name' => ['label' => 'System name', 'help' => 'Stored name for this installation; up to 100 characters.', 'text' => true],
];
if (is_post() && ($_POST['form_action'] ?? '') === 'calibrate_pump') {
    $ml = portal_integer($_POST['calibration_ml'] ?? null);
    $seconds = portal_integer($_POST['calibration_seconds'] ?? null);
    if ($ml === null || $ml < 1 || $ml > 2000 || $seconds === null || $seconds < 1 || $seconds > 30) {
        $error = 'Enter the measured water (1 to 2000 mL) and the pump time (1 to 30 seconds) as whole numbers.';
    } else {
        $save = db()->prepare("INSERT INTO system_settings (setting_key,setting_value,value_type,description) VALUES (?,?,'integer',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=NULL");
        db()->beginTransaction();
        $save->execute(['pump_calibration_ml', (string)$ml, 'Water measured during the pump test run (mL)']);
        $save->execute(['pump_calibration_seconds', (string)$seconds, 'Pump time of the test run (seconds)']);
        log_event(null, null, 'configuration_changed', 'info', "Pump calibration changed: {$ml} mL in {$seconds} s");
        db()->commit();
        $success = 'Pump calibration saved. Cup and Tumbler times were recalculated.';
    }
} elseif (is_post()) {
    $setting_key = $_POST['setting_key'] ?? null;
    $setting_value = $_POST['setting_value'] ?? null;
    if (!is_string($setting_key) || !isset($setting_options[$setting_key])) {
        $error = 'This setting is not editable for the timer controller.';
    } elseif (!is_string($setting_value)) {
        $error = 'Enter a valid setting value.';
    } elseif ($setting_key === 'system_name') {
        $setting_value = trim($setting_value);
        if ($setting_value === '' || mb_strlen($setting_value) > 100) $error = 'System name must contain 1 to 100 characters.';
    } else {
        $number = portal_integer($setting_value);
        $option = $setting_options[$setting_key];
        if ($number === null || $number < $option['min'] || (isset($option['max']) && $number > $option['max'])) {
            $error = $setting_key === 'portal_device_id' ? 'Choose a registered dispenser or Unassigned.'
                : 'Amounts must be whole numbers from 0 to 2000 mL; 0 disables dispensing.';
        } elseif ($setting_key === 'portal_device_id' && $number !== 0 && !db_fetch('SELECT id FROM devices WHERE id = ?', [$number])) {
            $error = 'Choose a registered dispenser or Unassigned.';
        } elseif (str_ends_with($setting_key, '_target_ml') && $number > 0 && ($calibration = pump_calibration()) !== null
            && !timer_valid_duration(pump_time_for_ml($number, $calibration))) {
            [$min_ml, $max_ml] = pump_ml_range($calibration);
            $error = "{$number} mL needs " . timer_format_ms(pump_time_for_ml($number, $calibration)) . " of pump time, but the limit is 1 to 30 s. Choose {$min_ml} to {$max_ml} mL.";
        } else {
            $setting_value = (string)$number;
        }
    }
    if ($error === '') {
        $old_value = get_setting($setting_key);
        db_update('system_settings', ['setting_value' => $setting_value, 'updated_by' => null], 'setting_key = ?', [$setting_key]);
        log_event(null, null, 'configuration_changed', 'info', "Setting changed: {$setting_key} from '{$old_value}' to '{$setting_value}'");
        $success = 'Setting updated successfully.';
    }
}
$all_settings = db_fetch_all("SELECT ss.*, u.username as updated_by_name FROM system_settings ss LEFT JOIN users u ON ss.updated_by = u.id ORDER BY ss.id");
$settings = array_filter($all_settings, fn($setting) => isset($setting_options[$setting['setting_key']]));
$calibration = pump_calibration();
$presets = timer_presets();
$devices = db_fetch_all('SELECT id, device_name, device_code FROM devices ORDER BY device_name, id');
include __DIR__ . '/../includes/header.php';
?>
<?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= sanitize($error) ?></div><?php endif; ?>
<div class="dev-notice mb-3"><span>⏱</span><span>Set the amount in mL and the pump time is calculated for you. The amount is an estimate based on your pump calibration; no sensor measures the water. A request already in progress keeps its original time.</span></div>
<div class="card mb-3">
    <div class="card-header"><h3>Pump Calibration</h3><span class="text-sm text-muted"><?= $calibration ? 'Flow: ' . rtrim(rtrim(number_format($calibration['ml'] / $calibration['seconds'], 2), '0'), '.') . ' mL per second' : 'Not calibrated' ?></span></div>
    <div class="card-body">
        <p class="text-sm" style="margin-bottom:0.75rem">Run one full dispense into a measuring cup. Enter how long the pump ran and how much water came out.</p>
        <form method="POST" action="<?= base_url('/pages/settings.php') ?>" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end">
            <?= csrf_field() ?>
            <input type="hidden" name="form_action" value="calibrate_pump">
            <div class="form-group" style="margin:0"><label for="calibration_seconds">Pump ran for (seconds)</label><input type="number" id="calibration_seconds" name="calibration_seconds" class="form-control" min="1" max="30" step="1" required value="<?= $calibration['seconds'] ?? '' ?>"></div>
            <div class="form-group" style="margin:0"><label for="calibration_ml">Water measured (mL)</label><input type="number" id="calibration_ml" name="calibration_ml" class="form-control" min="1" max="2000" step="1" required value="<?= $calibration['ml'] ?? '' ?>"></div>
            <button type="submit" class="btn btn-primary">Save calibration</button>
        </form>
        <?php if ($calibration): [$min_ml, $max_ml] = pump_ml_range($calibration); ?>
        <p class="text-sm text-muted mt-2">At this flow, one dispense can be <?= $min_ml ?> to <?= $max_ml ?> mL because the pump may run 1 to 30 seconds.</p>
        <?php foreach ($presets as $type => $preset): if ($preset['duration_ms'] === null && $preset['nominal_target_ml'] > 0): ?>
        <div class="alert alert-danger" style="margin:0.5rem 0 0"><?= ucfirst($type) ?> is disabled: <?= (int)$preset['nominal_target_ml'] ?> mL needs <?= timer_format_ms(pump_time_for_ml($preset['nominal_target_ml'], $calibration)) ?>. Choose <?= $min_ml ?> to <?= $max_ml ?> mL below.</div>
        <?php endif; endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<div class="card">
    <div class="card-header"><h3>Dispensing Settings</h3></div>
    <div class="card-body-np">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Setting</th><th>Value</th><th>Description</th><th>Last Updated</th><th>By</th></tr></thead>
                <tbody>
                    <?php foreach ($settings as $s): $option = $setting_options[$s['setting_key']]; ?>
                    <tr>
                        <td style="font-weight:500"><?= sanitize($option['label']) ?></td>
                        <td>
                            <form method="POST" action="<?= base_url('/pages/settings.php') ?>" style="display:flex;gap:0.4rem;align-items:end">
                                <?= csrf_field() ?>
                                <input type="hidden" name="setting_key" value="<?= sanitize($s['setting_key']) ?>">
                                <?php if ($s['setting_key'] === 'portal_device_id'): ?>
                                    <select name="setting_value" class="form-control" aria-label="Assigned dispenser" style="min-width:180px">
                                        <option value="0" <?= (int)$s['setting_value'] === 0 ? 'selected' : '' ?>>Unassigned</option>
                                        <?php foreach ($devices as $device): ?>
                                        <option value="<?= (int)$device['id'] ?>" <?= (int)$s['setting_value'] === (int)$device['id'] ? 'selected' : '' ?>><?= sanitize($device['device_name'] ?: $device['device_code']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php elseif (!empty($option['text'])): ?>
                                    <input type="text" name="setting_value" class="form-control" value="<?= sanitize($s['setting_value']) ?>" maxlength="100" required aria-label="<?= sanitize($option['label']) ?>" style="width:180px">
                                <?php else: ?>
                                    <input type="number" name="setting_value" class="form-control" value="<?= sanitize($s['setting_value']) ?>" min="<?= $option['min'] ?>" max="<?= $option['max'] ?>" step="1" required aria-label="<?= sanitize($option['label']) ?>" style="width:100px">
                                <?php endif; ?>
                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                            </form>
                            <?php if (str_ends_with($s['setting_key'], '_target_ml')): $time = $presets[$s['setting_key'] === 'container_cup_target_ml' ? 'cup' : 'tumbler']['duration_ms']; ?>
                            <div class="text-sm" data-pump-time style="margin-top:0.35rem">Pump time: <strong><?= $time === null ? 'Disabled' : timer_format_ms($time) ?></strong></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-sm text-muted"><?= sanitize($option['help']) ?></td>
                        <td class="text-sm"><?= format_datetime($s['updated_at']) ?></td>
                        <td class="text-sm"><?= $s['updated_by_name'] ? sanitize($s['updated_by_name']) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php if ($calibration): ?>
<script>
// Preview only. The server calculates and validates the saved time.
document.querySelectorAll('[data-pump-time]').forEach(function (line) {
    var input = line.parentElement.querySelector('input[name="setting_value"]'), out = line.querySelector('strong');
    input.addEventListener('input', function () {
        var ms = Math.round(Number(input.value) * <?= $calibration['seconds'] ?> * 1000 / <?= $calibration['ml'] ?>);
        out.textContent = !Number(input.value) ? 'Disabled' : ms / 1000 + ' s' + (ms < 1000 || ms > 30000 ? ' (limit is 1 to 30 s)' : '') + ' (not saved yet)';
    });
});
</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
