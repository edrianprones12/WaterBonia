<?php
/**
 * WaterBonia - Dispensing Page
 */
require_once __DIR__ . '/../includes/functions.php';

$page_title = 'Dispensing';
$device = get_active_device();

$live = get_live_dispenser_state($device);
$active_session = $live['active_session'];
$sessions = [];
$session_count = 0;
$container_detected = $live['container_detected'];
$pump_status = $live['pump_status'];
$pending_command = $live['pending_command'];
$elapsed_matches = $live['telemetry_valid'] && $pending_command
    && (int)($live['_reading']['active_command_id'] ?? 0) === (int)$pending_command['id'];

if ($device) {
    $session_count = db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ?", [$device['id']]);
    $sessions = db_fetch_all(
        "SELECT * FROM dispensing_sessions WHERE device_id = ? ORDER BY started_at DESC LIMIT 20",
        [$device['id']]
    );
}

include __DIR__ . '/../includes/header.php';
?>

<?php if (!$device): ?>
<div class="dev-notice"><span>⚠</span><span><strong>No Device Registered</strong> Dispensing data will appear once an ESP32 device begins reporting sessions.</span></div>
<?php endif; ?>

<div class="stats-grid mb-3">
    <div class="stat-card">
        <div class="stat-icon <?= $active_session ? 'green' : 'gray' ?>">🔄</div>
        <div class="stat-content">
            <div class="stat-label">Dispensing State</div>
            <div class="stat-value" style="font-size:1.1rem"><?= $active_session ? ($pump_status === true ? 'Dispensing' : 'Awaiting device result') : ($pending_command ? 'Request pending' : ($pump_status === null ? 'Unknown' : ($pump_status ? 'Pump reported ON' : 'Idle'))) ?></div>
            <div class="stat-sub"><?= $active_session ? 'Authorized operation; final result pending' : 'No authorized operation is active' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon <?= $container_detected ? 'blue' : 'gray' ?>">🥤</div>
        <div class="stat-content">
            <div class="stat-label">Container</div>
            <div class="stat-value" style="font-size:1.1rem"><?= $container_detected === null ? 'Unknown' : ($container_detected ? 'Detected' : 'Not Detected') ?></div>
            <div class="stat-sub"><?= $container_detected === null ? 'Fresh IR report required' : 'Device-reported presence' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">⏱</div>
        <div class="stat-content">
            <div class="stat-label">Configured Pump Time</div>
            <div class="stat-value" style="font-size:1.1rem"><?= timer_format_ms($active_session['configured_duration_ms'] ?? null) ?></div>
            <div class="stat-sub">Snapshot for the active operation</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon <?= $pump_status ? 'green' : 'gray' ?>">⚡</div>
        <div class="stat-content">
            <div class="stat-label">Pump Status</div>
            <div class="stat-value" style="font-size:1.1rem"><?= $pump_status === null ? 'Unknown' : ($pump_status ? 'ON' : 'OFF') ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">📊</div>
        <div class="stat-content">
            <div class="stat-label">Total Sessions</div>
            <div class="stat-value"><?= $session_count ?></div>
            <div class="stat-sub">all time</div>
        </div>
    </div>
</div>

<?php if ($active_session): ?>
<div class="card mb-3">
    <div class="card-header">
        <h3>Authorized Dispensing Operation</h3>
        <span class="badge badge-info">Result pending</span>
    </div>
    <div class="card-body">
        <table style="width:100%">
            <tr><td class="text-muted" style="width:35%">Session ID</td><td>#<?= $active_session['id'] ?></td></tr>
            <tr><td class="text-muted">Backend authorization time</td><td><?= format_datetime($active_session['started_at']) ?></td></tr>
            <tr><td class="text-muted">Container Type</td><td><?= ($active_session['container_type'] ?? null) ? sanitize(ucfirst($active_session['container_type'])) : '—' ?></td></tr>
            <tr><td class="text-muted">Current container presence</td><td><?= $container_detected === null ? 'Unknown' : ($container_detected ? 'Detected' : 'Not Detected') ?></td></tr>
            <tr><td class="text-muted">Configured time</td><td><?= timer_format_ms($active_session['configured_duration_ms'] ?? null) ?></td></tr>
            <tr><td class="text-muted">Reported pump time</td><td><?= timer_format_ms($elapsed_matches ? ($live['_reading']['pump_elapsed_ms'] ?? null) : null) ?></td></tr>
            <tr><td class="text-muted">Nominal target</td><td><?= ($active_session['target_amount_ml'] ?? null) !== null ? (int)$active_session['target_amount_ml'] . ' mL (not measured)' : '—' ?></td></tr>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Dispensing History</h3></div>
    <div class="card-body-np">
        <?php if (empty($sessions)): ?>
            <div class="empty-state">
                <div class="empty-icon">🔄</div>
                <div class="empty-title">No Dispensing Sessions</div>
                <div class="empty-desc">Sessions will appear here once the device begins dispensing operations.</div>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Authorized</th>
                            <th>Container</th>
                            <th>Configured time</th>
                            <th>Reported pump time</th>
                            <th>Nominal target</th>
                            <th>Historical measured volume</th>
                            <th>Stop Reason</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td>#<?= $s['id'] ?></td>
                            <td class="text-sm"><?= format_datetime($s['started_at']) ?></td>
                            <td><?= ($s['container_type'] ?? null) ? sanitize(ucfirst($s['container_type'])) : '—' ?></td>
                            <td><?= timer_format_ms($s['configured_duration_ms'] ?? null) ?></td>
                            <td><?= ($s['pump_elapsed_ms'] ?? null) !== null ? timer_format_ms($s['pump_elapsed_ms']) : (($s['duration_seconds'] ?? null) !== null ? (int)$s['duration_seconds'] . ' s (legacy)' : '—') ?></td>
                            <td><?= ($s['target_amount_ml'] ?? null) !== null ? (int)$s['target_amount_ml'] . ' mL' : '—' ?></td>
                            <td><?= ($s['measured_amount_ml'] ?? null) !== null
                                ? (int)$s['measured_amount_ml'] . ' mL'
                                : (($s['amount_dispensed_ml'] ?? null) !== null ? (int)$s['amount_dispensed_ml'] . ' mL' : '—') ?></td>
                            <td class="text-sm"><?= $s['stop_reason'] ? ucwords(str_replace('_', ' ', $s['stop_reason'])) : '—' ?></td>
                            <td><?= status_badge($s['status']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
