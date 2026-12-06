# TaskBuddy Phase 9C RFID collection

Phase 9C uses the existing registered RFID card as the student's collection credential. A successful tap returns an opaque authorization for that device, student, card, and boot. The sketch keeps it in RAM for up to 45 seconds. The cancel button closes the local session and, when connected, cancels the matching server authorization. Balance retrieval and reward selection are future operations. The bench sketch uses no servo, sensor, or LCD and reports `maintenance`.

## Setup

1. Follow the [Phase 9B Windows HTTPS setup](../../phase-9b/TaskBuddy_Device_Connectivity/README.md). Check both LAN addresses and restart the proxy so the Phase 9C route allowlist takes effect. Reuse the existing device token and CA certificate.
2. Open `TaskBuddy_Rfid_Collection.ino` in Arduino IDE. Keep this sketch and the Phase 9B folder in their repository locations because they share the same HTTPS connectivity code.
3. Select **ESP32 Dev Module**, **ESP32 Arduino core 3.3.12**, **Core Debug Level None**, and **115200 baud** for upload and Serial Monitor. Use **MFRC522 1.4.12**, the same library used for the existing RC522 bench program. SPI, Wi‑Fi, TLS, SNTP, and cJSON come from the ESP32 core.
4. Copy `secrets.example.h` to the ignored `secrets.h` and add the local Wi‑Fi settings, existing device token, and LAN HTTPS address. Copy `local_ca.example.h` to the ignored `local_ca.h` and paste the public CA PEM. Point `TASKBUDDY_NTP_HOST` at an accurate reachable time source. The Phase 9B guide covers an offline LAN NTP option.
5. Use the existing 3.3 V RC522 wiring and active-low cancel button. Disconnect the servos' power and signal leads during the bench test.

| Signal | ESP32 GPIO |
| --- | --- |
| RC522 SS/SDA | 5 |
| RC522 SCK | 18 |
| RC522 MOSI | 23 |
| RC522 MISO | 19 |
| RC522 RST | 17 |
| Cancel button, active low with internal pull-up | 4 |

Buttons A, B, C, and D remain reserved for reward selection. The Phase 9C sketch leaves those pins unused.

## Bench test

Click **Verify** before any manual upload. After uploading intentionally, use a fictional RFID card already approved in the separate QA database. The device sends a heartbeat before accepting taps. Serial Monitor should show `Health HTTP 200.`, `Heartbeat HTTP 200.`, then `Card scan HTTP 200.` and `Collection authorized.` after a successful tap. The sketch prints no UID, student information, token, or response body.

Remove and re-present the card for a new scan. A transient error retries the original tap with the same request ID for a bounded window. A rejected or revoked card returns HTTP 404. On a successful tap, press the cancel button and expect `Collection cancelled locally.` and `Cancel collection HTTP 200.` when Laravel confirms. A failed connection closes the local session immediately and the server authorization expires automatically within its original window. A scan whose response never arrived has no usable token on the ESP32.

Visit the teacher Dispenser page to check heartbeats, the `0.9.3-rfid` version, **Maintenance**, and **Not commissioned**. Disconnect and reconnect Wi‑Fi to verify the existing monitoring flow. The firmware keeps the Phase 9B certificate verification and clock synchronization behavior.

An active borrowed or cloned card can authorize collection on behalf of the registered student. Use the website's lost-card flow to revoke it. The API rechecks card and account eligibility before later sensitive operations. Store no collection tokens in flash. Keep the local headers and generated binaries private because development-board flash can expose the device and Wi‑Fi credentials.

See the [device API contract](../../../README.md#phase-9c-rfid-collection-authorization) for request formats, lifetimes, and error handling.
