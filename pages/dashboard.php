<?php
/**
 * WaterBonia - ADMIN PORTAL / Dashboard (system management experience)
 *
 * Monitoring and operational overview only. The end-user dispensing
 * workflow (Choose → Place → Dispense → Complete) lives in the separate
 * Execution Portal: /pages/dispense.php
 */
require_once __DIR__ . '/../includes/functions.php';

$page_title = 'Dashboard';
$device = get_active_device();

// ── Flash message ──────────────────────────────────────
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ── Dispenser state (read-only monitoring) ─────────────
$live = get_live_dispenser_state($device);
$availability = dispenser_availability($device, $live);
$latest_reading = $live['_reading'];
$container_detected = $live['container_detected'];
$pump_status = $live['pump_status'];
$device_status = !$device ? null : ($device['status'] === 'online' && !$live['device_online'] ? 'offline' : $device['status']);

// Today's dispensing count
$today = date('Y-m-d');
$dispensing_today = $device
    ? db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ? AND status = 'completed' AND DATE(ended_at) = ?", [$device['id'], $today])
    : 0;

// Active alerts
$active_alerts = db_fetch_all("SELECT a.*, d.device_name FROM alerts a LEFT JOIN devices d ON a.device_id = d.id WHERE a.status = 'active' ORDER BY a.triggered_at DESC LIMIT 5");
$active_alert_count = active_alert_count();

// Recent activity
$recent_activity = db_fetch_all(
    "SELECT al.*, d.device_name FROM activity_logs al LEFT JOIN devices d ON al.device_id = d.id ORDER BY al.created_at DESC LIMIT 8"
);

// Recent dispensing sessions
$recent_sessions = $device
    ? db_fetch_all("SELECT * FROM dispensing_sessions WHERE device_id = ? ORDER BY started_at DESC LIMIT 5", [$device['id']])
    : [];

include __DIR__ . '/../includes/header.php';
?>



<?php if (!$device): ?>
<div class="dev-notice">
    <span>⚠</span>
    <span><strong>No Device Registered</strong> Register an ESP32 device in the Devices page to begin receiving live data.</span>
</div>
<?php elseif (!$latest_reading): ?>
<div class="dev-notice">
    <span>ℹ</span>
    <span><strong>No Sensor Data</strong> Device "<?= sanitize($device['device_name']) ?>" has not sent any sensor readings yet.</span>
</div>
<?php endif; ?>

<?php if ($flash): ?>
<div class="dev-notice" style="border-left-color:<?= $flash['ok'] ? '#22c55e' : '#ef4444' ?>">
    <span><?= $flash['ok'] ? '✓' : '✕' ?></span>
    <span><?= sanitize($flash['msg']) ?></span>
</div>
<?php endif; ?>

<!-- ══════════ System overview bar ══════════ -->
<div class="status-row mb-3">
    <div class="status-row-left">
        <span class="side-eyebrow">SYSTEM OVERVIEW</span>
        <span class="status-pill is-<?= sanitize($availability['tone']) ?>"
              id="status-pill" title="<?= sanitize($availability['hint']) ?>">
            <span class="pill-dot"></span>
            <span id="status-pill-label"><?= sanitize($availability['label']) ?></span>
        </span>
        <span class="text-sm text-muted">
            <?= $device ? sanitize($device['device_name']) . ' · last seen ' . time_ago($device['last_seen_at']) : 'No device registered' ?>
        </span>
    </div>
    <div class="status-row-right">
        <a class="btn btn-outline btn-portal" href="<?= base_url('/pages/dispense.php') ?>">Open Execution Portal</a>
        <a class="btn btn-outline btn-portal" href="<?= base_url('/pages/dispensing.php') ?>">Dispensing history</a>
    </div>
</div>

<!-- Summary Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon <?= $live['device_online'] ? 'green' : 'gray' ?>">
            <?= $live['device_online'] ? '🟢' : '⚫' ?>
        </div>
        <div class="stat-content">
            <div class="stat-label">System Status</div>
            <div class="stat-value" style="font-size:1.1rem">
                <?= $device_status ? sanitize(ucfirst($device_status)) : 'No Device' ?>
            </div>
            <div class="stat-sub"><?= $device ? sanitize($device['device_name']) : 'No device registered' ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon blue">💧</div>
        <div class="stat-content">
            <div class="stat-label">Dispensing Control</div>
            <div class="stat-value" style="font-size:1.1rem">Timer</div>
            <div class="stat-sub">Actual water volume is not measured</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon <?= $pump_status ? 'green' : 'gray' ?>">
            <?= $pump_status ? '⚡' : '⏻' ?>
        </div>
        <div class="stat-content">
            <div class="stat-label">Pump Status</div>
            <div class="stat-value" style="font-size:1.1rem"><?= $pump_status === null ? 'Unknown' : ($pump_status ? 'ON' : 'OFF') ?></div>
            <div class="stat-sub"><?= $pump_status === null ? 'Fresh device report required' : 'Device-reported relay state' ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon <?= $container_detected ? 'blue' : 'gray' ?>">🥤</div>
        <div class="stat-content">
            <div class="stat-label">Container</div>
            <div class="stat-value" style="font-size:1.1rem"><?= $container_detected === null ? 'Unknown' : ($container_detected ? 'Detected' : 'Not Detected') ?></div>
            <div class="stat-sub"><?= $container_detected === null ? 'Fresh IR report required' : 'Device-reported container presence' ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon blue">📊</div>
        <div class="stat-content">
            <div class="stat-label">Today's Dispensing</div>
            <div class="stat-value"><?= $dispensing_today ?></div>
            <div class="stat-sub">sessions completed today</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon <?= $active_alert_count > 0 ? 'red' : 'green' ?>">🔔</div>
        <div class="stat-content">
            <div class="stat-label">Active Alerts</div>
            <div class="stat-value"><?= $active_alert_count ?></div>
            <div class="stat-sub"><?= $active_alert_count > 0 ? 'Requires attention' : 'All clear' ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon gray">📡</div>
        <div class="stat-content">
            <div class="stat-label">Connected Devices</div>
            <div class="stat-value"><?= db_count("SELECT COUNT(*) FROM devices WHERE status = 'online' AND last_heartbeat_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND) AND last_heartbeat_at <= DATE_ADD(NOW(), INTERVAL 5 SECOND)") ?></div>
            <div class="stat-sub">of <?= db_count("SELECT COUNT(*) FROM devices") ?> registered</div>
        </div>
    </div>
</div>

<!-- Timer presets + Alerts -->
<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header">
            <h3>Configured Pump Times</h3>
            <a href="<?= base_url('/pages/settings.php') ?>" class="text-sm">Settings →</a>
        </div>
        <div class="card-body">
            <table style="width:100%">
                <?php foreach (timer_presets() as $type => $preset): ?>
                <tr><td><?= sanitize(ucfirst($type)) ?></td><td><?= (int)$preset['nominal_target_ml'] ?> mL</td><td><?= $preset['duration_ms'] === null ? 'Disabled' : timer_format_ms($preset['duration_ms']) ?></td></tr>
                <?php endforeach; ?>
            </table>
            <p class="text-sm text-muted mt-2">The ESP32 stops the pump locally when the configured time elapses or the container is removed. Reservoir level and dispensed volume are not measured.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Active Alerts</h3>
            <a href="<?= base_url('/pages/alerts.php') ?>" class="text-sm">View all →</a>
        </div>
        <div class="card-body-np">
            <?php if (empty($active_alerts)): ?>
                <div class="empty-state" style="padding:2rem">
                    <div class="empty-icon">✅</div>
                    <div class="empty-title">No Active Alerts</div>
                    <div class="empty-desc">All systems operating normally.</div>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Alert</th>
                                <th>Severity</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($active_alerts as $alert): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:500"><?= sanitize($alert['title']) ?></div>
                                    <div class="text-sm text-muted"><?= sanitize($alert['device_name'] ?? 'System') ?></div>
                                </td>
                                <td><?= status_badge($alert['severity']) ?></td>
                                <td class="text-sm text-muted"><?= time_ago($alert['triggered_at']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Activity + Device Info -->
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Recent Activity</h3>
            <a href="<?= base_url('/pages/activity-logs.php') ?>" class="text-sm">View all →</a>
        </div>
        <div class="card-body-np">
            <?php if (empty($recent_activity)): ?>
                <div class="empty-state" style="padding:2rem">
                    <div class="empty-icon">📋</div>
                    <div class="empty-title">No Activity Yet</div>
                    <div class="empty-desc">Activity will appear once the system is operational.</div>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Level</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_activity as $log): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:500"><?= sanitize(ucfirst(str_replace('_', ' ', $log['event_type']))) ?></div>
                                    <div class="text-sm text-muted"><?= sanitize(mb_strimwidth($log['message'], 0, 60, '…')) ?></div>
                                </td>
                                <td><?= event_level_badge($log['event_level']) ?></td>
                                <td class="text-sm text-muted"><?= time_ago($log['created_at']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Device Information</h3>
            <a href="<?= base_url('/pages/device-status.php') ?>" class="text-sm">Details →</a>
        </div>
        <div class="card-body">
            <?php if ($device): ?>
                <table style="width:100%">
                    <tr><td class="text-muted" style="width:40%">Device Name</td><td style="font-weight:500"><?= sanitize($device['device_name']) ?></td></tr>
                    <tr><td class="text-muted">Device Code</td><td><?= sanitize($device['device_code']) ?></td></tr>
                    <tr><td class="text-muted">ESP32 ID</td><td><?= sanitize($device['esp32_identifier']) ?></td></tr>
                    <tr><td class="text-muted">Status</td><td><?= status_badge($device_status) ?></td></tr>
                    <tr><td class="text-muted">Firmware</td><td><?= sanitize($device['firmware_version'] ?: 'Unknown') ?></td></tr>
                    <tr><td class="text-muted">Last Seen</td><td><?= time_ago($device['last_seen_at']) ?></td></tr>
                </table>
            <?php else: ?>
                <div class="empty-state" style="padding:1.5rem">
                    <div class="empty-icon">📡</div>
                    <div class="empty-title">No Device Registered</div>
                    <div class="empty-desc">Register an ESP32 device to begin monitoring.</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Dispensing Sessions -->
<?php if (!empty($recent_sessions)): ?>
<div class="card mt-2">
    <div class="card-header">
        <h3>Recent Dispensing Sessions</h3>
        <a href="<?= base_url('/pages/dispensing.php') ?>" class="text-sm">View all →</a>
    </div>
    <div class="card-body-np">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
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
                    <?php foreach ($recent_sessions as $s): ?>
                    <tr>
                        <td class="text-sm"><?= format_datetime($s['started_at']) ?></td>
                        <td><?= ($s['container_type'] ?? null) ? sanitize(ucfirst($s['container_type'])) : '—' ?></td>
                        <td><?= timer_format_ms($s['configured_duration_ms'] ?? null) ?></td>
                        <td><?= ($s['pump_elapsed_ms'] ?? null) !== null ? timer_format_ms($s['pump_elapsed_ms']) : (($s['duration_seconds'] ?? null) !== null ? (int)$s['duration_seconds'] . ' s (legacy)' : '—') ?></td>
                        <td><?= ($s['target_amount_ml'] ?? null) !== null ? (int)$s['target_amount_ml'] . ' mL' : '—' ?></td>
                        <td><?= (($s['measured_amount_ml'] ?? null)) !== null
                            ? (int)$s['measured_amount_ml'] . ' mL'
                            : (($s['amount_dispensed_ml'] ?? null) !== null ? (int)$s['amount_dispensed_ml'] . ' mL' : '—') ?></td>
                        <td class="text-sm"><?= $s['stop_reason'] ? ucwords(str_replace('_', ' ', $s['stop_reason'])) : '—' ?></td>
                        <td><?= status_badge($s['status']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
