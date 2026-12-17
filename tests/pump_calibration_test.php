<?php
/** Pure checks: the amount in mL decides the pump time. No database or hardware. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$settings = [];
function get_setting(string $key, string $default = ''): string { global $settings; return $settings[$key] ?? $default; }
require __DIR__ . '/../config/portal.php';
$count = 0;
function check(bool $ok, string $label): void { global $count; $count++; if (!$ok) throw new RuntimeException('FAIL: ' . $label); }
check(timer_duration_ms('cup') === null, 'uncalibrated installation stays disabled');
$settings = ['container_cup_duration_seconds' => '7'];
check(timer_duration_ms('cup') === 7000, 'saved seconds still work before calibration');
$settings += ['pump_calibration_ml' => '250', 'pump_calibration_seconds' => '10'];
check(timer_duration_ms('cup') === 10000 && timer_duration_ms('tumbler') === 20000, '250 mL in 10 s gives 500 mL in 20 s');
$settings['container_tumbler_target_ml'] = '600';
check(timer_duration_ms('tumbler') === 24000, 'changing the amount changes the time');
$settings['container_tumbler_target_ml'] = '750';
check(timer_duration_ms('tumbler') === 30000, 'largest amount reaches the 30 s limit');
foreach (['751', '24', '0'] as $ml) { $settings['container_tumbler_target_ml'] = $ml; check(timer_duration_ms('tumbler') === null, "{$ml} mL is disabled, never shortened"); }
check(pump_ml_range(['ml' => 250, 'seconds' => 10]) === [25, 750], 'allowed range');
$settings = ['pump_calibration_ml' => '280', 'pump_calibration_seconds' => '10'];
check(timer_duration_ms('cup') === 8929 && timer_duration_ms('tumbler') === 17857, 'fractional seconds are kept');
foreach (['0', '-5', '2001', 'abc'] as $bad) { $settings = ['pump_calibration_ml' => $bad, 'pump_calibration_seconds' => '10']; check(pump_calibration() === null, 'invalid calibration ignored'); }
echo "PASS: {$count} amount-to-pump-time checks. No database or hardware.\n";
