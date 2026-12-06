<?php

namespace App\Console\Commands;

use App\Services\DispenserDevices;
use DomainException;
use Illuminate\Console\Command;

final class IssueDispenserDeviceToken extends Command
{
    protected $signature = 'device:token {identifier : Registered dispenser identifier}
        {--enable : Re-enable the device and issue a new credential}';

    protected $description = 'Issue or rotate a dispenser credential and display it once';

    public function handle(DispenserDevices $devices): int
    {
        try {
            $token = $devices->issueToken($this->argument('identifier'), (bool) $this->option('enable'));
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Store this token securely. It is shown only now.');
        $this->line($token);

        return self::SUCCESS;
    }
}
