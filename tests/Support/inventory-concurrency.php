<?php

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\Reward;
use App\Models\User;
use App\Services\RewardInventory;
use App\UserRole;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Support\IsolatedDatabase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

function inventoryApp(): Application
{
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    return $app;
}

function verify(bool $passed, string $message): void
{
    if (! $passed) {
        throw new RuntimeException($message);
    }
}

function fixtureConnection(Application $app): Connection
{
    $database = getenv('DB_DATABASE') ?: '';
    $user = getenv('DB_USERNAME') ?: '';
    verify(preg_match('/\Ataskbuddy_inventory_qa_([a-f0-9]{12})\z/D', $database, $match) === 1
        && $user === 'tb_inventory_'.$match[1], 'A restricted verifier database and account are required.');
    $connection = IsolatedDatabase::enforce($app, $database);
    $principal = $connection->getPdo()->query('SELECT CURRENT_USER()')->fetchColumn();
    verify(str_starts_with($principal, $user.'@'), 'The SQL account is outside the verifier grant.');
    $allowed = str_replace('_', '\_', $database);
    $grants = $connection->getPdo()->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    verify(count($grants) === 2, 'Expected only login and schema-specific grants.');
    foreach ($grants as $grant) {
        verify(str_contains($grant, 'GRANT USAGE ON *.*') || str_contains($grant, 'ON `'.$allowed.'`.*'),
            'The fixture SQL account has privileges outside its test schema.');
    }

    return $connection;
}

/** @param list<int> $quantities
 * @return list<string>
 */
function race(Connection $db, int $manager, array $quantities): array
{
    $workers = [];
    $ready = [];
    try {
        $db->beginTransaction();
        DispenserCompartment::query()->where('code', 'A')->lockForUpdate()->sole();

        foreach ($quantities as $quantity) {
            $marker = sys_get_temp_dir().DIRECTORY_SEPARATOR.'taskbuddy-inventory-ready-'.bin2hex(random_bytes(10));
            $ready[] = $marker;
            $worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $manager, (string) $quantity, $marker]);
            $worker->setTimeout(20);
            $workers[] = $worker;
            $worker->start();
        }
        $deadline = microtime(true) + 12;
        do {
            foreach ($workers as $worker) {
                verify($worker->isRunning(), 'A guarded inventory worker exited before the lock was released. '.trim($worker->getErrorOutput()));
            }
            clearstatcache();
            if (count(array_filter($ready, 'is_file')) === count($workers)) {
                break;
            }
            usleep(25_000);
        } while (microtime(true) < $deadline);
        verify(count(array_filter($ready, 'is_file')) === count($workers), 'The workers did not reach the inventory lock in time.');
        usleep(150_000);
        foreach ($workers as $worker) {
            verify($worker->isRunning(), 'A worker bypassed the compartment row lock.');
        }

        $db->commit();
        $results = [];
        foreach ($workers as $worker) {
            verify($worker->wait() === 0, 'A guarded inventory worker failed. '.trim($worker->getErrorOutput()));
            $results[] = trim($worker->getOutput());
        }
        sort($results);

        return $results;
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop(1);
            }
        }
        foreach ($ready as $marker) {
            if (is_file($marker)) {
                unlink($marker);
            }
        }
    }
}

function runSuite(): void
{
    $app = inventoryApp();
    $connection = fixtureConnection($app);
    $kernel = $app->make(Kernel::class);
    verify($kernel->call('migrate', ['--database' => $connection->getName(), '--force' => true, '--no-interaction' => true]) === 0, 'Test migrations failed.');
    verify(User::query()->count() === 0 && Reward::query()->count() === 0, 'The empty fixture was not isolated.');
    verify(DispenserCompartment::query()->orderBy('code')->pluck('code')->all() === ['A', 'B', 'C', 'D'], 'Compartment initialization failed.');

    $manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
    $reward = Reward::factory()->for($manager, 'creator')->create();
    $inventory = $app->make(RewardInventory::class);
    $inventory->configure($manager, 'A', $reward->id, 10, 2, true);

    verify(race($connection, $manager->id, [2, 3]) === ['ok', 'ok'], 'Parallel refill writes did not both succeed.');
    $firstPair = InventoryMovement::query()->where('type', InventoryMovementType::Restock)->orderBy('id')->get();
    verify($firstPair->count() === 2 && $firstPair[0]->stock_before === 0
        && $firstPair[0]->stock_after === $firstPair[1]->stock_before && $firstPair[1]->stock_after === 5,
        'The refill audit contains a lost update.');
    echo "Concurrent compatible refills: both saved; audited stock 0 to 5.\n";

    verify(race($connection, $manager->id, [4, 4]) === ['capacity', 'ok'], 'Competing refills exceeded capacity.');
    verify(DispenserCompartment::query()->where('code', 'A')->sole()->stock_quantity === 9
        && InventoryMovement::query()->where('type', InventoryMovementType::Restock)->count() === 3,
        'The capacity race did not produce the expected stock and audit.');
    echo "Concurrent capacity race: one saved, one rejected; recorded stock 9 of 10.\n";

    try {
        DispenserCompartment::query()->where('code', 'A')->update(['stock_quantity' => 11]);
        throw new RuntimeException('The database rejected no direct capacity breach.');
    } catch (QueryException) {
        echo "MariaDB rejected a direct out-of-range stock update.\n";
    }
    $inventory->record($manager, 'A', InventoryMovementType::Adjustment, -2, 'Verified physical count');
    verify(DispenserCompartment::query()->where('code', 'A')->sole()->stock_quantity === 7, 'The checked signed correction failed.');
    echo 'Signed correction saved with a matching movement. '.$connection->getPdo()->query('SELECT VERSION()')->fetchColumn().".\n";
}

function runWorker(int $managerId, int $quantity, string $marker): void
{
    $app = inventoryApp();
    fixtureConnection($app);
    $manager = User::query()->findOrFail($managerId);
    file_put_contents($marker, 'ready');

    try {
        $app->make(RewardInventory::class)->record($manager, 'A', InventoryMovementType::Restock, $quantity, 'Race fixture');
        echo 'ok';
    } catch (ValidationException $exception) {
        verify(isset($exception->errors()['quantity_delta']), 'An unexpected stock validation error occurred.');
        echo 'capacity';
    }
}

function runProvisioner(string $suiteScript = __FILE__): void
{
    $app = inventoryApp();
    $settings = $app['config']->get('database.connections.mariadb');
    verify(in_array($settings['host'], ['127.0.0.1', 'localhost'], true) && empty($settings['url']),
        'Use a local MariaDB configuration with no URL override.');
    $admin = new PDO("mysql:host=127.0.0.1;port={$settings['port']};dbname=information_schema;charset=utf8mb4",
        $settings['username'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    verify($admin->query('SELECT DATABASE()')->fetchColumn() === 'information_schema'
        && str_contains(strtolower($admin->query('SELECT VERSION()')->fetchColumn()), 'mariadb'), 'The admin connection is outside the provisioning schema.');

    $suffix = bin2hex(random_bytes(6));
    $database = 'taskbuddy_inventory_qa_'.$suffix;
    $user = 'tb_inventory_'.$suffix;
    $password = bin2hex(random_bytes(24));
    $principal = $admin->quote($user)."@'127.0.0.1'";
    $grant = str_replace('_', '\_', $database);
    $schemaCreated = false;
    $userCreated = false;

    try {
        $admin->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $schemaCreated = true;
        $admin->exec("CREATE USER {$principal} IDENTIFIED BY ".$admin->quote($password));
        $userCreated = true;
        $admin->exec("GRANT ALL PRIVILEGES ON `{$grant}`.* TO {$principal}");

        $suite = new Process([PHP_BINARY, $suiteScript, 'suite'], dirname(__DIR__, 2), [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => sys_get_temp_dir().DIRECTORY_SEPARATOR.$database.'-unused.php',
            'DB_CONNECTION' => 'mariadb',
            'DB_DATABASE' => $database,
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => (string) $settings['port'],
            'DB_SOCKET' => '',
            'DB_URL' => '',
            'DB_USERNAME' => $user,
            'DB_PASSWORD' => $password,
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ]);
        $suite->setTimeout(90);
        $exit = $suite->run();
        echo $suite->getOutput();
        verify($exit === 0, trim($suite->getErrorOutput()));
    } finally {
        if ($userCreated) {
            $admin->exec("DROP USER {$principal}");
        }
        if ($schemaCreated) {
            $admin->exec("DROP DATABASE `{$database}`");
        }
    }

    echo "Removed the temporary schema and its restricted SQL account.\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return;
}

try {
    match ($argv[1] ?? null) {
        'suite' => runSuite(),
        'worker' => runWorker((int) $argv[2], (int) $argv[3], $argv[4]),
        null => runProvisioner(),
        default => throw new RuntimeException('Unknown inventory verifier operation.'),
    };
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
