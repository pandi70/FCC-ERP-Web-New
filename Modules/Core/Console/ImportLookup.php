<?php

namespace Modules\Core\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\LookupValue;
use Modules\Core\Services\LookupService;
use Throwable;

/**
 * Imports one lookup list from a CSV export of its legacy table, e.g.
 *   php artisan fcc:import-lookup croe_design_std CROEDesignStdMaster.csv --id=Sno --name=Description
 *   php artisan fcc:import-lookup currency CurrencyMaster.csv --id=Sno --name=CurrencyType --meta=code:Code --meta=sales_rate:sales
 * Values are matched on (list, id), so it is safe to run again.
 */
class ImportLookup extends Command
{
    protected $signature = 'fcc:import-lookup
                            {list : Lookup list key from Modules/Core/config/lookups.php}
                            {file : CSV or tab-separated export with header row}
                            {--id= : Column holding the numeric id used by old documents}
                            {--name= : Column holding the display text}
                            {--meta=* : Extra field as field:column, e.g. --meta=sales_rate:sales}
                            {--dry-run : Check the file without saving anything}';

    protected $description = 'Import one lookup list from the old SQL Server ERP';

    public function handle(LookupService $lookups): int
    {
        $list = $this->argument('list');
        if (! $lookups->exists($list)) {
            $this->error("Unknown lookup list [{$list}]. Known lists: ".implode(', ', array_keys($lookups->definitions())));

            return self::FAILURE;
        }

        $idColumn = strtolower((string) $this->option('id'));
        $nameColumn = strtolower((string) $this->option('name'));
        if ($idColumn === '' || $nameColumn === '') {
            $this->error('Please give --id and --name (the column names in the file).');

            return self::FAILURE;
        }

        $allowedFields = array_keys($lookups->definition($list)['fields'] ?? []);
        $meta = [];
        foreach ($this->option('meta') as $pair) {
            [$field, $column] = array_pad(explode(':', $pair, 2), 2, null);
            if (! in_array($field, $allowedFields, true) || $column === null) {
                $this->error("--meta={$pair} is not valid. Fields for this list: ".(implode(', ', $allowedFields) ?: 'none'));

                return self::FAILURE;
            }
            $meta[$field] = strtolower($column);
        }

        $saved = 0;
        $problems = [];
        DB::beginTransaction();

        try {
            activity()->withoutLogging(function () use ($list, $idColumn, $nameColumn, $meta, &$saved, &$problems) {
                foreach (CsvReader::rows($this->argument('file')) as $line => $row) {
                    foreach ([$idColumn, $nameColumn] as $column) {
                        if (! array_key_exists($column, $row)) {
                            throw new \RuntimeException("Column \"{$column}\" not found in the file. Columns: ".implode(', ', array_keys($row)));
                        }
                    }

                    $id = $row[$idColumn];
                    if ($id === null || ! ctype_digit($id) || (int) $id < 1) {
                        $problems[] = "Line {$line}: id \"{$id}\" is not a positive whole number - skipped";

                        continue;
                    }
                    if ($row[$nameColumn] === null) {
                        $problems[] = "Line {$line}: empty name for id {$id} - skipped";

                        continue;
                    }

                    $value = LookupValue::query()->firstOrNew(['list' => $list, 'legacy_id' => (int) $id]);
                    $value->name = mb_substr($row[$nameColumn], 0, 255);
                    $value->sort_order = $value->sort_order ?? 0;
                    $value->is_active = $value->is_active ?? true;
                    $value->meta = $meta === [] ? null : array_map(fn ($column) => $row[$column] ?? null, $meta);
                    $value->save();
                    $saved++;
                }
            });

            $this->option('dry-run') ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $lookups->forget($list);
        foreach ($problems as $problem) {
            $this->warn($problem);
        }
        $this->info(($this->option('dry-run') ? '[Dry run - nothing saved] ' : '')."{$saved} values imported into {$list}, warnings ".count($problems).'.');

        return self::SUCCESS;
    }
}
