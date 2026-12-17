#pragma once
#include <stdint.h>
namespace wb {
constexpr uint32_t hardMaxMs = 30000;
constexpr uint32_t completionToleranceMs = 500;
inline constexpr bool validDuration(uint32_t ms) { return ms >= 1000 && ms <= hardMaxMs; }
inline constexpr const char* stopReason(bool present, bool healthy, uint32_t elapsed, uint32_t duration) {
    if (!healthy) return "sensor_fault";
    if (!present) return "container_removed";
    if (!validDuration(duration)) return "error";
    if (elapsed < duration) return nullptr;
    // Stop at the first sample at/after the preset. This tolerance classifies
    // scheduling overshoot; it never extends the requested pump runtime.
    if (elapsed - duration > completionToleranceMs) return "max_runtime_exceeded";
    return "duration_elapsed";
}
inline constexpr const char* controllerStatus(bool configured, bool storageOk, bool pumping,
        bool startRequested, bool stopped, bool journalPending) {
    if (!configured) return "hardware_locked";
    if (!storageOk) return "storage_fault";
    if (pumping || startRequested) return "busy";
    if (stopped || journalPending) return "recovery_pending";
    return "ready";
}
}
