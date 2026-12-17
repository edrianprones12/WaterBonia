<?php
require_once __DIR__ . '/../includes/functions.php';
$page_title = 'Help / About';
include __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3">
    <div class="card-header"><h3>About WaterBonia</h3></div>
    <div class="card-body">
        <p style="font-size:1rem;margin-bottom:1rem"><strong>WaterBonia</strong> controls a real ESP32 water dispenser using a configured pump time. Choose Cup or Tumbler, place the container, then press Dispense Water. No human account or sign-in is required.</p>
        <p class="text-muted">The IR sensor checks container presence. Pump time is measured by the ESP32; delivered water volume and reservoir level are not measured.</p>
    </div>
</div>
<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header"><h3>Dispensing Workflow</h3></div>
        <div class="card-body">
            <ol style="padding-left:1.2rem;line-height:2">
                <li>Open the <a href="<?= base_url('/pages/dispense.php') ?>">Execution Portal</a> and choose <strong>Cup</strong> or <strong>Tumbler</strong>.</li>
                <li>Place the container under the outlet. Wait for a fresh <strong>Detected</strong> reading and a ready controller.</li>
                <li>Check the configured pump time, then press <strong>Dispense Water</strong>. Detection alone does not start the pump.</li>
                <li>Keep the container in place. The ESP32 controls and stops the pump using its local timer.</li>
                <li>Wait for the device-confirmed result. A countdown or accepted request does not prove completion.</li>
                <li>Remove the container after the pump stops. Use <strong>Dispense Again</strong> for another operation.</li>
            </ol>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Installed Hardware</h3></div>
        <div class="card-body">
            <table style="width:100%">
                <tr><td style="font-weight:500;padding:0.4rem 0">ESP32</td><td class="text-sm">Connects to WaterBonia over Wi-Fi and runs the local pump timer.</td></tr>
                <tr><td style="font-weight:500;padding:0.4rem 0">IR sensor</td><td class="text-sm">Reports container presence. It does not measure container capacity or water volume.</td></tr>
                <tr><td style="font-weight:500;padding:0.4rem 0">Relay and pump</td><td class="text-sm">The relay switches the pump for the configured time.</td></tr>
                <tr><td style="font-weight:500;padding:0.4rem 0">Water measurements</td><td class="text-sm">No flow meter, load cell, or reservoir-level sensor is fitted. Old measurements remain historical records.</td></tr>
            </table>
        </div>
    </div>
</div>
<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header"><h3>Times and Results</h3></div>
        <div class="card-body">
            <ul style="padding-left:1.2rem;line-height:2">
                <li>Set Cup and Tumbler amounts in mL in <a href="<?= base_url('/pages/settings.php') ?>">Settings</a>. The pump time is calculated automatically and must be <strong>1 to 30 seconds</strong>. Zero disables a container.</li>
                <li>Amounts are estimates based on the pump calibration. Calibrate again if you change the pump, tubing, power supply or water height.</li>
                <li><strong>Configured time</strong> is the duration saved with the request. <strong>Reported pump time</strong> is the elapsed time returned by the device.</li>
                <li><strong>Completed</strong> means the device reported that its configured timer elapsed. It does not prove water delivery.</li>
                <li>Changing a setting affects new requests; an existing request keeps its saved duration.</li>
            </ul>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>If Dispensing Is Blocked or Stops</h3></div>
        <div class="card-body">
            <ul style="padding-left:1.2rem;line-height:2">
                <li><strong>Unknown</strong> means a fresh, valid reading is unavailable. Check device power, Wi-Fi, and the backend connection.</li>
                <li>A locked controller can still report its IR sensor. Follow the displayed controller message before trying again.</li>
                <li>Removing the container stops the pump locally and records an interrupted operation.</li>
                <li>Check <a href="<?= base_url('/pages/alerts.php') ?>">Alerts</a> after a stop or failure. Inspect the cause and confirm the pump is OFF before resolving an alert. Acknowledging an alert alone does not clear a safety block.</li>
                <li>If a result is missing, keep the pump supervised and investigate the device connection. Do not erase recovery data or assume the operation completed.</li>
            </ul>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-header"><h3>Device Monitoring</h3></div>
    <div class="card-body">
        <p>Current pump and container status require fresh reports from the connected device. Firmware readiness, sensor health, connectivity, and operation results are checked separately. The dashboard and history show actual device reports; no demo mode is available.</p>
        <p class="text-muted mt-2">A basic digital IR sensor cannot reliably identify every disconnected or stuck signal. Keep the outlet, container placement, water supply, and wiring under supervision. Software tests do not verify electrical behavior or delivered volume.</p>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
