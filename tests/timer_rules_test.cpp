// Compile-time checks evaluate the actual firmware rules, with no hardware.
#include "../esp32/WaterBoniaTimer/timer_rules.h"

constexpr bool same(const char* actual, const char* expected) {
    if (!actual || !expected) return actual == expected;
    while (*actual && *actual == *expected) { ++actual; ++expected; }
    return *actual == *expected;
}
#define WB_CHECK(condition) static_assert(condition, #condition)

WB_CHECK(!wb::validDuration(0));
WB_CHECK(!wb::validDuration(999));
WB_CHECK(wb::validDuration(1000));
WB_CHECK(wb::validDuration(10000));
WB_CHECK(wb::validDuration(20000));
WB_CHECK(wb::validDuration(30000));
WB_CHECK(!wb::validDuration(30001));
WB_CHECK(same(wb::stopReason(true, true, 9999, 10000), nullptr));
WB_CHECK(same(wb::stopReason(true, true, 10000, 10000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 10001, 10000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 10500, 10000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 10501, 10000), "max_runtime_exceeded"));
WB_CHECK(same(wb::stopReason(true, true, 20002, 20000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 29999, 30000), nullptr));
WB_CHECK(same(wb::stopReason(true, true, 30000, 30000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 30001, 30000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 30002, 30000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 30500, 30000), "duration_elapsed"));
WB_CHECK(same(wb::stopReason(true, true, 30501, 30000), "max_runtime_exceeded"));
WB_CHECK(same(wb::stopReason(false, true, 30001, 30000), "container_removed"));
WB_CHECK(same(wb::stopReason(true, false, 30001, 30000), "sensor_fault"));
WB_CHECK(same(wb::stopReason(false, false, 40000, 30000), "sensor_fault"));
WB_CHECK(same(wb::stopReason(true, true, 1000, 0), "error"));
WB_CHECK(same(wb::stopReason(true, true, 40000, 30001), "error"));
WB_CHECK(same(wb::controllerStatus(true, true, false, false, false, false), "ready"));
WB_CHECK(same(wb::controllerStatus(false, true, false, false, false, false), "hardware_locked"));
WB_CHECK(same(wb::controllerStatus(true, false, false, false, false, false), "storage_fault"));
WB_CHECK(same(wb::controllerStatus(true, true, true, false, false, true), "busy"));
WB_CHECK(same(wb::controllerStatus(true, true, false, true, false, true), "busy"));
WB_CHECK(same(wb::controllerStatus(true, true, false, false, true, true), "recovery_pending"));
WB_CHECK(same(wb::controllerStatus(true, true, false, false, false, true), "recovery_pending"));
WB_CHECK(same(wb::controllerStatus(true, true, false, false, true, false), "recovery_pending"));
WB_CHECK(same(wb::controllerStatus(true, false, false, false, true, true), "storage_fault"));
WB_CHECK(same(wb::controllerStatus(false, false, false, false, true, true), "hardware_locked"));

int main() { return 0; }
