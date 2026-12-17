-- Apply once AFTER timer_integration_migration.sql, with a database backup.
-- Old/missing readiness remains unavailable. No settings or history are replaced.
USE waterbonia;
ALTER TABLE sensor_readings
 ADD COLUMN controller_status ENUM('ready','busy','hardware_locked','storage_fault','recovery_pending','unavailable') NOT NULL DEFAULT 'unavailable';
