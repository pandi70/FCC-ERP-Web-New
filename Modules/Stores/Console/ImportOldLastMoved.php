<?php

namespace Modules\Stores\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger starts at the opening balance, so non moving stock needs each part's last movement from the old ERP.
 * Reads {folder}/LastMoved.csv with columns partnum, last_moved (from the old dbo.Prodledger). Safe to run again.
 */
class ImportOldLastMoved extends Command
{
    protected $signature = 'stores:import-old-last-moved {folder} {--unit=1}';

    protected $description = 'Import the last movement date of each stocked part from the old ERP';

    public function handle(): int
    {
        $unit = (int) $this->option('unit');
        $count = 0;
        foreach (CsvReader::rows(rtrim($this->argument('folder'), '/\\').'/LastMoved.csv') as $r) {
            $date = trim((string) ($r['last_moved'] ?? ''));
            $count += DB::table('str_stock')->where('unit', $unit)->where('part_number', trim($r['partnum']))->update(['last_moved_on' => $date === '' ? null : Carbon::parse($date)->toDateString()]);
        }
        $this->info("Last movement date set on {$count} parts.");

        return self::SUCCESS;
    }
}
