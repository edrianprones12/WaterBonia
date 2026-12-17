# WaterBonia database

The PHP/PDO application uses MySQL/MariaDB database `waterbonia` (InnoDB, utf8mb4). The current hardware protocol is timer-based: IR presence, relay/pump state, controller readiness, and device-reported elapsed time. No new volume, reservoir, hand, or battery measurements are recorded.

## Migration order

For a fresh disposable or new installation, apply these files in order:

1. `waterbonia.sql`
2. `api_migration.sql`
3. `dispensing_v2_migration.sql`
4. `execution_portal_migration.sql`
5. `timer_integration_migration.sql`
6. `controller_readiness_migration.sql`

For an existing installation, inspect its schema, export a backup, and apply only missing migrations once. Never re-import the base schema over existing data or reapply an installed migration. The local installation already received the original timer migration; the readiness revision adds `sensor_readings.controller_status`. It preserves rows, user history, settings, tokens and durations. Check the deployment result before deciding whether the readiness migration is still needed.

Deploy readiness-aware backend code after its migration and upload timer-2.1 firmware. Old firmware can still submit IR telemetry, but omitted controller readiness becomes `unavailable` and blocks new requests. It does not hide a fresh valid presence reading. See [commissioning and rollback](../docs/timer-hardware-integration.md).

Fresh-install Cup and Tumbler durations and assigned device ID default to zero, which disables dispensing. The commissioned local Cup 10-second / Tumbler 20-second settings are private database values; migrations do not export or overwrite them.

## Tables and retained history

| Table | Current purpose |
|---|---|
| `users` | Historical account attribution only; the current application has no human accounts |
| `devices` | Registered ESP32 units, boot identity, heartbeat and connection metadata |
| `device_tokens` | SHA-256 hashes of ESP32 bearer tokens |
| `sensor_readings` | Actual IR/pump/controller reports with boot, sequence and receipt time; old measurements retained |
| `device_commands` | Immutable requested duration, nominal label, request identity, claim and operation result |
| `dispensing_sessions` | Backend authorization, configured duration, device-reported pump time and explicit result |
| `activity_logs` | Device and application events; new human actor IDs are NULL |
| `alerts` | Active, acknowledged and resolved conditions; new acknowledgements have NULL actors |
| `system_settings` | Active timer presets, assignment and display labels plus retained historical keys |

Historical telemetry, sessions, logs, alerts and user references remain intact. Do not truncate them or delete old account rows just to remove sign-in. The web application no longer creates or authenticates human accounts.

`configured_duration_ms` is the command's saved runtime. `pump_elapsed_ms` is the device's monotonic elapsed interval. `started_at` is backend authorization time; `ended_at` and `result_received_at` are backend receipt times. Device wall-clock timestamps remain NULL without a verified clock. Backend authorization does not prove physical relay activation. Legacy `duration_seconds` remains for compatibility; timer reports use the precise millisecond field.

Old volume, water-level, hand and battery columns remain for historical records. Current timer writes leave unsupported measurements NULL. Nominal Cup/Tumbler mL values must never be copied into measured fields. Historical water measurements cannot establish the reservoir's current level.

## Settings and safety

Editable controls are assigned device, Cup/Tumbler whole seconds (0 disables; 1–30 enables), nominal mL labels, and stored system name. Tank thresholds, old timeouts and the unused timezone key remain in SQL for history, but are hidden and rejected by the current settings form. Heartbeat/command safety bounds are enforced by the current protocol and firmware.

`controller_status` is ready/busy/hardware_locked/storage_fault/recovery_pending/unavailable. Fresh same-boot ready telemetry is required in addition to normal presence, pump-OFF, duration, expiry, alert and overlap checks. Missing readiness never grants execution permission.

## Validation and security

Run `python tests/run_timer_db_test.py` for migrations, protocol and full-page checks on disposable loopback services. Run `python tests/run_timer_http_test.py` for isolated outage/authentication checks. Do not use the retired volume test entry point against the live installation.

The ESP32 communicates only with the PHP API; it never connects to MySQL. Keep device tokens/Wi-Fi passwords in ignored private firmware configuration, never in frontend code, SQL exports, settings or event metadata. Raw device tokens are displayed only once; only their hashes are stored. Database backups contain private data and belong outside the web root. Apache rules deny direct database-file downloads; verify equivalent protection on another web server.

A rollback should first disable both durations and clear assignment while preserving columns and evidence. A full SQL restore replaces records created after the backup; export current data first and use maintenance. PHP/database rollback does not restore board firmware.
