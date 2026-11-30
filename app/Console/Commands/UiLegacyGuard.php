<?php

namespace App\Console\Commands;

use App\Support\LegacyGuard;
use Illuminate\Console\Command;

class UiLegacyGuard extends Command
{
    protected $signature = 'ui:legacy-guard';

    protected $description = 'Write resources/css/legacy-guard.css from the admin kit';

    public function handle(): int
    {
        file_put_contents(resource_path(LegacyGuard::PATH), LegacyGuard::build());
        $this->info('Written '.LegacyGuard::PATH);

        return self::SUCCESS;
    }
}
