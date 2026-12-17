<?php
/** WaterBonia execution portal: public, kiosk-facing dispensing flow. */
require_once __DIR__ . '/../includes/functions.php';

// A backend outage must leave the public portal unavailable, without exposing
// connection errors or presenting fallback hardware readings.
set_exception_handler(function (Throwable $error): void {
    http_response_code(503);
    $page_title = 'Water Dispensing System';
    $availability = ['tone' => 'warning', 'label' => 'SYSTEM UNAVAILABLE', 'hint' => 'Dispenser state is temporarily unavailable.'];
    include __DIR__ . '/../includes/portal-header.php';
    echo '<div class="execution-notice is-error">Dispenser state is temporarily unavailable. Dispensing is blocked. Please try again later.</div>';
    usort($portal_navigation_items, fn(array $a, array $b): int => ($a['anchor'] === 'activity-logs') <=> ($b['anchor'] === 'activity-logs'));
    foreach ($portal_navigation_items as $item) {
        echo '<section class="portal-section portal-content-card" id="' . $item['anchor'] . '" data-portal-section="' . $item['anchor'] . '" data-portal-title="' . sanitize($item['label']) . '" tabindex="-1"' . ($item['anchor'] === 'dispense-workflow' ? '' : ' hidden') . '><div class="portal-view-heading"><h1>' . sanitize($item['label']) . '</h1><p>' . ($item['anchor'] === 'activity-logs' ? 'Activity records are temporarily unavailable.' : 'This section is temporarily unavailable. Please try again later.') . '</p></div></section>';
    }
    include __DIR__ . '/../includes/portal-footer.php';
});

if (is_post() && !verify_csrf()) {
    http_response_code(403);
    exit('Invalid CSRF token. Reload the portal and try again.');
}
$device = get_active_device();
$actor_id = null;
if (is_post() && isset($_POST['action'])) {
    if ($_POST['action'] === 'request_dispense') {
        $ctype = is_string($_POST['container_type'] ?? null) ? $_POST['container_type'] : '';
        $request_key = $_POST['request_id'] ?? null;
        [$ok, $msg, $command_id] = request_dispense((int)($device['id'] ?? 0), $ctype, $actor_id, null, is_string($request_key) ? $request_key : null);
        if ($ok) $_SESSION['portal_command_id'] = $command_id;
        $_SESSION['flash'] = ['ok' => $ok, 'msg' => $msg];
        redirect('/pages/dispense.php');
    }
    if ($_POST['action'] === 'cancel_command' && portal_integer($_POST['command_id'] ?? null)
        && portal_integer($_POST['command_id']) === portal_integer($_SESSION['portal_command_id'] ?? null)) {
        $cmd = db_fetch("SELECT * FROM device_commands WHERE id = ? AND status = 'pending'", [portal_integer($_POST['command_id'])]);
        $_SESSION['flash'] = ['ok' => !!($cmd && $device && $cmd['device_id'] == $device['id']), 'msg' => 'Command no longer pending.'];
        if ($cmd && $device && $cmd['device_id'] == $device['id']) {
            $cancelled = db_update('device_commands', ['status' => 'cancelled', 'completed_at' => date('Y-m-d H:i:s')], "id = ? AND device_id = ? AND status = 'pending'", [$cmd['id'], $device['id']]);
            $_SESSION['flash'] = ['ok' => $cancelled === 1, 'msg' => $cancelled === 1 ? 'Dispensing request cancelled.' : 'Command no longer pending.'];
            if ($cancelled === 1) log_event((int) $device['id'], $actor_id, 'dispensing_request_cancelled', 'info', 'The user cancelled a pending dispensing request.');
        }
        redirect('/pages/dispense.php');
    }
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$live = get_live_dispenser_state($device);
$target_cup = container_target_ml('cup'); $target_tumbler = container_target_ml('tumbler');
$selected_thresholds = ['cup'=>$target_cup,'tumbler'=>$target_tumbler];
$presets = timer_presets();
$activities = portal_activity_records($device ? (int) $device['id'] : null);
$availability = dispenser_availability($device, $live);
$led_state = dispenser_led($device, $live);
$page_title = 'Water Dispensing System';
include __DIR__ . '/../includes/portal-header.php';
?>
<div class="execution-page">
    <noscript><div class="execution-notice">Enable JavaScript to use the dispensing controls and live activity display.</div></noscript>
    <?php if (!$device): ?><div class="execution-notice">No dispenser is assigned in Settings. Real dispensing is unavailable.</div><?php endif; ?>
    <?php if ($flash): ?><div class="execution-notice <?= $flash['ok'] ? 'is-success' : 'is-error' ?>"><?= sanitize($flash['msg']) ?></div><?php endif; ?>
    <section class="portal-section" id="dispense-workflow" data-portal-section="dispense-workflow" data-portal-title="Dispense Water" aria-label="Dispense Water" tabindex="-1">
    <nav class="execution-stepper" id="dispense-steps" aria-label="Dispensing progress">
        <div class="dispense-step" data-step="1"><span class="step-num">1</span><span class="step-label">Choose</span></div><span class="step-connector" data-step="2"></span>
        <div class="dispense-step" data-step="2"><span class="step-num">2</span><span class="step-label">Place</span></div><span class="step-connector" data-step="3"></span>
        <div class="dispense-step" data-step="3"><span class="step-num">3</span><span class="step-label">Dispense</span></div><span class="step-connector" data-step="4"></span>
        <div class="dispense-step" data-step="4" id="final-step"><span class="step-num">4</span><span class="step-label" id="final-step-label">Complete</span></div>
    </nav>
        <section class="execution-primary" aria-live="polite">
            <section class="dispense-panel" data-panel="1">
                <span class="execution-kicker">STEP 1 — CHOOSE</span><h1>What would you like to fill?</h1><p class="execution-lede">Choose Cup or Tumbler. The pump runs just long enough for the amount shown.</p>
                <div class="container-options" role="radiogroup" aria-label="Container type">
                    <label class="execution-container-card container-card" data-container="cup"><input type="radio" name="container_type" value="cup" class="sr-only"><span class="container-art" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3"><path d="M14 17h31v30a9 9 0 0 1-9 9H23a9 9 0 0 1-9-9V17Z"/><path d="M45 24h4a8 8 0 0 1 0 16h-4"/><path d="M11 17h37"/></svg></span><span class="container-name">Cup</span><strong class="container-volume" id="cup-target-volume"><?= $selected_thresholds['cup'] !== null ? (int) $selected_thresholds['cup'] . ' mL' : 'Not configured' ?></strong><span class="container-help" id="cup-preset-duration"><?= $presets['cup']['duration_ms'] !== null ? timer_format_ms($presets['cup']['duration_ms']) . ' pump time' : 'Disabled' ?></span><span class="card-check">✓</span></label>
                    <label class="execution-container-card container-card" data-container="tumbler"><input type="radio" name="container_type" value="tumbler" class="sr-only"><span class="container-art" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3"><path d="M18 11h28l-3 44a7 7 0 0 1-7 6H28a7 7 0 0 1-7-6l-3-44Z"/><path d="M17 18h30"/><path d="M23 29h18"/></svg></span><span class="container-name">Tumbler</span><strong class="container-volume" id="tumbler-target-volume"><?= $selected_thresholds['tumbler'] !== null ? (int) $selected_thresholds['tumbler'] . ' mL' : 'Not configured' ?></strong><span class="container-help" id="tumbler-preset-duration"><?= $presets['tumbler']['duration_ms'] !== null ? timer_format_ms($presets['tumbler']['duration_ms']) . ' pump time' : 'Disabled' ?></span><span class="card-check">✓</span></label>
                </div><p class="execution-footnote">Amounts are estimated from pump time. No sensor measures the water.</p>
            </section>
            <section class="dispense-panel" data-panel="2" hidden>
                <span class="execution-kicker">STEP 2 — PLACE</span><h1 id="place-heading">Place your container</h1><p class="execution-lede" id="place-description">Place your selected cup on the dispenser platform.</p>
                <div class="execution-state-grid" id="place-indicator"><article class="execution-info-tile"><span class="tile-label">SELECTED CONTAINER</span><strong><span class="check-mark">✓</span> <span id="place-container-name">Cup</span></strong><span id="place-container-target">Target: <?= $target_cup ?> mL</span></article><article class="execution-info-tile sensor-tile"><span class="tile-label">CONTAINER STATUS</span><strong><span class="status-dot"></span> <span id="container-sensor-status">Waiting for container</span></strong><span>Presence sensor on dispenser platform</span></article></div>
                <div class="execution-threshold"><p><strong id="timer-preset">Waiting for the configured pump time.</strong></p><p>The amount is estimated from the pump calibration in Settings.</p></div>
                <p class="dispense-hint" id="dispense-hint">Place a container to continue.</p><div class="execution-place-actions"><button type="button" class="execution-dispense-button" id="dispense-btn" disabled>DISPENSE WATER</button>
                <button type="button" class="execution-change-container" id="change-container-btn">Change container</button></div>
            </section>
            <section class="dispense-panel" data-panel="3" hidden>
                <span class="execution-kicker">STEP 3 — DISPENSE</span><h1 id="operation-heading">Dispensing request</h1><p class="execution-lede" id="dispense-description">The ESP32 controls the pump using a calibrated timer. Volume is not measured.</p>
                <div class="execution-state-grid compact"><article class="execution-info-tile"><span class="tile-label">SELECTED CONTAINER</span><strong id="dispense-container">Cup</strong><span id="dispense-target-label">Target: <?= $target_cup ?> mL</span></article><article class="execution-info-tile sensor-tile"><span class="tile-label">CONTAINER STATUS</span><strong id="dispense-sensor-indicator"><span class="status-dot"></span> <span id="dispense-sensor-status">Container status unavailable</span></strong><span id="dispense-sensor-note">Waiting for valid device status</span></article></div>
                <div class="execution-progress-card" id="dispense-progress"><div><span class="tile-label">ESTIMATED WATER</span><strong class="current-volume"><span id="estimated-value">—</span> mL <small>/ <span id="estimated-target">—</span> mL</small></strong><span class="progress-time">Pump time: <span id="measured-value">—</span> s of <span id="target-value">—</span> s</span></div><strong class="progress-percent" id="progress-percent">Unknown</strong><div class="progress-bar"><span class="progress-fill" id="progress-fill" style="width:0%"></span></div></div>
                <div class="execution-summary"><div><span>CONTAINER</span><strong id="ro-container">—</strong></div><div><span>CONFIGURED TIME</span><strong id="ro-target">— s</strong></div><div><span>PUMP</span><strong id="ro-pump">UNKNOWN</strong></div><div><span>CONTROLLER</span><strong id="ro-system">UNKNOWN</strong></div></div><p class="dispensing-status" id="dispensing-status">WAITING FOR DEVICE CONFIRMATION...</p>
            </section>
            <section class="dispense-panel" data-panel="4" hidden><div class="execution-complete-card" id="complete-readout"><span class="complete-icon" id="complete-icon">✓</span><span class="execution-kicker" id="complete-title">OPERATION RESULT</span><h1 id="complete-heading">Waiting for device confirmation.</h1><p class="execution-lede" id="complete-detail">Waiting for the device result. Volume is not measured.</p><div class="execution-summary completion"><div><span>CONTAINER</span><strong id="co-container">Cup</strong></div><div><span>CONFIGURED TIME</span><strong id="co-target">— s</strong></div><div><span>ESTIMATED WATER</span><strong id="co-estimate">—</strong></div><div><span>REPORTED PUMP TIME</span><strong id="co-measured">— s</strong></div><div><span>PUMP</span><strong id="co-pump">UNKNOWN</strong></div><div><span>STOP REASON</span><strong id="co-reason">NOT REPORTED</strong></div></div><p class="complete-note" id="complete-note" hidden>The device reported that its configured timer elapsed.</p><div class="complete-buttons"><button type="button" class="btn btn-outline" id="done-btn">DONE</button><button type="button" class="btn btn-primary" id="restart-btn">DISPENSE AGAIN</button></div></div></section>
            <?php if ($live['pending_command'] && (int) $live['pending_command']['id'] === (int) ($_SESSION['portal_command_id'] ?? 0)): ?><form method="POST" class="execution-cancel"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_command"><input type="hidden" name="command_id" value="<?= (int) $live['pending_command']['id'] ?>"><button type="submit" class="btn btn-outline">Cancel pending request</button></form><?php endif; ?>
        </section>
    </section>
    <section class="portal-section portal-content-card" id="container-settings" data-portal-section="container-settings" data-portal-title="Container Settings" aria-labelledby="container-settings-heading" tabindex="-1" hidden>
        <div class="portal-view-heading"><span class="side-eyebrow">TIMED PRESETS</span><h1 id="container-settings-heading">Container Settings</h1><p>Review the amount and pump time for each container.</p></div>
        <div class="portal-info-grid">
            <?php foreach (['cup' => ['Cup', $target_cup], 'tumbler' => ['Tumbler', $target_tumbler]] as $type => [$name, $target]): ?>
            <article class="portal-info-card"><h2><?= $name ?></h2><dl><div><dt>Configured pump time</dt><dd id="water-<?= $type ?>-threshold"><?= $presets[$type]['duration_ms'] !== null ? timer_format_ms($presets[$type]['duration_ms']) : 'Disabled — calibration required' ?></dd></div><div><dt>Amount</dt><dd><?= (int)$target ?> mL (estimated)</dd></div></dl></article>
            <?php endforeach; ?>
        </div>
        <p class="portal-view-note"><a href="<?= base_url('/pages/settings.php') ?>">Open Settings</a> to change the amounts. Pump time is calculated automatically.</p>
        <a class="btn btn-outline portal-return-link" href="<?= base_url('/pages/dispense.php#dispense-workflow') ?>" data-portal-link="dispense-workflow" aria-controls="dispense-workflow">Return to dispensing</a>
    </section>
    <section class="portal-section execution-device-card" id="led-card" data-portal-section="led-card" data-portal-title="Device Status" aria-labelledby="device-status-heading" tabindex="-1" hidden>
        <div class="portal-view-heading"><span class="side-eyebrow">PHYSICAL DEVICE STATUS</span><h1 id="device-status-heading">Device Status</h1><p>Actual device connection, container detection, and reported pump state.</p></div>
        <div class="portal-device-layout">
        <div class="portal-status-grid" aria-live="polite"><article class="execution-info-tile"><span class="tile-label">CONNECTION</span><strong id="device-status-connection">UNKNOWN</strong></article><article class="execution-info-tile"><span class="tile-label">CONTAINER SENSOR</span><strong id="device-status-container">UNKNOWN</strong></article><article class="execution-info-tile"><span class="tile-label">PUMP</span><strong id="device-status-pump">UNKNOWN</strong></article></div>
        <div class="portal-led-feedback"><h2>Controller readiness</h2><strong class="led-label" id="device-status-controller">UNKNOWN</strong><p class="side-desc" id="controller-note">Waiting for a fresh controller report.</p></div>
        </div>
    </section>
    <section class="portal-section execution-safety-card" id="safety-sequence" data-portal-section="safety-sequence" data-portal-title="Safety Sequence" aria-labelledby="safety-heading" tabindex="-1" hidden>
        <div class="portal-view-heading"><span class="side-eyebrow">SAFE DISPENSING</span><h1 id="safety-heading">Safety Sequence</h1><p>Follow these steps each time you fill a container.</p></div>
        <ol><li><strong>Choose your timed preset</strong><span>Choose Cup or Tumbler and review its configured pump time.</span></li><li><strong>Detect container</strong><span>Place the container on the platform and wait for the presence sensor.</span></li><li><strong>Start dispensing</strong><span>Wait for the controller to be ready, then press Dispense Water.</span></li><li><strong>Timed dispensing</strong><span>Keep the container in place. The ESP32 enforces pump runtime locally; water volume is not measured.</span></li><li><strong>Wait for device-confirmed completion</strong><span>Wait for the completion message before removing the container.</span></li></ol>
        <p class="portal-view-note">Removing the container or a device, sensor, or timeout error interrupts the fill. Check the status before trying again.</p>
        <a class="btn btn-outline portal-return-link" href="<?= base_url('/pages/dispense.php#dispense-workflow') ?>" data-portal-link="dispense-workflow" aria-controls="dispense-workflow">Return to dispensing</a>
    </section>

    <section class="portal-section execution-activity" id="activity-logs" data-portal-section="activity-logs" data-portal-title="Activity Logs" aria-labelledby="activity-heading" tabindex="-1" hidden>
        <div class="activity-header"><div><span class="side-eyebrow">ACTIVITY LOGS</span><h1 id="activity-heading">Recent WaterBonia activity</h1><p id="activity-log-label">Device activity — recorded by the server.</p></div></div>
        <div class="activity-table-wrap"><table class="execution-activity-table"><thead><tr><th scope="col">Date &amp; time</th><th scope="col">Activity</th><th scope="col">Details</th><th scope="col">Status</th></tr></thead><tbody id="activity-log-body">
        <?php foreach (array_slice($activities, 0, 10) as $entry): $tone = match ($entry['status']) { 'Completed' => 'is-success', 'Interrupted', 'Blocked', 'Error' => 'is-danger', 'Warning', 'Cancelled' => 'is-warning', 'Pending' => 'is-info', default => 'is-neutral' }; ?>
            <tr><td data-label="Date &amp; time"><?php if ($entry['date_time'] !== 'Date & time unavailable'): ?><time datetime="<?= sanitize(str_replace(' ', 'T', $entry['created_at'])) ?>"><?= sanitize($entry['date_time']) ?></time><?php else: ?>Date &amp; time unavailable<?php endif; ?></td><td data-label="Activity"><?= sanitize($entry['event']) ?></td><td data-label="Details"><?= sanitize($entry['details']) ?></td><td data-label="Status"><span class="activity-status <?= $tone ?>"><?= sanitize($entry['status']) ?></span></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p class="activity-empty" id="activity-empty"<?= $activities ? ' hidden' : '' ?>>No activity has been recorded yet.</p>
        <button type="button" class="execution-change-container" id="view-more-activity" hidden>View More</button>
    </section>
</div>
<script>window.WaterBoniaDispenser=<?= json_encode([
    'statusUrl' => base_url('/pages/dispenser-status.php'), 'csrfToken' => csrf_token(),
    'targets' => ['cup' => $target_cup, 'tumbler' => $target_tumbler],
    'availability' => $availability, 'led' => $led_state,
    'initialActivities' => $activities, 'presets' => timer_presets(),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php $controller = 'timer-dispenser.js'; ?>
<script src="<?= base_url('/assets/js/' . $controller . '?v=' . filemtime(__DIR__ . '/../assets/js/' . $controller)) ?>"></script>
<?php include __DIR__ . '/../includes/portal-footer.php'; ?>
