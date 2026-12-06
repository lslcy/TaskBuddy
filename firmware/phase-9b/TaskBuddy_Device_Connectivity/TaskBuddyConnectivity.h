#pragma once

#include <Arduino.h>
#include <HTTPClient.h>
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <atomic>
#include <esp_random.h>
#include <esp_sntp.h>
#include <esp_timer.h>
#include <time.h>

#if defined(CORE_DEBUG_LEVEL) && CORE_DEBUG_LEVEL != 0
#error "Select Core Debug Level None for the TaskBuddy connectivity sketch."
#endif

namespace TaskBuddy {
constexpr char healthPath[] = "/api/v1/device/health";
constexpr char heartbeatPath[] = "/api/v1/device/heartbeat";
constexpr uint32_t heartbeatIntervalMs = 30000;
constexpr uint32_t wifiTimeoutMs = 12000;
constexpr uint32_t clockTimeoutMs = 15000;
constexpr uint32_t initialBackoffMs = 2000;
constexpr uint32_t maximumBackoffMs = 60000;

std::atomic<bool> clockSynced{false};
std::atomic<bool> wifiLost{false};
char bootId[37] = {};
bool configured = false;
bool paused = false;
bool needsHealth = true;
uint32_t nextAttempt = 0;
uint32_t backoffMs = initialBackoffMs;

struct HttpResult {
    int status;
    uint32_t retryAfterMs;
};

bool validConfiguration() {
    constexpr char tokenPrefix[] = "tb_device_";
    constexpr size_t prefixLength = sizeof(tokenPrefix) - 1;
    IPAddress address;
    return strlen(TASKBUDDY_WIFI_SSID) > 0
        && strcmp(TASKBUDDY_WIFI_SSID, "YOUR_WIFI_SSID") != 0
        && strcmp(TASKBUDDY_WIFI_PASSWORD, "YOUR_WIFI_PASSWORD") != 0
        && strlen(TASKBUDDY_DEVICE_TOKEN) == prefixLength + 64
        && strncmp(TASKBUDDY_DEVICE_TOKEN, tokenPrefix, prefixLength) == 0
        && strspn(TASKBUDDY_DEVICE_TOKEN + prefixLength, "0123456789abcdef") == 64
        && address.fromString(TASKBUDDY_LAN_IP)
        && TASKBUDDY_HTTPS_PORT > 0
        && strlen(TASKBUDDY_NTP_HOST) > 0
        && strstr(TASKBUDDY_CA_PEM, "-----BEGIN CERTIFICATE-----") != nullptr
        && strstr(TASKBUDDY_CA_PEM, "-----END CERTIFICATE-----") != nullptr;
}

void newUuid(char (&uuid)[37]) {
    uint8_t bytes[16];
    esp_fill_random(bytes, sizeof(bytes));
    bytes[6] = (bytes[6] & 0x0F) | 0x40;
    bytes[8] = (bytes[8] & 0x3F) | 0x80;
    snprintf(uuid, sizeof(uuid),
        "%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x",
        bytes[0], bytes[1], bytes[2], bytes[3], bytes[4], bytes[5], bytes[6], bytes[7],
        bytes[8], bytes[9], bytes[10], bytes[11], bytes[12], bytes[13], bytes[14], bytes[15]);
}

bool connectWifi() {
    if (WiFi.status() == WL_CONNECTED) {
        return true;
    }

    Serial.println("Connecting Wi-Fi...");
    WiFi.begin(TASKBUDDY_WIFI_SSID, TASKBUDDY_WIFI_PASSWORD);
    const uint32_t started = millis();
    while (WiFi.status() != WL_CONNECTED && millis() - started < wifiTimeoutMs) {
        delay(100);
    }
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("Wi-Fi connection timed out.");
        return false;
    }

    Serial.println("Wi-Fi connected.");
    return true;
}

void clockUpdated(struct timeval *) {
    clockSynced.store(true);
}

bool synchronizeClock() {
    if (clockSynced.load()) {
        return true;
    }

    Serial.println("Synchronizing UTC clock...");
    configTime(0, 0, TASKBUDDY_NTP_HOST);
    const uint32_t started = millis();
    while (!clockSynced.load() && WiFi.status() == WL_CONNECTED && millis() - started < clockTimeoutMs) {
        delay(100);
    }
    if (!clockSynced.load()) {
        Serial.println("Clock sync timed out. HTTPS is paused until the clock is synchronized.");
        return false;
    }

    Serial.println("UTC clock synchronized.");
    return true;
}

uint32_t retryAfterMs(const String &value) {
    if (value.isEmpty() || value.length() > 4) {
        return maximumBackoffMs;
    }
    for (size_t index = 0; index < value.length(); index++) {
        if (value[index] < '0' || value[index] > '9') {
            return maximumBackoffMs;
        }
    }
    const uint32_t seconds = value.toInt();
    return seconds > 0 ? seconds * 1000 : maximumBackoffMs;
}

HttpResult requestDevice(const char *path, const char *operation, const char *payload = nullptr, Stream *body = nullptr) {
    WiFiClientSecure tls;
    tls.setCACert(TASKBUDDY_CA_PEM);
    tls.setHandshakeTimeout(6);

    HTTPClient http;
    const String url = String("https://") + TASKBUDDY_LAN_IP + ":" + TASKBUDDY_HTTPS_PORT + path;
    if (!http.begin(tls, url)) {
        Serial.println("HTTPS client configuration failed.");
        return {-1, 0};
    }

    http.setConnectTimeout(4000);
    http.setTimeout(4000);
    http.setReuse(false);
    http.setFollowRedirects(HTTPC_DISABLE_FOLLOW_REDIRECTS);
    const char *headers[] = {"Retry-After"};
    http.collectHeaders(headers, 1);
    http.addHeader("Accept", "application/json");
    http.addHeader("Authorization", String("Bearer ") + TASKBUDDY_DEVICE_TOKEN);

    int status;
    if (payload) {
        http.addHeader("Content-Type", "application/json");
        status = http.POST(String(payload));
    } else {
        status = http.GET();
    }

    if (status == 200 && body != nullptr && http.writeToStream(body) < 0) {
        status = -1;
    }

    const uint32_t wait = status == 429 ? retryAfterMs(http.header("Retry-After")) : 0;
    if (status < 0) {
        char unusedDescription[128];
        const int tlsError = tls.lastError(unusedDescription, sizeof(unusedDescription));
        Serial.printf("HTTPS transport error %d (TLS %d). Check CA, IP identity, clock, and listener.\n", status, tlsError);
    } else {
        Serial.printf("%s HTTP %d.\n", operation, status);
    }
    http.end();

    return {status, wait};
}

HttpResult sendHeartbeat() {
    const int rssi = constrain(WiFi.RSSI(), -127, 0);
    const unsigned long uptime = static_cast<unsigned long>(esp_timer_get_time() / 1000000);
    const unsigned long freeHeap = ESP.getFreeHeap();
    char payload[256];
    const int length = snprintf(payload, sizeof(payload),
        "{\"firmware_version\":\"%s\",\"boot_id\":\"%s\",\"operational_state\":\"maintenance\","
        "\"diagnostics\":{\"uptime_seconds\":%lu,\"wifi_rssi_dbm\":%d,\"free_heap_bytes\":%lu}}",
        TASKBUDDY_FIRMWARE_VERSION, bootId, uptime, rssi, freeHeap);
    if (length < 0 || static_cast<size_t>(length) >= sizeof(payload)) {
        return {422, 0};
    }

    return requestDevice(heartbeatPath, "Heartbeat", payload);
}

void retryLater(uint32_t minimumMs = 0) {
    const uint32_t wait = max(backoffMs, minimumMs);
    nextAttempt = millis() + wait;
    backoffMs = min(backoffMs * 2, maximumBackoffMs);
    Serial.printf("Retry in %lu seconds.\n", static_cast<unsigned long>(wait / 1000));
}

void handleResult(HttpResult result) {
    needsHealth = true;
    if (result.status == 401 || result.status == 403) {
        Serial.println("API authorization stopped. Verify registration, credential, and the permitted network peer, then restart.");
        paused = true;
    } else if (result.status == 429) {
        Serial.println("Rate limited by TaskBuddy.");
        retryLater(result.retryAfterMs);
    } else if (result.status >= 300 && result.status < 500) {
        Serial.println("API request rejected. Verify the listener and API configuration, then restart.");
        paused = true;
    } else {
        retryLater();
    }
}

void startConnectivity(const char *mode) {
    Serial.begin(115200);
    Serial.printf("TaskBuddy %s | %s | maintenance\n", TASKBUDDY_FIRMWARE_VERSION, mode);
    configured = validConfiguration();
    if (!configured) {
        Serial.println("Configure the ignored secrets.h and local_ca.h before connecting.");
        return;
    }

    WiFi.persistent(false);
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    WiFi.onEvent([](arduino_event_id_t) { wifiLost.store(true); }, ARDUINO_EVENT_WIFI_STA_DISCONNECTED);
    sntp_set_time_sync_notification_cb(clockUpdated);
    nextAttempt = millis();
}

void pollConnectivity() {
    if (!configured || paused || static_cast<int32_t>(millis() - nextAttempt) < 0) {
        delay(50);
        return;
    }

    if (wifiLost.exchange(false) || WiFi.status() != WL_CONNECTED) {
        clockSynced.store(false);
        needsHealth = true;
    }
    if (!connectWifi() || !synchronizeClock()) {
        retryLater();
        return;
    }
    if (bootId[0] == '\0') {
        newUuid(bootId);
    }
    if (needsHealth) {
        const HttpResult health = requestDevice(healthPath, "Health");
        if (health.status != 200) {
            handleResult(health);
            return;
        }
        needsHealth = false;
    }

    const HttpResult heartbeat = sendHeartbeat();
    if (heartbeat.status == 200) {
        backoffMs = initialBackoffMs;
        nextAttempt = millis() + heartbeatIntervalMs;
    } else {
        handleResult(heartbeat);
    }
}

bool readyForCollection() {
    return configured && !paused && !needsHealth && !wifiLost.load() && clockSynced.load() && WiFi.status() == WL_CONNECTED;
}
} // namespace TaskBuddy
