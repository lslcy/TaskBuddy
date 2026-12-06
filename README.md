# TaskBuddy

For independent testing on Windows, follow [QA setup](QA_SETUP.md) to install the app, create a separate QA database, and generate local test accounts.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
## Reward inventory

The dispenser starts with four empty compartments, A through D. Inventory managers assign rewards, enter measured capacities and low-stock thresholds, and record restocks or corrections. Ordinary teachers can view the catalog and history.

From the project directory, run one of these commands to manage the local demo teacher's permission.

```powershell
php artisan inventory:permission grant teacher@taskbuddy.test
php artisan inventory:permission revoke teacher@taskbuddy.test
```

The stock quantity and its audit entry commit together. Corrections require a reason, and a compartment must have zero recorded stock before its reward can change. Reward image inputs accept JPEG, PNG, and WebP up to 5 MB and 4096 × 4096 pixels. Images are served from the dedicated reward image directory.

## Reward redemptions

Students can reserve one reward at a time with an active RFID card. A reservation holds the price and one item. Confirmed delivery converts both holds to deductions. Cancellation, expiry, and confirmed non-delivery release the holds. A claimed transaction with an uncertain outcome keeps both holds and blocks the shared machine until an inventory manager verifies the outcome.

### Local scheduler

The reservation window defaults to five minutes. Set `REWARD_RESERVATION_SECONDS` to change it. A claim or dispensing timeout defaults to two minutes via `REWARD_CLAIM_TIMEOUT_SECONDS`. The application checks relevant expirations during use. On Windows, keep the scheduler running in a PowerShell window from the project directory.

```powershell
php artisan schedule:work
```

Run `php artisan redemptions:expire` for a one-time expiration pass or have Windows Task Scheduler run `php artisan schedule:run` each minute.

### Lock order and future device integration

Redemption mutations lock student, RFID card, wallet, compartment, reward, and redemption rows in that order. Stock changes start at the compartment and then lock the reward. Reward edits lock the reward. RFID mutations lock the student and card before invalidating a reservation. Academic approvals lock the assignment and attempt before locking the wallet, and post their award without changing holds. Settlement creates point and stock ledger entries under the original reservation and commits them with the state change.

The device API supports health, heartbeat, RFID collection authorization, and cancellation. See the [future collection contract](#future-collection-contract) for balance retrieval, reward selection, and physical actuation.

### Isolated verification

Laravel feature tests verify an in-memory SQLite connection before running migrations. Browser fixtures use a dedicated temporary SQLite file and verify it before fixture writes and each browser request. Run `php tests/Support/inventory-concurrency.php` or `php tests/Support/redemption-concurrency.php` for local MariaDB race checks. The scripts provision a random temporary schema and a SQL account restricted to that schema. Every fixture process and worker verifies the database and account before use.

## Dispenser device API

Inventory managers can open **Dispenser** in the teacher workspace. The page shows the last authenticated heartbeat in Asia/Manila time, the last reported operational state and firmware, commissioning, recorded stock for compartments A–D, and existing transactions that need review. A heartbeat older than or exactly 90 seconds is offline. Device activity records registration, credential lifecycle changes, and meaningful heartbeat transitions. The dashboard shows recorded data only and has no credentials or hardware controls.

### Provisioning and credential lifecycle

Use an isolated QA database for a dry run. Check the selected environment and database before intentionally provisioning a physical device. The migrations create empty device tables, and this release supports one registered dispenser.

~~~powershell
php artisan device:register classroom-01 "Classroom Dispenser"
php artisan device:token classroom-01
~~~

Registration creates an uncommissioned device. `device:token` generates a 256-bit random bearer credential and displays it once after committing its SHA-256 digest. Copy it into an approved local secret store and provision it over a controlled connection. Keep it out of firmware source, build artifacts, serial output, screenshots, command history, and HTTP access logs. On ESP32, protect the credential and Wi-Fi settings with encrypted NVS. Plan flash encryption and secure boot for the physical deployment. [Espressif security overview](https://docs.espressif.com/projects/esp-idf/en/stable/esp32/security/security.html)

~~~powershell
# Reissue or rotate a credential for an enabled dispenser
php artisan device:token classroom-01

# Revoke the current token while retaining the registration
php artisan device:revoke classroom-01

# Disable the device and revoke its current token
php artisan device:disable classroom-01

# Explicitly re-enable a disabled device with a new token
php artisan device:token classroom-01 --enable
~~~

A token rotation or revocation cuts off new requests with the old credential. Requests already in progress recheck that credential under a device lock. Laravel encrypts the opaque collection token in the existing scan record so authorized retries receive the same token.

### Requests and responses

The device API is stateless. Send `Authorization: Bearer <DEVICE_TOKEN>` over verified HTTPS and `Content-Type: application/json` for POST requests. Health and heartbeat retain the Phase 9B wire format. Health reports `student_authorization: true` and `physical_actuation: false`.

~~~http
GET /api/v1/device/health
Authorization: Bearer <DEVICE_TOKEN>

POST /api/v1/device/heartbeat
Authorization: Bearer <DEVICE_TOKEN>
Content-Type: application/json

{"firmware_version":"0.9.3-rfid","boot_id":"88c0c374-49f5-4f8e-85ed-5ee0c1fd6404","operational_state":"maintenance","diagnostics":{"uptime_seconds":25,"wifi_rssi_dbm":-52,"free_heap_bytes":78000}}
~~~

Heartbeats return `{"received":true,"last_seen_at":"2026-12-06T01:00:00.000000Z"}`. Laravel sets the timestamp. Send a healthy heartbeat about every 30 seconds with a UUID generated once per ESP32 boot. Supported states are `starting`, `idle`, `busy`, `fault`, and `maintenance`. Diagnostics accept only the three numeric keys shown above. Telemetry cannot change commissioning, points, inventory, or redemptions.

### Phase 9C RFID collection authorization

~~~http
POST /api/v1/device/scan
Authorization: Bearer <DEVICE_TOKEN>
Content-Type: application/json

{"uid":"FA:CA:00:01","request_id":"30b81768-5065-4bf7-aedc-25d52bbacfda","boot_id":"88c0c374-49f5-4f8e-85ed-5ee0c1fd6404"}
~~~

~~~json
{"status":"authorized","request_id":"30b81768-5065-4bf7-aedc-25d52bbacfda","collection_authorization":"<OPAQUE_COLLECTION_AUTHORIZATION>","expires_at":"2026-12-06T01:00:45.000000Z"}
~~~

Laravel checks that the RFID card is active and belongs to an eligible student with a wallet and no outstanding mandatory password change. The 45-second authorization is scoped to the device, student, card, and last reported boot. It contains no student details or balance. A retry of a successful scan with the same request ID, card, and boot returns its original token and expiry while the authorization is valid. A new eligible scan supersedes the previous authorization. Device reboots reported by heartbeat, credential rotation or revocation, and cancellation invalidate earlier authorizations. Use a fresh request ID for each new tap. Legacy identification challenges remain in the database and have no collection authority.

~~~http
POST /api/v1/device/collection/cancel
Authorization: Bearer <DEVICE_TOKEN>
Content-Type: application/json

{"request_id":"30b81768-5065-4bf7-aedc-25d52bbacfda","collection_authorization":"<OPAQUE_COLLECTION_AUTHORIZATION>"}
~~~

~~~json
{"status":"cancelled","request_id":"30b81768-5065-4bf7-aedc-25d52bbacfda"}
~~~

A repeat cancellation has the same outcome. It applies only to that authorization and leaves newer authorizations and website reservations intact. Keep the collection token out of logs, URLs, and persistent device storage.

| HTTP | Error code | Meaning |
| --- | --- | --- |
| 401 | `invalid_device_credentials` | Credential is missing, invalid, revoked, or disabled |
| 403 | `https_required` | Trusted device transport is required |
| 404 | `card_unavailable` | No eligible active card matched |
| 409 | `request_conflict`, `boot_not_current` | Request ID is bound to another card, or a heartbeat is needed for this boot |
| 410 | `collection_unavailable` | The collection authorization or corresponding scan can no longer be used |
| 415 | `json_required` | A JSON request body is required |
| 422 | `invalid_request` | Request fields failed validation |
| 429 | `rate_limited` | Wait for the `Retry-After` interval |

Errors have an `error` object with `code` and `message`. Validation errors also include `fields`. Before authentication, Laravel limits requests to 120 per minute per source IP. Per device, health and heartbeat each allow 60 per minute, while scan and cancellation each allow 30 per minute across request IDs and token rotations. Use the database-backed cache to keep rate limits across requests. Website login, sessions, and CSRF protection are unchanged.

### Windows LAN and HTTPS

The [Windows HTTPS setup](firmware/phase-9b/TaskBuddy_Device_Connectivity/README.md) covers the CA, provisioning, and firewall checks. The proxy permits only health, heartbeat, scan, and cancellation with the stated methods. The [Phase 9C RFID sketch guide](firmware/phase-9c/TaskBuddy_Rfid_Collection/README.md) covers the RFID and cancel-button bench test. Restart the existing proxy after updating its route allowlist.

For a local dry run, `DEVICE_ALLOW_LOOPBACK_HTTP=true` permits HTTP from and to loopback for the `taskbuddy_qa` database or in-memory SQLite under the test environment. Use verified HTTPS for `taskbuddy_db` and for the ESP32.

### Accepted RFID-only limitation

A person with a borrowed, stolen, or cloned active card can authorize collection as the registered student. The system verifies the device and the card's registration, and a short-lived token limits reuse. These measures cannot identify the person holding the card. Use the existing lost-card reporting flow to revoke a card. Revocation takes effect at the next server check. Buttons A–D are reserved for reward selection and the fifth button cancels collection authorization.

### Future collection contract

The following operations are for later phases. Laravel remains the source of balances, reward prices, and inventory.

| Proposed operation | Service boundary and retry rule |
| --- | --- |
| `GET /balance` | Revalidate the collection authorization and active card before reading the student's server-side wallet. |
| `GET /availability` | With current student authorization, read through `RewardAvailability`. Show only eligible choices and information needed for collection. Refresh after stock or reservation changes. |
| `GET /reservations/current` | With student authorization, use `Redemptions` to find the student's active website reservation. Return only its server-generated reference and collection information. |
| `POST /selections` | Submit a compartment and stable request ID. Use `Redemptions` to place holds. Persist the decision against the request ID and payload, so a retry returns the original server-generated redemption reference without placing another hold. |
| `POST /transactions/{reference}/claim` | Check authorization, current card eligibility, commissioning, and the shared machine lock. Create one server-generated claim ID, bound to the registered device and redemption. Repeat requests return that same result. |
| `POST /transactions/{reference}/start` | A one-time start transition requires the recorded claim and current safety checks. Only the first successful transition can return an actuation authorization. A replay or ambiguous response requires status recovery. |
| `POST /transactions/{reference}/result` | Report the durable result with the claim and a stable result ID. A confirmed delivery settles via `Redemptions`, `PointLedger`, and `RewardInventory`. Duplicate results return the existing decision. Conflicting or indeterminate outcomes enter review with the holds intact. |
| `GET /transactions/{reference}/recovery` | Return the persisted claim, start, result, and reconciliation state only to the owning device over authenticated transport. Support recovery after ESP32 resets, Laravel restarts, reconnects, and credential rotation. |
| `POST /transactions/{reference}/cancel` | Use existing cancellation semantics before an outstanding physical actuation is possible. Preserve the holds and enter review if movement may have begun. |

Use `DispenserDevices::withCollectionAuthorization` before later sensitive operations. It rechecks the device credential, expiry, boot, student eligibility, and active card under locks. Use server-generated redemption and claim references. Store operation idempotency keys and outcomes atomically, and reject a reused key with different input. Expiry or RFID revocation stops new selections, claims, and starts. Allow the authenticated owning device to recover or report an already-recorded physical outcome after the student authorization expires. Reconcile uncertainty through the existing inventory manager flow.

### Firmware recovery and commissioning

Before moving a servo, future firmware must durably record the claim, redemption reference, and actuation intent in non-volatile storage. Do not move if this write fails. Persist a known physical result before sending it to Laravel. A repeated server command must never repeat physical movement. After reboot, recover the unresolved reference, consult the server, and retry only an already-recorded result. If physical movement might have occurred and the result is uncertain, keep the transaction for review. A reflective IR sensor timeout alone cannot establish non-delivery and must not release holds or refund points.

The Phase 9B sketch preserves connectivity and heartbeat testing. The Phase 9C sketch adds RFID authorization and cancellation with servo power and signals disconnected. Commissioning remains a future decision after the mechanism, safe motion, compartment mapping, reflective IR detection, and interruption handling have been verified.

For isolated device concurrency checks, run `php tests/Support/device-concurrency.php` with a local MariaDB provisioner. It uses the same restricted temporary schema and actual connection checks as the inventory and redemption suites.
