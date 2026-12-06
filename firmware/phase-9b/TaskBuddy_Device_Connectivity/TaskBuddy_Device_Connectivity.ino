#include <Arduino.h>

#if __has_include("secrets.h")
#include "secrets.h"
#else
#include "secrets.example.h"
#endif

#if __has_include("local_ca.h")
#include "local_ca.h"
#else
#include "local_ca.example.h"
#endif

constexpr char TASKBUDDY_FIRMWARE_VERSION[] = "0.9.2-connectivity";

#include "TaskBuddyConnectivity.h"

void setup() {
    TaskBuddy::startConnectivity("connectivity only");
}

void loop() {
    TaskBuddy::pollConnectivity();
}
