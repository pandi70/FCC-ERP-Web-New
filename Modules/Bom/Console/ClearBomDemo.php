<?php

namespace Modules\Bom\Console;

use Database\Seeders\DemoBomSeeder;
use Illuminate\Console\Command;

/** Removes the sample BOM data that DemoBomSeeder makes (every row starts with DEMO). */
class ClearBomDemo extends Command
{
    protected $signature = 'bom:demo-clear';

    protected $description = 'Remove the sample BOM data (DEMO rows)';

    public function handle(): int
    {
        DemoBomSeeder::clear();
        $this->info('Sample BOM data removed.');

        return self::SUCCESS;
    }
}
