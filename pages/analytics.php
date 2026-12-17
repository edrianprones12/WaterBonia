<?php
/**
 * WaterBonia - Analytics Page
 */
require_once __DIR__ . '/../includes/functions.php';

$page_title = 'Analytics';

$device = get_active_device();
$device_id = $device ? $device['id'] : null;

// Dispensing stats
$dispensing_total = $device_id ? db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ?", [$device_id]) : 0;
$dispensing_completed = $device_id ? db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ? AND status = 'completed'", [$device_id]) : 0;
$dispensing_avg_duration = $device_id
    ? db_fetch("SELECT AVG(pump_elapsed_ms) as avg_ms, AVG(configured_duration_ms) as configured_ms FROM dispensing_sessions WHERE device_id = ? AND pump_elapsed_ms IS NOT NULL", [$device_id])
    : null;
$timer_outcomes = $device_id
    ? db_fetch_all("SELECT status, COUNT(*) as cnt FROM dispensing_sessions WHERE device_id = ? AND configured_duration_ms IS NOT NULL GROUP BY status", [$device_id])
    : [];

// Container-type stats (v2)
$cups_count = $device_id
    ? db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ? AND container_type = 'cup'", [$device_id])
    : 0;
$tumblers_count = $device_id
    ? db_count("SELECT COUNT(*) FROM dispensing_sessions WHERE device_id = ? AND container_type = 'tumbler'", [$device_id])
    : 0;
$volume_stats = $device_id
    ? db_fetch("SELECT SUM(COALESCE(measured_amount_ml, amount_dispensed_ml)) as total_ml,
                       AVG(COALESCE(measured_amount_ml, amount_dispensed_ml)) as avg_ml
                  FROM dispensing_sessions
                 WHERE device_id = ? AND status = 'completed' AND configured_duration_ms IS NULL", [$device_id])
    : null;

// Historical reservoir data is retained separately from the timer controller.
$water_stats = $device_id
    ? db_fetch("SELECT AVG(water_level_percent) as avg_level, MIN(water_level_percent) as min_level, MAX(water_level_percent) as max_level FROM sensor_readings WHERE device_id = ? AND water_level_percent IS NOT NULL", [$device_id])
    : null;

// Alerts by severity
$alerts_by_severity = db_fetch_all("SELECT severity, COUNT(*) as cnt FROM alerts GROUP BY severity ORDER BY FIELD(severity, 'critical', 'warning', 'info')");

// Alerts by type
$alerts_by_type = db_fetch_all("SELECT alert_type, COUNT(*) as cnt FROM alerts GROUP BY alert_type ORDER BY cnt DESC LIMIT 8");

// Dispensing last 7 days
$dispensing_by_day = $device_id
    ? db_fetch_all("SELECT DATE(started_at) as day, COUNT(*) as cnt FROM dispensing_sessions WHERE device_id = ? AND started_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(started_at) ORDER BY day", [$device_id])
    : [];
$counts_by_day = array_column($dispensing_by_day, 'cnt', 'day');
$last_seven_days = [];
for ($offset = 6; $offset >= 0; $offset--) {
    $day = date('Y-m-d', strtotime("-{$offset} days"));
    $last_seven_days[date('M d', strtotime($day))] = (int)($counts_by_day[$day] ?? 0); // Show quiet days as zero.
}

// Device availability
$device_stats = db_fetch_all("SELECT CASE WHEN status='online' AND (last_heartbeat_at IS NULL OR last_heartbeat_at < DATE_SUB(NOW(),INTERVAL 30 SECOND) OR last_heartbeat_at > DATE_ADD(NOW(),INTERVAL 5 SECOND)) THEN 'offline' ELSE status END as status, COUNT(*) as cnt FROM devices GROUP BY 1");

include __DIR__ . '/../includes/header.php';
?>

<?php if (!$device): ?>
<div class="dev-notice"><span>⚠</span><span><strong>No Device Registered</strong> Analytics will be more meaningful once a device provides data.</span></div>
<?php endif; ?>

<div class="stats-grid mb-3">
    <div class="stat-card">
        <div class="stat-icon blue">📊</div>
        <div class="stat-content">
            <div class="stat-label">Total Dispensing Sessions</div>
            <div class="stat-value"><?= $dispensing_total ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">✅</div>
        <div class="stat-content">
            <div class="stat-label">Completed Sessions</div>
            <div class="stat-value"><?= $dispensing_completed ?></div>
            <div class="stat-sub"><?= $dispensing_total > 0 ? round($dispensing_completed / $dispensing_total * 100) . '% completion rate' : 'No data' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow">⏱</div>
        <div class="stat-content">
            <div class="stat-label">Avg. Reported Pump Time</div>
            <div class="stat-value"><?= $dispensing_avg_duration && $dispensing_avg_duration['avg_ms'] !== null ? timer_format_ms((int)round($dispensing_avg_duration['avg_ms'])) : '—' ?></div>
            <div class="stat-sub">Timer operations with device results</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">⏱</div>
        <div class="stat-content">
            <div class="stat-label">Avg. Configured Time</div>
            <div class="stat-value"><?= $dispensing_avg_duration && $dispensing_avg_duration['configured_ms'] !== null ? timer_format_ms((int)round($dispensing_avg_duration['configured_ms'])) : '—' ?></div>
            <div class="stat-sub">For the same reported timer operations</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow">☕</div>
        <div class="stat-content">
            <div class="stat-label">Cup Sessions</div>
            <div class="stat-value"><?= $cups_count ?></div>
            <div class="stat-sub">Current preset: <?= timer_duration_ms('cup') === null ? 'Disabled' : timer_format_ms(timer_duration_ms('cup')) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">🥤</div>
        <div class="stat-content">
            <div class="stat-label">Tumbler Sessions</div>
            <div class="stat-value"><?= $tumblers_count ?></div>
            <div class="stat-sub">Current preset: <?= timer_duration_ms('tumbler') === null ? 'Disabled' : timer_format_ms(timer_duration_ms('tumbler')) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">⚖</div>
        <div class="stat-content">
            <div class="stat-label">Historical Measured Volume</div>
            <div class="stat-value"><?= $volume_stats && $volume_stats['total_ml'] !== null ? number_format((float)$volume_stats['total_ml']) . ' mL' : '—' ?></div>
            <div class="stat-sub">Legacy measurements only; timer operations measure no volume</div>
        </div>
    </div>
</div>

<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header"><h3>Dispensing Activity (Last 7 Days)</h3></div>
        <div class="card-body">
            <div class="chart-container"><canvas id="dispensingChart" role="img" aria-label="Dispensing sessions per day: <?= sanitize(implode(', ', array_map(fn($d, $n) => "$d $n", array_keys($last_seven_days), $last_seven_days))) ?>"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Timer Operation Results</h3></div>
        <div class="card-body">
            <?php if (!$timer_outcomes): ?>
                <p class="text-muted">No timer operations recorded.</p>
            <?php else: ?>
                <?php foreach ($timer_outcomes as $outcome): ?>
                <div style="display:flex;justify-content:space-between;padding:0.5rem 0;border-bottom:1px solid var(--border-color)">
                    <span><?= status_badge($outcome['status']) ?></span><strong><?= (int)$outcome['cnt'] ?></strong>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <p class="text-sm text-muted mt-2">Completed means the device reported its timer elapsed. Interrupted and failed results remain separate.</p>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h3>Historical Reservoir Measurements</h3><a class="text-sm" href="<?= base_url('/pages/water-level.php') ?>">View history →</a></div>
    <div class="card-body">
        <p>Historical average: <strong><?= $water_stats && $water_stats['avg_level'] !== null ? round((float)$water_stats['avg_level'], 1) . '%' : '—' ?></strong></p>
        <p class="text-sm text-muted">The current hardware has no reservoir sensor. These retained readings do not describe the current water supply.</p>
    </div>
</div>

<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header"><h3>Alerts by Severity</h3></div>
        <div class="card-body">
            <?php if (empty($alerts_by_severity)): ?>
                <div class="empty-state" style="padding:1.5rem">
                    <div class="empty-title">No Alerts</div>
                    <div class="empty-desc">No alert data available yet.</div>
                </div>
            <?php else: ?>
                <?php foreach ($alerts_by_severity as $row): ?>
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0;border-bottom:1px solid var(--border-color)">
                        <div><?= status_badge($row['severity']) ?></div>
                        <div style="font-weight:600;font-size:1.1rem"><?= $row['cnt'] ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Alerts by Type</h3></div>
        <div class="card-body">
            <?php if (empty($alerts_by_type)): ?>
                <div class="empty-state" style="padding:1.5rem">
                    <div class="empty-title">No Alerts</div>
                    <div class="empty-desc">No alert data available yet.</div>
                </div>
            <?php else: ?>
                <?php foreach ($alerts_by_type as $row): ?>
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0;border-bottom:1px solid var(--border-color)">
                        <div class="text-sm"><?= sanitize(ucwords(str_replace('_', ' ', $row['alert_type']))) ?></div>
                        <div style="font-weight:600"><?= $row['cnt'] ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Device Availability</h3></div>
    <div class="card-body">
        <?php if (empty($device_stats)): ?>
            <div class="empty-state" style="padding:1.5rem">
                <div class="empty-title">No Devices</div>
            </div>
        <?php else: ?>
            <?php foreach ($device_stats as $row): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0;border-bottom:1px solid var(--border-color)">
                    <div><?= status_badge($row['status']) ?></div>
                    <div style="font-weight:600"><?= $row['cnt'] ?> device<?= $row['cnt'] > 1 ? 's' : '' ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Dispensing by day
    var dLabels = <?= json_encode(array_keys($last_seven_days)) ?>;
    var dData = <?= json_encode(array_values($last_seven_days)) ?>;
    WBChart.bar('dispensingChart', dLabels, dData, { color: '#1667b7' });

});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
