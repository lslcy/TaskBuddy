<?php

use App\Models\PointWallet;
use App\Models\RfidCard;
use App\Models\User;
use App\Services\Redemptions;
use App\UserRole;
use Illuminate\Support\Str;

require __DIR__.'/reward-browser.php';

try {
    $app = rewardBrowserApplication();
    $manager = User::query()->where('email', 'teacher@inventory.test')->sole();
    $student = User::query()->where('email', 'student@inventory.test')->sole();

    RfidCard::factory()->for($student, 'student')->for($manager, 'registrar')->active()->create();
    $reviewStudent = User::factory()->create(['name' => 'Sam Reyes', 'role' => UserRole::Student]);
    PointWallet::factory()->for($reviewStudent, 'student')->create(['balance' => 120]);
    $card = RfidCard::factory()->for($reviewStudent, 'student')->for($manager, 'registrar')->active()->create();
    $redemptions = $app->make(Redemptions::class);
    $record = $redemptions->reserveWebsite($reviewStudent, 'B', (string) Str::uuid());
    $key = (string) Str::uuid();
    $redemptions->claim($record->reference, $card->uid, $key);
    $redemptions->markUncertain($record->reference, $key, 'Collection outcome was not verified in this isolated fixture.');

    echo "Guarded redemption browser fixture ready.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
