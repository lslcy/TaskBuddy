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

Phase 9 should authenticate and authorize the device separately from RFID lookup. The internal service can find a website reservation or reserve from a physical selection after device authorization. Use a stable claim UUID for retries. A successful first `startDispensing` call is the only one that can authorize actuation. The device must also persist the redemption reference and its local result before retrying or rebooting. A lost response or uncertain outcome requires reconciliation, and a retry must never trigger another actuation.

### Isolated verification

Laravel feature tests verify an in-memory SQLite connection before running migrations. Browser fixtures use a dedicated temporary SQLite file and verify it before fixture writes and each browser request. Run `php tests/Support/inventory-concurrency.php` or `php tests/Support/redemption-concurrency.php` for local MariaDB race checks. The scripts provision a random temporary schema and a SQL account restricted to that schema. Every fixture process and worker verifies the database and account before use.
