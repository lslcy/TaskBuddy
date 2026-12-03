<?php

use App\InventoryMovementType;
use App\Models\PointWallet;
use App\Models\Reward;
use App\Models\User;
use App\Services\RewardInventory;
use App\UserRole;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Tests\Support\IsolatedDatabase;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

function rewardBrowserApplication(?string $publicPath = null): Application
{
    $database = getenv('DB_DATABASE') ?: '';
    IsolatedDatabase::assertAllowedTarget($database);
    if (basename($database) !== 'browser.sqlite') {
        throw new LogicException('The browser requires a dedicated temporary SQLite file.');
    }

    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    if ($publicPath !== null) {
        $app->usePublicPath($publicPath);
    }
    $app->make(Kernel::class)->bootstrap();
    IsolatedDatabase::enforce($app, $database);
    $app['config']->set('filesystems.disks.public.root', dirname($database).DIRECTORY_SEPARATOR.'uploads');

    return $app;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        $app = rewardBrowserApplication();
        $kernel = $app->make(Kernel::class);
        if ($kernel->call('migrate', ['--database' => 'sqlite', '--force' => true, '--no-interaction' => true]) !== 0) {
            throw new RuntimeException('The browser database migrations failed.');
        }
        if (User::query()->exists() || Reward::query()->exists()) {
            throw new LogicException('The browser fixture must start empty.');
        }

        $teacher = User::factory()->create([
            'name' => 'Jamie Rivera', 'email' => 'teacher@inventory.test', 'password' => getenv('TASKBUDDY_QA_TEACHER'),
            'role' => UserRole::Teacher, 'can_manage_inventory' => true,
        ]);
        $student = User::factory()->create([
            'name' => 'Alex Cruz', 'email' => 'student@inventory.test', 'password' => getenv('TASKBUDDY_QA_STUDENT'),
            'role' => UserRole::Student,
        ]);
        PointWallet::factory()->for($student, 'student')->create(['balance' => 65]);

        $inventory = $app->make(RewardInventory::class);
        $fixtures = [
            ['A', 'Pocket Notebook', 'A pocket-size notebook for quick ideas and study notes.', 28, 12, 6],
            ['B', 'Watercolor Set', 'A compact palette for your next art project.', 90, 8, 2],
            ['C', 'Star Sticker Pack', 'Gold and orange stars for planners and notebooks.', 15, 16, 0],
        ];
        foreach ($fixtures as [$code, $name, $description, $cost, $capacity, $quantity]) {
            $reward = Reward::factory()->for($teacher, 'creator')->create([
                'name' => $name, 'description' => $description, 'points_cost' => $cost,
            ]);
            $inventory->configure($teacher, $code, $reward->id, $capacity, 2, true);
            if ($quantity > 0) {
                $inventory->record($teacher, $code, InventoryMovementType::Restock, $quantity, 'Initial count');
            }
        }

        echo "Guarded browser fixture ready.\n";
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
