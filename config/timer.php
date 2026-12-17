<?php
/** Timer protocol v2. Zero duration means uncalibrated: never energize the relay. */
const TIMER_PROTOCOL = 2;
const TIMER_HARD_MAX_MS = 30000;
const TIMER_CONTROLLER_STATUSES = ['ready','busy','hardware_locked','storage_fault','recovery_pending','unavailable'];

/** Exact device time for reports; never round a completed run up to another second. */
function timer_format_ms(mixed $value): string
{
    $ms = portal_integer($value);
    if ($ms === null) return '—';
    $seconds = intdiv($ms, 1000);
    $fraction = $ms % 1000;
    return $seconds . ($fraction ? '.' . rtrim(str_pad((string)$fraction, 3, '0', STR_PAD_LEFT), '0') : '') . ' s';
}

function timer_controller_status(?array $reading): string
{
    $status = $reading['controller_status'] ?? 'unavailable';
    return in_array($status, TIMER_CONTROLLER_STATUSES, true) ? $status : 'unavailable';
}

function timer_controller_message(string $status): ?string
{
    return match ($status) {
        'ready' => null,
        'busy' => 'The controller is completing an operation.',
        'hardware_locked' => 'Relay control is locked. Verify the hardware configuration before dispensing.',
        'storage_fault' => 'Controller storage is unavailable. Inspect the device before dispensing.',
        'recovery_pending' => 'The controller is recovering or awaiting acknowledgement of a previous result.',
        default => 'Controller readiness is unavailable. Upload the current firmware and wait for a fresh report.',
    };
}

/** Test run entered in Settings: the pump delivered `ml` in `seconds`. Null until calibrated. */
function pump_calibration(): ?array
{
    $ml = portal_integer(get_setting('pump_calibration_ml', '0')) ?? 0;
    $seconds = portal_integer(get_setting('pump_calibration_seconds', '0')) ?? 0;
    return $ml >= 1 && $ml <= 2000 && $seconds >= 1 && $seconds <= 30 ? ['ml' => $ml, 'seconds' => $seconds] : null;
}

function pump_time_for_ml(int $ml, array $calibration): int
{
    return (int)round($ml * $calibration['seconds'] * 1000 / $calibration['ml']);
}

/** Whole-mL range that fits the 1-30 second pump limit. */
function pump_ml_range(array $calibration): array
{
    return [(int)ceil($calibration['ml'] / $calibration['seconds']), min(2000, (int)floor($calibration['ml'] * (TIMER_HARD_MAX_MS / 1000) / $calibration['seconds']))];
}

function timer_duration_ms(string $type): ?int
{
    if (!in_array($type, ['cup', 'tumbler'], true)) return null;
    $calibration = pump_calibration();
    if ($calibration !== null) {
        // One source of truth: the amount in mL decides the pump time.
        $ms = pump_time_for_ml(portal_container_target_ml($type), $calibration);
        return timer_valid_duration($ms) ? $ms : null;
    }
    // Installations that have not calibrated yet keep their saved seconds.
    $seconds = portal_integer(get_setting("container_{$type}_duration_seconds", '0'));
    return $seconds !== null && $seconds >= 1 && $seconds <= 30 ? $seconds * 1000 : null;
}

function timer_presets(): array
{
    $out = [];
    foreach (['cup', 'tumbler'] as $type) $out[$type] = ['duration_ms' => timer_duration_ms($type), 'nominal_target_ml' => portal_container_target_ml($type)];
    return $out;
}

function timer_valid_duration(mixed $value): bool
{
    $n = portal_integer($value);
    return $n !== null && $n >= 1000 && $n <= TIMER_HARD_MAX_MS;
}

function timer_sensor_valid(?array $reading, ?array $device): bool
{
    return $reading !== null && $device !== null
        && ($reading['sensor_status'] ?? '') === 'ok'
        && ($reading['boot_id'] ?? '') !== ''
        && ($reading['boot_id'] ?? '') === ($device['boot_id'] ?? null)
        && in_array($reading['container_detected'] ?? null, [0,1,'0','1'], true)
        && in_array($reading['pump_status'] ?? null, [0,1,'0','1'], true);
}

function timer_result_status(string $reason, int $elapsed, int $configured): ?string
{
    if ($elapsed < 0 || $elapsed > TIMER_HARD_MAX_MS + 1000 || !timer_valid_duration($configured)) return null;
    if ($reason === 'duration_elapsed') return $elapsed >= $configured && $elapsed <= $configured + 500 ? 'completed' : null;
    if (in_array($reason, ['container_removed','manual_stop'], true)) return 'interrupted';
    if (in_array($reason, ['sensor_fault','max_runtime_exceeded','device_reset','error'], true)) return 'failed';
    return null;
}
