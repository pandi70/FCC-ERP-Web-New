<?php

namespace Modules\Core\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Imports the employee master from a CSV export of SVMASTER.EmployeeT
 * (Empcode, Empname, Empdesg, Department, EmpEmail, EmpMobileno, Resign). Matched on empcode, so safe to run again.
 *   php artisan fcc:import-employees EmployeeT.csv
 */
class ImportEmployees extends Command
{
    protected $signature = 'fcc:import-employees {file : CSV export of EmployeeT with header row}';

    protected $description = 'Import the employee master (name, designation, email) from the old ERP';

    public function handle(): int
    {
        $text = fn ($v, int $max) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $count = 0;
        foreach (CsvReader::rows($this->argument('file')) as $row) {
            $code = trim((string) ($row['empcode'] ?? ''));
            if ($code === '') {
                continue;
            }
            DB::table('employees')->updateOrInsert(['empcode' => $code], [
                'name' => $text($row['empname'] ?? null, 60) ?? $code, 'designation' => $text($row['empdesg'] ?? null, 60),
                'department' => $text($row['department'] ?? null, 60), 'email' => $text($row['empemail'] ?? null, 80),
                'mobile' => $text($row['empmobileno'] ?? null, 15), 'resigned' => in_array(strtolower(trim((string) ($row['resign'] ?? ''))), ['1', 'true'], true),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $count++;
        }
        $this->info("{$count} employees imported.");

        return self::SUCCESS;
    }
}
