<?php

namespace App\Console\Commands;

use App\Services\DispenserDevices;
use DomainException;
use Illuminate\Console\Command;

final class RevokeDispenserDeviceToken extends Command
{
    protected $signature = 'device:revoke {identifier : Registered dispenser identifier}';

    protected $description = 'Revoke the current dispenser credential while keeping the device registration enabled';

    public function handle(DispenserDevices $devices): int
    {
        try {
            $devices->deactivate($this->argument('identifier'), disable: false);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Device credential revoked.');

        return self::SUCCESS;
    }
}
