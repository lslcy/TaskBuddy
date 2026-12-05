<?php

namespace App\Console\Commands;

use App\Services\Redemptions;
use Illuminate\Console\Command;

class ExpireRedemptions extends Command
{
    protected $signature = 'redemptions:expire';

    protected $description = 'Expire unclaimed reservations and flag overdue physical claims for review';

    public function handle(Redemptions $redemptions): int
    {
        $count = $redemptions->expireDue();
        $this->info("Redemptions updated: {$count}.");

        return self::SUCCESS;
    }
}
