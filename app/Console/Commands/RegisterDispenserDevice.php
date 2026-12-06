<?php

namespace App\Console\Commands;

use App\Services\DispenserDevices;
use DomainException;
use Illuminate\Console\Command;

final class RegisterDispenserDevice extends Command
{
    protected $signature = 'device:register {identifier : Stable dispenser identifier} {name : Human-readable device name}';

    protected $description = 'Register the shared dispenser without issuing credentials';

    public function handle(DispenserDevices $devices): int
    {
        try {
            $device = $devices->register($this->argument('identifier'), $this->argument('name'));
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Registered {$device->identifier}. Use device:token to provision its credential.");

        return self::SUCCESS;
    }
}
