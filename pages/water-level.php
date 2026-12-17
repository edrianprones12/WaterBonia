<?php
/** Retained reservoir measurements from earlier hardware. */
require_once __DIR__ . '/../includes/functions.php';

$page_title = 'Historical Water Levels';
$device = get_active_device();
$readings = $device ? db_fetch_all(
    'SELECT water_level_percent, recorded_at FROM sensor_readings WHERE device_id = ? AND water_level_percent IS NOT NULL ORDER BY recorded_at DESC,id DESC LIMIT 20',
    [$device['id']]
) : [];
$latest = $readings[0] ?? null;
$trend = array_reverse($readings);

include __DIR__ . '/../includes/header.php';
?>

<div class="dev-notice"><span>ℹ</span><span><strong>Historical measurements only.</strong> The timer controller has no reservoir sensor. These retained readings do not show the current water level or whether the reservoir needs refilling.</span></div>

<div class="stats-grid mb-3">
    <div class="stat-card">
        <div class="stat-icon blue">💧</div>
        <div class="stat-content">
            <div class="stat-label">Last Historical Level</div>
            <div class="stat-value"><?= $latest ? sanitize((string)$latest['water_level_percent']) . '%' : '—' ?></div>
            <div class="stat-sub">Earlier hardware measurement</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gray">🕐</div>
        <div class="stat-content">
            <div class="stat-label">Historical Sample Time</div>
            <div class="stat-value" style="font-size:1rem"><?= format_datetime($latest['recorded_at'] ?? null) ?></div>
            <div class="stat-sub">No live reservoir measurement</div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h3>Historical Water-Level Trend</h3></div>
    <div class="card-body">
        <?php if ($trend): ?>
        <div class="chart-container"><canvas id="waterTrendChart"></canvas></div>
        <?php else: ?>
        <div class="empty-state"><div class="empty-title">No Historical Reservoir Measurements</div><div class="empty-desc">Timer telemetry reports container presence and pump state without water-level measurements.</div></div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Retained Water-Level Readings</h3></div>
    <div class="card-body-np">
        <?php if ($readings): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Recorded At</th><th>Historical Water Level</th></tr></thead>
            <tbody>
                <?php foreach ($readings as $reading): ?>
                <tr><td><?= format_datetime($reading['recorded_at']) ?></td><td><?= sanitize((string)$reading['water_level_percent']) ?>%</td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php else: ?>
        <div class="empty-state"><div class="empty-title">No Retained Readings</div><div class="empty-desc"><?= $device ? 'No historical reservoir measurements exist for this dispenser.' : 'Assign a dispenser in Settings to view its retained history.' ?></div></div>
        <?php endif; ?>
    </div>
</div>

<?php if ($trend): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var labels = <?= json_encode(array_map(fn($r) => date('M d H:i', strtotime($r['recorded_at'])), $trend)) ?>;
    var data = <?= json_encode(array_map(fn($r) => $r['water_level_percent'], $trend)) ?>;
    WBChart.line('waterTrendChart', labels, data, { color: '#1667b7', height: 220 });
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
