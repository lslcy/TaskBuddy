<?php

namespace App\Console\Commands;

use App\Services\DispenserDevices;
use DomainException;
use Illuminate\Console\Command;

final class DeactivateDispenserDevice extends Command
{
    protected $signature = 'device:disable {identifier : Registered dispenser identifier}';

    protected $description = 'Disable a dispenser and revoke its current credential';

    public function handle(DispenserDevices $devices): int
    {
        try {
            $devices->deactivate($this->argument('identifier'), disable: true);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Device disabled and credential revoked.');

        return self::SUCCESS;
    }
}
