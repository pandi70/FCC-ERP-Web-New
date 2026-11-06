<?php

namespace Modules\Mrp\Console;

use Illuminate\Console\Command;
use Modules\Mrp\Services\MrpRunner;

/** Runs MRP for a unit; the scheduler runs it nightly, as the old program did once a day. */
class RunMrp extends Command
{
    protected $signature = 'mrp:run {--unit=1}';

    protected $description = 'Run MRP: shortages and indents';

    public function handle(MrpRunner $runner): int
    {
        $run = $runner->run((int) $this->option('unit'), 'scheduler');
        $this->info("{$run->serials} serials, {$run->shortage_rows} shortage rows, {$run->indent_parts} parts to indent, {$run->to_order_qty} to order.");

        return self::SUCCESS;
    }
}
