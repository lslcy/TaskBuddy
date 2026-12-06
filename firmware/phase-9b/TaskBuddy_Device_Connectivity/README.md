# TaskBuddy Phase 9B connectivity

This sketch sends [device health and heartbeat](../../../README.md#dispenser-device-api) over verified HTTPS. It reports `maintenance` and leaves commissioning false. Disconnect servo power and signal leads during this test. USB power is sufficient. This sketch uses no RFID, display, button, sensor, or servo GPIO. Use the [Phase 9C sketch](../../phase-9c/TaskBuddy_Rfid_Collection/README.md) for the RFID and cancel-button test.

## 1. Check the Windows LAN

Use a private LAN you control or your personal hotspot. Run `ipconfig` to check the laptop address and confirm the ESP32's address on that network. The verified laptop address was `10.221.247.62` and the reported ESP32 address was `10.221.247.165`. Confirm that you control the network even if Windows labels the connection **Public**.

Press **Ctrl+C** in the PowerShell window running Laravel on Wi-Fi port 8000. The replacement Laravel listener uses `127.0.0.1:8000`.

The Windows inspection found Apache on all interfaces at ports 80 and 443 with `C:\xampp\htdocs` as its default document root, and MariaDB on all interfaces at port 3306. With the owner's approval, stop **Apache** in XAMPP and keep MariaDB on loopback. To correct a wildcard MariaDB listener, open the configuration below, set `bind-address=127.0.0.1` under `[mysqld]`, and restart XAMPP's **MySQL** module.

~~~powershell
notepad 'C:\xampp\mysql\bin\my.ini'
netstat -ano -p TCP | Select-String ':(8000|8443|3306|443|80)\s+.*LISTENING'
~~~

Verify MariaDB is listening on `127.0.0.1:3306` and the previous LAN HTTP listener is gone. Keep Apache's project root, phpMyAdmin, and database traffic off the LAN. No router port forwarding is needed.

## 2. Prepare certificates

The setup uses the installed OpenSSL and Node.js 24. The original laptop already has a public CA at `%LOCALAPPDATA%\TaskBuddy\phase-9b\ca.pem`. On a new laptop, or when the IP address or certificate changes, issue a certificate for the current Windows LAN IPv4.

~~~powershell
$lanIp = '10.221.247.62'
$state = Join-Path $env:LOCALAPPDATA 'TaskBuddy\phase-9b'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\firmware\phase-9b\New-DeviceTls.ps1 -LanIp $lanIp -StateDirectory $state
~~~

The execution policy applies only to that PowerShell process. The setup reuses an existing CA and verifies the chain and IPv4 SAN. Restart the proxy after issuing a new server certificate. Keep `ca.key`, `server.key`, and `proxy.key` in this private directory outside the repository. Use only the public `ca.pem` on the ESP32. Windows trust-store changes are unnecessary.

## 3. Start Laravel and HTTPS

From the project root, open a PowerShell window for Laravel. The process-only settings leave `.env` intact. The dedicated cache path avoids any existing cached configuration.

~~~powershell
$state = Join-Path $env:LOCALAPPDATA 'TaskBuddy\phase-9b'
$env:APP_CONFIG_CACHE = Join-Path $state 'phase9b-config-cache.php'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8000'
$env:DEVICE_ALLOW_LOOPBACK_HTTP = 'false'
$env:DEVICE_HTTPS_PROXY_KEY_FILE = Join-Path $state 'proxy.key'
php artisan serve --host=127.0.0.1 --port=8000 --tries=0 --no-reload
~~~

Start the device listener from a second PowerShell window at the project root.

~~~powershell
$lanIp = '10.221.247.62'
$espIp = '10.221.247.165'
$state = Join-Path $env:LOCALAPPDATA 'TaskBuddy\phase-9b'
node .\firmware\phase-9b\device-https.mjs $lanIp $espIp $state
~~~

The proxy binds only to the chosen private IPv4 and accepts the ESP32 and the Windows host itself. It serves device health, heartbeat, RFID scan, and collection cancellation over TLS 1.2 or later, with Laravel on IPv4 loopback. Laravel accepts the forwarded scheme only for these routes from a loopback socket with the correct proxy key. The proxy rejects incoming forwarding headers and other paths. The Phase 9B sketch continues to send health and heartbeat only.

Verify TLS from the Windows laptop without a device credential. HTTP **401** means the certificate was trusted and the API is reachable.

~~~powershell
$healthUrl = 'https://{0}:8443/api/v1/device/health' -f $lanIp
curl.exe --noproxy '*' --cacert (Join-Path $state 'ca.pem') -i $healthUrl
~~~

If Windows Firewall blocks the ESP32, review the proposed rule below before running it in **elevated PowerShell** on your own network. It limits Node TCP 8443 to the exact Wi-Fi interface, laptop IP, and ESP32 IP. The example uses the observed **Public** profile. Use `-Profile Private` if that is the active profile. [Microsoft Firewall rule syntax](https://learn.microsoft.com/powershell/module/netsecurity/new-netfirewallrule)

~~~powershell
New-NetFirewallRule -Name 'TaskBuddy-Phase9B-ESP32-8443' -DisplayName 'TaskBuddy ESP32 HTTPS 8443' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8443 -LocalAddress '10.221.247.62' -RemoteAddress '10.221.247.165' -InterfaceAlias 'Wi-Fi' -Profile Public -Program (Get-Command node.exe).Source
~~~

To remove that rule after testing, use `Remove-NetFirewallRule -Name 'TaskBuddy-Phase9B-ESP32-8443'` in the elevated shell.

## 4. Provision the device deliberately

Check which database Laravel uses before provisioning. Use a separate QA database for practice.

~~~powershell
php artisan device:register classroom-01 "Classroom Dispenser"
php artisan device:token classroom-01
~~~

Skip registration if that identifier exists. Registration starts enabled and uncommissioned. The token command displays a new credential once and replaces any previous token. A disabled device requires `php artisan device:token classroom-01 --enable`. Keep commissioning false. Use `php artisan device:revoke classroom-01` to revoke a credential while retaining the registration, or `php artisan device:disable classroom-01` to disable the device and revoke the token.

## 5. Configure the ESP32

Open `TaskBuddy_Device_Connectivity.ino` in Arduino IDE. Select **esp32 by Espressif Systems 3.3.12**, **ESP32 Dev Module**, **Core Debug Level → None**, and **Upload Speed → 115200**. Wi-Fi, HTTPClient, WiFiClientSecure, SNTP, and timers come with the core. [ESP32 board menu](https://docs.espressif.com/projects/arduino-esp32/en/latest/guides/tools_menu.html) · [NetworkClientSecure](https://github.com/espressif/arduino-esp32/tree/3.3.12/libraries/NetworkClientSecure)

1. Copy `secrets.example.h` to `secrets.h`. Edit the ignored copy with the Wi-Fi SSID and password, device token, and Windows LAN IP and HTTPS port.
2. Copy `local_ca.example.h` to `local_ca.h`. Paste the full public `ca.pem` between the raw-string delimiters with its BEGIN and END CERTIFICATE lines. The Windows address in `secrets.h` must match the certificate SAN.
3. Set `TASKBUDDY_NTP_HOST` to a reachable SNTP source. The example uses `pool.ntp.org`. On an offline LAN, use the private IP of an accurate router or NAS NTP server already serving UDP 123. Enter `192.168.1.1` only if that router actually serves time. TLS waits for a successful time sync, including after Wi-Fi reconnects. [Espressif SNTP guidance](https://docs.espressif.com/projects/esp-idf/en/stable/esp32/api-reference/system/system_time.html)
4. Click **Verify**. For the manual hardware test, disconnect servo power and signals, choose the ESP32 serial port, upload intentionally, and open Serial Monitor at **115200 baud**.

The ignored headers are compiled into the firmware. Anyone who can extract unprotected ESP32 flash or read the build binary can recover those credentials. Keep the board, private headers, and build outputs private. Revoke the token if exposure is suspected.

## 6. Check live monitoring

Sign in as an inventory manager on the laptop and open `http://127.0.0.1:8000/teacher/dispenser`. Status cards update every 10 seconds while the tab is visible. **Refresh status** also reloads the device activity timeline.

Expected Serial Monitor output includes these messages.

~~~text
TaskBuddy 0.9.2-connectivity | connectivity only | maintenance
Connecting Wi-Fi...
Wi-Fi connected.
Synchronizing UTC clock...
UTC clock synchronized.
Health HTTP 200.
Heartbeat HTTP 200.
~~~

A heartbeat repeats about every 30 seconds. Confirm **Never connected → Online**, firmware `0.9.2-connectivity`, operation **Maintenance**, and **Not commissioned**. Disconnect ESP32 Wi-Fi or USB and leave the monitor open. At 90 seconds after the last heartbeat, the next status refresh shows **Offline**. Reconnect the ESP32 and confirm **Online** returns. A disabled registration shows **Disabled**.

| Symptom | Check |
| --- | --- |
| Clock sync times out | Verify that the NTP server responds on UDP 123 and has accurate UTC time. |
| HTTPS transport error | Verify CA PEM, Windows IP SAN, port, device clock, and listener. Fix verification failures in the configuration. |
| HTTP 401 or 403 | Verify the token, enabled registration, and permitted ESP32 IP. The sketch pauses API calls until restart. |
| HTTP 429 | The sketch waits for `Retry-After`. Transient failures use retry backoff up to 60 seconds. |
| HTTP 502 | Verify Laravel is running on the configured loopback port and uses the same proxy key file. |

Press **Ctrl+C** in both server windows when finished. Keep the standalone hardware sketch for later mechanical work.
