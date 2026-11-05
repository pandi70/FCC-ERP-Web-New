<?php

namespace Modules\Bom\Console;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Modules\Bom\Services\MasterImporter;
use Modules\Bom\Support\BomMasters;

/** For exports too large to upload: php artisan bom:import part-numbers D:\exports\PartNumDetailMaster.csv */
class ImportMaster extends Command
{
    protected $signature = 'bom:import {master : part-codes, material-codes, batch-codes, part-numbers, trees, clusters or reference} {file} {--list= : reference list, e.g. pin or material_group}';

    protected $description = 'Import an old BOM master table from an Excel or CSV export (old column names in row 1)';

    public function handle(MasterImporter $importer): int
    {
        $master = $this->argument('master');
        if (! array_key_exists($master, BomMasters::importable())) {
            $this->error("Unknown master {$master}. Use one of: ".implode(', ', array_keys(BomMasters::importable())));

            return self::FAILURE;
        }
        if (! is_file($this->argument('file'))) {
            $this->error('File not found: '.$this->argument('file'));

            return self::FAILURE;
        }

        try {
            $r = $importer->import($master, $this->argument('file'), $this->option('list'));
        } catch (ValidationException $e) {
            $this->error(implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }
        $this->info("{$r['source']}: {$r['rows']} row(s), {$r['created']} created, {$r['updated']} updated, {$r['skipped']} skipped, {$r['truncated']} value(s) shortened.");
        foreach ($r['errors'] as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
