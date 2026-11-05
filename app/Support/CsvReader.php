<?php

namespace App\Support;

use Generator;
use RuntimeException;

/**
 * Reads CSV / tab-separated exports from the old SQL Server ERP.
 * The first row must hold column names; they are matched case-insensitively.
 */
class CsvReader
{
    /**
     * @return Generator<int, array<string, string|null>> line number => [lowercase column => value]
     */
    public static function rows(string $path): Generator
    {
        if (! is_readable($path)) {
            throw new RuntimeException("Cannot read file {$path}");
        }

        $handle = fopen($path, 'r');
        $first = fgets($handle);
        if ($first === false) {
            fclose($handle);

            return;
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first); // strip UTF-8 BOM
        $delimiter = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',';
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(rtrim($first, "\r\n"), $delimiter, '"', ''));

        $line = 1;
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null]) {
                continue; // blank line
            }
            if (implode('', array_map('trim', $cells)) !== '' && trim(implode('', $cells), "- \t") === '') {
                continue; // "-----" line that sqlcmd prints under the column names
            }
            $row = [];
            foreach ($header as $i => $column) {
                $value = isset($cells[$i]) ? trim($cells[$i]) : null;
                $row[$column] = ($value === '' || strtoupper((string) $value) === 'NULL') ? null : $value;
            }
            yield $line => $row;
        }

        fclose($handle);
    }
}
