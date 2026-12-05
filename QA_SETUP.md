# TaskBuddy QA setup on Windows

Each tester runs their own copy on their laptop with their own MariaDB database, app key, and test passwords. A public GitHub link is enough to get the source. Use fictional student information and files during QA.

## 1. Install the software

| Software | Version or setup |
| --- | --- |
| Windows | Windows 10 or 11, 64-bit |
| XAMPP and MariaDB | Use the MariaDB server from XAMPP's **MySQL** module. This setup was verified with MariaDB 10.11.19. [XAMPP downloads](https://www.apachefriends.org/download.html) |
| PHP CLI | PHP 8.4.1 or newer in the 8.4 or 8.5 series. The locked Symfony packages require at least 8.4.1. Use PHP 8.5 to match the verified PHP 8.5.13 setup. The standard Windows XAMPP download bundles PHP 8.2 or older. Install a supported CLI build separately if needed, and continue to use XAMPP for the database. [PHP for Windows](https://windows.php.net/download/) |
| Composer | Composer 2.x. Point the Windows installer at the same supported `php.exe` you use from PowerShell. Verified with 2.9.3. [Composer installer](https://getcomposer.org/download/) |
| Node.js and npm | Recommended Node.js 24 LTS and its bundled npm. Verified with Node.js 24.13.0 and npm 11.6.2. [Node.js downloads](https://nodejs.org/en/download) |
| Git for Windows | Needed for cloning and pulling updates. The ZIP option works without Git. [Git for Windows](https://gitforwindows.org/) |

Open a new PowerShell window after installing these tools.

~~~powershell
where.exe php
php -v
php --ini
php -m
composer --version
node --version
npm.cmd --version
~~~

If the first `php.exe` shown by `where.exe php` is XAMPP's PHP 8.2, put your supported PHP CLI directory ahead of XAMPP in the Windows `Path` and reopen PowerShell. For example, use `$env:Path = "C:\tools\php85;$env:Path"` to update just the current window if that is where you installed PHP. Apache is optional. Laravel will use the PHP CLI selected in PowerShell.

Use `php --ini` to locate the CLI's loaded `php.ini`. If a standalone PHP installation has no loaded configuration, copy its `php.ini-development` to `php.ini`, then set `extension_dir = "ext"`. Run `php -m` after changes.

- Laravel and Composer need `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `PDO`, `Phar`, `session`, `tokenizer`, and the XML extensions including `xml` and `xmlwriter`. Several are built into the Windows PHP binary.
- Enable `pdo_mysql` for MariaDB and `pdo_sqlite` for automated tests. Enable `zip` so Composer can extract dependency archives. In `php.ini`, remove the leading `;` from extension lines such as `extension=pdo_mysql` and `extension=zip`.

## 2. Get the source and install dependencies

Open PowerShell in a parent folder you own, such as Documents. Once the project repository is public, you can clone from the link shared by the project owner. [Cloning a repository](https://docs.github.com/en/repositories/creating-and-managing-repositories/cloning-a-repository)

~~~powershell
git clone https://github.com/lslcy/TaskBuddy.git TaskBuddy-QA
cd TaskBuddy-QA
~~~

For a ZIP, open the same GitHub repository, select **Code → Download ZIP**, extract the whole archive, and open PowerShell in the extracted folder containing `artisan`. `git pull` is available for clones. ZIP users download an updated archive when the group publishes changes.

~~~powershell
composer install --prefer-dist
composer check-platform-reqs
npm.cmd ci
~~~

These use `composer.lock` and `package-lock.json`. The first installation requires internet access for downloads. Use the commands in this guide to configure MariaDB before migrating.

## 3. Create the separate QA database

Open the XAMPP Control Panel and start **MySQL**. The example uses port `3306`. Use the listed port if that differs. Start **Apache** too if you want to use phpMyAdmin through the **Admin** button.

Open phpMyAdmin's **SQL** tab while signed in as your local database administrator, or open the MariaDB command line from PowerShell and enter your local administrator password when prompted. If this local XAMPP administrator has a blank password, press Enter.

~~~powershell
& 'C:\xampp\mysql\bin\mysql.exe' --host=127.0.0.1 --port=3306 --user=root --password
~~~

Run the following SQL once. Replace the placeholder with your own random database password before running it. Keep the backslash in the `GRANT` statement so the underscore is treated literally. If the database or SQL account already exists, check who owns it before proceeding.

~~~sql
CREATE DATABASE taskbuddy_qa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'taskbuddy_qa_user'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_YOUR_OWN_RANDOM_PASSWORD';
GRANT ALL PRIVILEGES ON `taskbuddy\_qa`.* TO 'taskbuddy_qa_user'@'127.0.0.1';
~~~

The database starts empty. Artisan migrations create the tables and initialize four empty compartment rows. The QA seeder populates the tables separately. Existing developer accounts and records do not travel with a Git clone or ZIP.

## 4. Configure the environment and migrate

In your QA project folder, create a local configuration file. If you already have a QA `.env`, edit it in place and keep its app key.

~~~powershell
Copy-Item .env.example .env
notepad .env
~~~

Set the following values in the file, replacing the existing lines. Use the password you chose for the SQL user. Leave `APP_KEY=` empty on the first installation. Leave the other copied settings in place.

~~~dotenv
APP_NAME=TaskBuddy
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=taskbuddy_qa
DB_USERNAME=taskbuddy_qa_user
DB_PASSWORD="REPLACE_WITH_YOUR_OWN_RANDOM_PASSWORD"
~~~

Keep `.env` private. Use the same `127.0.0.1` URL throughout QA to keep the session cookie on a consistent host. A pre-existing `DB_URL` or `DB_*` environment variable in your shell can take precedence over the file.

~~~powershell
php artisan config:clear
php artisan key:generate
php artisan migrate
php artisan migrate:status
~~~

Run `key:generate` only when setting up a new QA copy. Before migrating, verify that `DB_DATABASE` is `taskbuddy_qa`. After migrating, the status should show each migration as **Ran**. For later updates, pull or extract the new source and run `php artisan migrate` again.

## 5. Generate local logins and sample data

From the same folder, run the full QA seeder once for a ready-to-test dataset.

~~~powershell
php artisan db:seed --class=TaskBuddyQaSeeder
~~~

Copy the generated passwords from the terminal into a private place immediately. The seeder prints them once, after the data is committed. Running the seeder again keeps the existing records and passwords. Use the Teacher or Student selector when logging in.

| Role | Email | Starting scenario |
| --- | --- | --- |
| Teacher | `inventory.teacher@qa.taskbuddy.test` | Morgan Vale. Two roster students, a draft, a published task, and inventory permissions |
| Teacher | `classroom.teacher@qa.taskbuddy.test` | Rowan Finch. A separate roster and published assignment, with view-only inventory access |
| Student | `avery.student@qa.taskbuddy.test` | Avery Brook. Approved submission, earned points with a ledger entry, and a fictional active RFID card |
| Student | `jules.student@qa.taskbuddy.test` | Jules Reed. A submission awaiting review and a fictional RFID request awaiting confirmation |
| Student | `riley.student@qa.taskbuddy.test` | Riley Frost. A separate roster with an assignment to submit |

The starting inventory includes a stocked item, a low-stock item, an out-of-stock item, and a disabled compartment. Stock movements reconcile to the recorded quantities. The QA seeder requires both `APP_ENV=local` and an active MariaDB connection to `taskbuddy_qa`. Run it before configuring the compartments yourself. A repeat run preserves your QA changes, including password changes and permission changes.

For a minimal dataset, you can instead run the existing development seeder **after verifying the QA database configuration**. It uses the database selected by Laravel and creates a separate starter pair with a roster, profile, and wallet.

~~~powershell
php artisan db:seed --class=TaskBuddyDevelopmentSeeder
~~~

Use `teacher@taskbuddy.test` and `student@taskbuddy.test` with the passwords printed on initial creation. The full QA seeder already supplies its own accounts. The starter pair is optional.

### Change inventory permissions locally

The inventory teacher starts with permission. You can grant the permission to the classroom teacher and later revoke it to test the role difference.

~~~powershell
php artisan inventory:permission grant classroom.teacher@qa.taskbuddy.test
php artisan inventory:permission revoke classroom.teacher@qa.taskbuddy.test
~~~

For the optional starter pair, substitute `teacher@taskbuddy.test`.

## 6. Build and start the website

Build the local styles, scripts, fonts, and images, then run Laravel's server from the QA project folder.

~~~powershell
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
~~~

Keep the terminal open and visit [TaskBuddy on this laptop](http://127.0.0.1:8000). Vite's build supplies the frontend assets without a separate dev server. Rebuild after pulling changes that affect the frontend.

### Run the scheduler for expiry tests

Open a second PowerShell window in the same QA project folder.

~~~powershell
php artisan schedule:list
php artisan schedule:work
~~~

Leave it running while checking automatic reservation expiry. The default reservation window is five minutes. For an immediate check of records already due for expiry, run `php artisan redemptions:expire` in a separate terminal. Press **Ctrl+C** in each server or scheduler window when finished.

### Test without ESP32 hardware

The web QA flows cover sign-in, roster and task management, submissions, approval, point awards, RFID registration and confirmation on the website, inventory, and reward reservation, cancellation, and expiry. Avery's seeded points and active card support a reservation from the Rewards Store. ESP32 authentication and device APIs, physical card scans, motor actuation, LDR sensing, and real delivery confirmation are outside this QA release. Seeded RFID IDs and inventory are fictional.

### Run the automated tests

~~~powershell
php artisan config:clear
php artisan test
~~~

The automated suite uses a verified in-memory SQLite database. It works independently of the QA MariaDB data and requires `pdo_sqlite`.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| `SQLSTATE[HY000] [2002]` or connection refused | Start **MySQL** in XAMPP. Confirm its port and keep `DB_HOST=127.0.0.1`. Use `Test-NetConnection 127.0.0.1 -Port 3306` in PowerShell to check the example port. |
| `Access denied` or `Unknown database` | Check the QA database name, database user, password, host, and grants. These are MariaDB credentials. The passwords printed by the seeder are for website sign-in. Run `php artisan config:clear` after editing `.env`. |
| `could not find driver` | Run `php --ini` and enable `pdo_mysql` for the site or `pdo_sqlite` for the automated tests in that CLI configuration. |
| Composer reports an incompatible PHP version or missing extension | Check `where.exe php`, `php -v`, and `php -m`. Use the supported PHP CLI and enable the extension named by Composer. |
| PowerShell blocks `npm.ps1` | Use `npm.cmd ci` and `npm.cmd run build`. |
| Vite manifest missing, or styles fail to load | Run `npm.cmd ci` and `npm.cmd run build` from the QA folder. A stale `public/hot` from a past Vite dev server can redirect asset requests to that server. Remove that local marker after the dev server stops, then reload. |
| Page expired (419) or missing app key | Use the exact URL configured in `APP_URL`, reload the login page, and clear cookies for that local site if needed. If `APP_KEY` is empty on an initial setup, run `php artisan key:generate`. If tables such as `sessions` are missing, run the migrations. |
| QA seeder refuses to run | Check that `APP_ENV=local` and Laravel actually connects to `taskbuddy_qa`. Run `php artisan config:clear` and `php artisan migrate:status`. For a first seed, leave the four migrated compartments empty and keep the sample email addresses unused. |
| Login fails or the seeder reports accounts already exist | Choose the account's role and the password printed on creation. An existing installation keeps its passwords when reseeded. Switch roles by logging out or opening a separate private browser window. |
| Port 8000 already in use | Choose another local port, such as 8001, in both `APP_URL` and `php artisan serve --host=127.0.0.1 --port=8001`, then clear the configuration cache and restart the server. |

Share the page, the role, the steps to reproduce, and what appeared when reporting a QA issue. Keep generated passwords, database credentials, RFID data from real cards, and private attachments out of public reports.
