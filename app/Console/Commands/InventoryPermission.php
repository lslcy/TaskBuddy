<?php

namespace App\Console\Commands;

use App\Models\User;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InventoryPermission extends Command
{
    protected $signature = 'inventory:permission {action : grant or revoke} {email : An existing teacher email}';

    protected $description = 'Grant or revoke the inventory-management permission for a teacher';

    public function handle(): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['grant', 'revoke'], true)) {
            $this->error('Use grant or revoke.');

            return self::INVALID;
        }

        $teacher = User::query()->where('role', UserRole::Teacher)
            ->where('email', Str::lower(trim($this->argument('email'))))->first();

        if ($teacher === null) {
            $this->error('No existing teacher matches that email.');

            return self::FAILURE;
        }

        $teacher->can_manage_inventory = $action === 'grant';
        $teacher->saveOrFail();
        $this->info($action === 'grant' ? 'Inventory permission granted.' : 'Inventory permission revoked.');

        return self::SUCCESS;
    }
}
