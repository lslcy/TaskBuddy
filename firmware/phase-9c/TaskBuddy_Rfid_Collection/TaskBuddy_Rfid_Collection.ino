#include <Arduino.h>
#include <MFRC522.h>
#include <SPI.h>
#include <cJSON.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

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

constexpr char TASKBUDDY_FIRMWARE_VERSION[] = "0.9.3-rfid";

#include "../../phase-9b/TaskBuddy_Device_Connectivity/TaskBuddyConnectivity.h"

namespace {
constexpr uint8_t rfidSelectPin = 5;
constexpr uint8_t rfidResetPin = 17;
constexpr uint8_t cancelPin = 4;
constexpr char scanPath[] = "/api/v1/device/scan";
constexpr char cancelPath[] = "/api/v1/device/collection/cancel";
constexpr char collectionTokenPrefix[] = "tb_collection_";
constexpr size_t collectionTokenLength = sizeof(collectionTokenPrefix) - 1 + 64;
constexpr uint32_t maximumOperationBackoffMs = 8000;

MFRC522 reader(rfidSelectPin, rfidResetPin);
LiquidCrystal_I2C lcd(0x27, 16, 2);
bool lcdReadyShown = false;
volatile bool cancelPressed = false;
char scanId[37] = {};
char uid[21] = {};
char authorization[collectionTokenLength + 1] = {};
time_t expiresAt = 0;
uint32_t scanDeadline = 0;
uint32_t retryAt = 0;
uint32_t retryDelay = 2000;
bool cancellationPending = false;
bool retryWaiting = false;

class ScanResponseBuffer final : public Stream {
public:
    char text[512] = {};
    size_t length = 0;

    int available() override { return 0; }
    int read() override { return -1; }
    int peek() override { return -1; }
    void flush() override {}

    size_t write(uint8_t byte) override { return write(&byte, 1); }

    size_t write(const uint8_t *bytes, size_t count) override {
        if (count > sizeof(text) - 1 - length) {
            return 0;
        }
        memcpy(text + length, bytes, count);
        length += count;
        text[length] = '\0';
        return count;
    }
};

void showLCD(String line1, String line2) {
    lcd.clear();

    lcd.setCursor(0, 0);
    lcd.print(line1.substring(0, 16));

    lcd.setCursor(0, 1);
    lcd.print(line2.substring(0, 16));
}

void ARDUINO_ISR_ATTR markCancelPressed() {
    cancelPressed = true;
}

void clearCollection() {
    memset(scanId, 0, sizeof(scanId));
    memset(uid, 0, sizeof(uid));
    memset(authorization, 0, sizeof(authorization));
    expiresAt = 0;
    cancellationPending = false;
}

bool recordAuthorization(const ScanResponseBuffer &body) {
    cJSON *json = cJSON_ParseWithLengthOpts(body.text, body.length + 1, nullptr, true);
    const char *status = cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(json, "status"));
    const char *id = cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(json, "request_id"));
    const char *token = cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(json, "collection_authorization"));
    showLCD("Card Authorized", "Verified!");
    const char *expiry = cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(json, "expires_at"));
    bool valid = status && strcmp(status, "authorized") == 0 && id && strcmp(id, scanId) == 0
        && token && strlen(token) == collectionTokenLength
        && strncmp(token, collectionTokenPrefix, sizeof(collectionTokenPrefix) - 1) == 0
        && strspn(token + sizeof(collectionTokenPrefix) - 1, "0123456789abcdef") == 64
        && expiry && strlen(expiry) == 27 && expiry[19] == '.' && expiry[26] == 'Z';
    if (valid) {
        struct tm utc = {};
        const char *suffix = strptime(expiry, "%Y-%m-%dT%H:%M:%S", &utc);
        const time_t now = time(nullptr);
        expiresAt = suffix == expiry + 19 ? mktime(&utc) : 0;
        valid = expiresAt > now;
        expiresAt = min(expiresAt, now + 45);
    }
    if (valid) {
        memcpy(authorization, token, sizeof(authorization));
        memset(uid, 0, sizeof(uid));
        Serial.println("Collection authorized.");
    }
    cJSON_Delete(json);
    return valid;
}

void scheduleRetry(uint32_t retryAfterMs) {
    const uint32_t wait = max(retryDelay, retryAfterMs);
    retryAt = millis() + wait;
    retryWaiting = true;
    retryDelay = min(retryDelay * 2, maximumOperationBackoffMs);
}

void processResponse(TaskBuddy::HttpResult result) {
    if (result.status == 429 || result.status < 0 || result.status >= 500) {
        scheduleRetry(result.retryAfterMs);
        return;
    }
    if (result.status == 401 || result.status == 403) {
        TaskBuddy::handleResult(result);
    }
    if (result.status == 409) {
        TaskBuddy::nextAttempt = millis();
    }
    clearCollection();
    showLCD("Request Failed", "Tap Again");
}

void sendScan() {
    char payload[160];
    snprintf(payload, sizeof(payload), "{\"uid\":\"%s\",\"request_id\":\"%s\",\"boot_id\":\"%s\"}",
        uid, scanId, TaskBuddy::bootId);
    ScanResponseBuffer body;
    const TaskBuddy::HttpResult result = TaskBuddy::requestDevice(scanPath, "Card scan", payload, &body);

    if (result.status == 200) {
        if (!recordAuthorization(body)) {
            Serial.println("Collection response could not be verified. Tap again.");
            clearCollection();
        }
    } else {
        processResponse(result);
    }
}

void sendCancellation() {
    char payload[180];
    snprintf(payload, sizeof(payload), "{\"request_id\":\"%s\",\"collection_authorization\":\"%s\"}", scanId, authorization);
    const TaskBuddy::HttpResult result = TaskBuddy::requestDevice(cancelPath, "Cancel collection", payload);
    if (result.status == 200 || result.status == 410) {
        clearCollection();
    } else {
        processResponse(result);
    }
}

void handleCancelButton() {
    if (!cancelPressed) {
        return;
    }

    cancelPressed = false;
    if (authorization[0] != '\0' && !cancellationPending) {
        cancellationPending = true;
        Serial.println("Collection cancelled locally.");
        showLCD("Cancelled", "Tap RFID Card");
    } else if (uid[0] != '\0') {
        clearCollection();
        Serial.println("Pending scan cancelled.");
        showLCD("Cancelled", "Tap RFID Card");
    }
}

void readTap() {
    if (!reader.PICC_IsNewCardPresent() || !reader.PICC_ReadCardSerial()) {
        return;
    }
    const byte size = reader.uid.size;
    if (size == 4 || size == 7 || size == 10) {
        clearCollection();
        for (byte index = 0; index < size; ++index) {
            snprintf(uid + (2 * index), 3, "%02X", reader.uid.uidByte[index]);
        }
        TaskBuddy::newUuid(scanId);
        showLCD("Checking Card", "Please wait...");
        scanDeadline = millis() + 15000;
        retryDelay = 2000;
    }
    reader.PICC_HaltA();
    reader.PCD_StopCrypto1();
}
} // namespace

void setup() {
    Serial.begin(115200);

    // Initialize LCD
    Wire.begin(21, 22);
    Wire.setClock(100000);

    delay(1000);

    lcd.init();
    lcd.backlight();
    lcd.clear();

    showLCD("TaskBuddy", "Starting...");

    Serial.println("LCD initialized.");

    // Secure connectivity
    showLCD("Connecting...", "Please wait");

    TaskBuddy::startConnectivity("RFID authorization");

    if (!TaskBuddy::configured) {
        showLCD("Config Error", "Check Settings");
        return;
    }

    // RFID initialization
    SPI.begin(18, 19, 23, rfidSelectPin);
    reader.PCD_Init();

    // Cancel button
    pinMode(cancelPin, INPUT_PULLUP);

    attachInterrupt(
        digitalPinToInterrupt(cancelPin),
        markCancelPressed,
        FALLING
    );

    Serial.println("RFID initialized.");
}

void loop() {
    handleCancelButton();
    TaskBuddy::pollConnectivity();
    handleCancelButton();

    if (TaskBuddy::readyForCollection()) {
        if (!lcdReadyShown) {
           showLCD("TaskBuddy Ready", "Tap RFID Card");
            lcdReadyShown = true;
        }
    } else {
        if (lcdReadyShown) {
            showLCD("Network Error", "Reconnecting...");
            lcdReadyShown = false;
        }
    }

    if ((authorization[0] != '\0' && time(nullptr) >= expiresAt)
        || (uid[0] != '\0' && static_cast<int32_t>(millis() - scanDeadline) >= 0)) {
        clearCollection();
        Serial.println("Collection window closed. Tap again.");
        showLCD("Session Expired", "Tap RFID Card");
    }
    if (retryWaiting && static_cast<int32_t>(millis() - retryAt) >= 0) {
        retryWaiting = false;
    }
    if (!TaskBuddy::readyForCollection() || retryWaiting) {
        return;
    }
    if (cancellationPending) {
        sendCancellation();
        return;
    }
    if (uid[0] == '\0') {
        readTap();
    }
    if (uid[0] != '\0') {
        sendScan();
    }
}
