<?php

namespace Modules\Bom\Services;

use DateTimeImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Bom\Support\BomMasters;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Loads an old BOM master table from an Excel or CSV export (old column names in row 1)
 * into its Laravel table. Records are inserted or updated by the master's key; trees and
 * clusters replace all rows of each tree / cluster found in the file.
 */
class MasterImporter
{
    private const CHUNK = 500;

    /** @var array<string, array<string, int>> table => column => max length */
    private array $lengths = [];

    private int $truncated = 0;

    /**
     * @return array{source: string, rows: int, created: int, updated: int, skipped: int, truncated: int, errors: list<string>}
     */
    public function import(string $master, string $path, ?string $list = null, ?string $extension = null): array
    {
        $def = BomMasters::definition($master);
        $rows = $this->rows($path, strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION)));
        $header = $rows->current();
        if (! is_array($header) || $header === []) {
            throw ValidationException::withMessages(['file' => 'The file is empty or row 1 has no column names.']);
        }

        [$source, $map] = $master === 'reference' ? $this->referenceMap($def, $list) : $this->sourceMap($def, array_keys($header));
        $this->truncated = 0;
        $result = ['source' => $source, 'rows' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'truncated' => 0, 'errors' => []];
        $buffer = [];
        $replaced = [];
        $line = 1;

        for ($rows->next(); $rows->valid(); $rows->next()) {
            $row = $rows->current();
            $line++;
            if (array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '') === []) {
                continue;
            }
            foreach ($master === 'reference' ? ($def['lists'][$list][4] ?? []) : [] as $column => $wanted) {
                if (trim((string) ($row[strtolower($column)] ?? '')) !== $wanted) {
                    continue 2; // row belongs to another list of the same old table
                }
            }
            $result['rows']++;
            $record = $this->record($def, $source, $map, $row);
            if ($master === 'reference') {
                $record['list'] = $list;
                $parts = array_filter($record, fn ($k) => str_starts_with($k, '_code'), ARRAY_FILTER_USE_KEY);
                if ($parts !== []) {
                    ksort($parts);
                    $record = array_diff_key($record, $parts);
                    $record['code'] = in_array(null, $parts, true) ? null : implode('-', $parts);
                }
            }
            $missing = array_filter($def['key'], fn ($k) => ($record[$k] ?? null) === null || $record[$k] === '');
            if ($missing !== []) {
                $result['skipped']++;
                if (count($result['errors']) < 25) {
                    $old = array_column(array_values($map), 2, 0);
                    $result['errors'][] = "Row {$line}: no ".implode(', ', array_map(fn ($k) => $old[$k] ?? $k, $missing)).', row skipped.';
                }

                continue;
            }
            $buffer[implode("\x1f", array_map(fn ($k) => $record[$k], $def['key']))] = $record;
            if (count($buffer) >= self::CHUNK) {
                $this->flush($def, $buffer, $replaced, $result);
                $buffer = [];
            }
        }
        if ($buffer !== []) {
            $this->flush($def, $buffer, $replaced, $result);
        }
        $result['truncated'] = $this->truncated;

        return $result;
    }

    /**
     * The old table whose columns best match the file, and its column map
     * (lower-case old column => [new column, type, old column]).
     *
     * @param  list<string>  $columns  lower-case headers
     * @return array{0: string, 1: array<string, array{0: string, 1: string, 2: string}>}
     */
    private function sourceMap(array $def, array $columns): array
    {
        $best = null;
        foreach ($def['sources'] as $table => $map) {
            $lower = [];
            foreach ($map as $old => [$new, $type]) {
                $lower[strtolower($old)] = [$new, $type, $old];
            }
            $score = count(array_intersect($columns, array_keys($lower)));
            if ($best === null || $score > $best[2]) {
                $best = [$table, $lower, $score];
            }
        }
        $keys = array_merge($def['key'], array_keys($def['key_fallback'] ?? []), array_values($def['key_fallback'] ?? []));
        $hasKey = array_filter($best[1], fn ($m) => in_array($m[0], $keys, true) && in_array(strtolower($m[2]), $columns, true));
        if ($best[2] === 0 || $hasKey === []) {
            $expected = implode(', ', array_map(fn ($t) => $t.' ('.implode(', ', array_slice(array_keys($def['sources'][$t]), 0, 3)).' ...)', array_keys($def['sources'])));
            throw ValidationException::withMessages(['file' => "Row 1 does not have the old column names of {$expected}."]);
        }

        return [$best[0], $best[1]];
    }

    /** @return array{0: string, 1: array<string, array{0: string, 1: string, 2: string}>} */
    private function referenceMap(array $def, ?string $list): array
    {
        if ($list === null || ! isset($def['lists'][$list])) {
            throw ValidationException::withMessages(['list' => 'Choose the reference list to import.']);
        }
        [, $table, $code, $name] = $def['lists'][$list];
        $map = [strtolower($name) => ['name', 's', $name]];
        // A code made of several columns is read into _code0, _code1 ... and joined with "-"
        foreach (is_array($code) ? array_values($code) : [$code] as $i => $column) {
            $map[strtolower($column)] = [is_array($code) ? "_code{$i}" : 'code', 's', $column];
        }

        return [$table, $map];
    }

    /** One file row as a record of the new table. */
    private function record(array $def, string $source, array $map, array $row): array
    {
        $record = $def['defaults'] ?? [];
        $extra = [];
        foreach ($row as $column => $value) {
            if (isset($map[$column])) {
                [$new, $type] = $map[$column];
                $converted = $this->convert($value, $type);
                if ($converted !== null || ! array_key_exists($new, $record)) {
                    $record[$new] = $converted;
                }
            } elseif (($def['approval'] ?? false) && in_array($column, ['approved', 'returnforcorrection', 'issueforapproval'], true)) {
                continue; // held as approval_status below
            } elseif ($value !== null && trim((string) $value) !== '' && strtoupper(trim((string) $value)) !== 'NULL') {
                $extra[$column] = is_string($value) ? trim($value) : $value;
            }
        }
        foreach ($def['key_fallback'] ?? [] as $key => $fallback) {
            if (($record[$key] ?? null) === null && ($record[$fallback] ?? null) !== null) {
                $record[$key] = $record[$fallback];
            }
        }
        if ($def['approval'] ?? false) {
            $flag = fn (string $c) => $this->convert($row[strtolower($c)] ?? null, 'b');
            if (array_intersect(['approved', 'returnforcorrection', 'issueforapproval'], array_keys($row)) !== []) {
                $record['approval_status'] = match (true) {
                    (bool) $flag('Approved') => 'approved',
                    (bool) $flag('ReturnforCorrection') => 'returned',
                    (bool) $flag('IssueForApproval') => 'awaiting',
                    default => 'draft',
                };
            }
        }
        $record['extra'] = $extra === [] ? [] : [$source => $extra];

        return $record;
    }

    /** Write a batch: merge `extra` with what is stored, then insert or update by key. */
    private function flush(array $def, array $buffer, array &$replaced, array &$result): void
    {
        $table = $def['table'];
        $keys = $def['key'];
        $now = now()->toDateTimeString();
        $lengths = $this->lengths($table);

        DB::transaction(function () use ($def, $table, $keys, $buffer, $now, $lengths, &$replaced, &$result) {
            if (isset($def['replace'])) {
                $groups = array_diff(array_unique(array_column($buffer, $def['replace'])), array_keys($replaced));
                foreach (array_chunk($groups, 500) as $chunk) {
                    DB::table($table)->whereIn($def['replace'], $chunk)->delete();
                }
                $replaced += array_fill_keys($groups, true);
            }

            $existing = [];
            $query = DB::table($table)->select(array_merge($keys, ['extra']));
            if (count($keys) === 1) {
                $query->whereIn($keys[0], array_column($buffer, $keys[0]));
            } else {
                $query->where(function ($q) use ($buffer, $keys) {
                    foreach ($buffer as $record) {
                        $q->orWhere(fn ($w) => $w->where(array_intersect_key($record, array_flip($keys))));
                    }
                });
            }
            foreach ($query->get() as $row) {
                $existing[implode("\x1f", array_map(fn ($k) => (string) $row->{$k}, $keys))] = json_decode((string) $row->extra, true) ?: [];
            }

            $rows = [];
            foreach ($buffer as $id => $record) {
                $found = array_key_exists((string) $id, $existing);
                $result[$found ? 'updated' : 'created']++;
                $record['extra'] = json_encode(array_replace($found ? $existing[(string) $id] : [], $record['extra']) ?: null);
                foreach ($record as $column => $value) {
                    if (is_string($value) && isset($lengths[$column]) && mb_strlen($value) > $lengths[$column]) {
                        $record[$column] = mb_substr($value, 0, $lengths[$column]);
                        $this->truncated++;
                    }
                }
                $rows[] = $record + ['created_at' => $now, 'updated_at' => $now];
            }

            // Rows of one batch can have different columns (e.g. no approval flags); group them
            foreach (collect($rows)->groupBy(fn ($r) => implode(',', array_keys($r))) as $group) {
                $columns = array_keys($group->first());
                DB::table($table)->upsert($group->all(), $keys, array_values(array_diff($columns, array_merge($keys, ['created_at']))));
            }
        });
    }

    private function convert(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }
        $text = is_string($value) ? trim($value) : $value;
        if ($text === '' || (is_string($text) && strtoupper($text) === 'NULL')) {
            return null;
        }

        return match ($type) {
            'i' => is_numeric($text) ? (int) $text : null,
            'd' => is_numeric($text) ? (string) $text : null,
            'b' => match (strtolower((string) $text)) {
                '1', 'true', 'yes', 'y', '-1' => true,
                '0', 'false', 'no', 'n' => false,
                default => null,
            },
            't' => $this->dateTime($text),
            default => (string) $text,
        };
    }

    private function dateTime(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return (float) $value > 0 ? ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d H:i:s') : null;
        }
        $value = preg_replace('/\.\d+$/', '', (string) $value); // SQL Server milliseconds
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd-m-Y H:i:s', 'd-m-Y', 'd/m/Y H:i:s', 'd/m/Y', 'd-M-Y', 'm/d/Y h:i:s A', 'd/m/Y h:i:s A'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function lengths(string $table): array
    {
        if (! isset($this->lengths[$table])) {
            $this->lengths[$table] = [];
            foreach (Schema::getColumns($table) as $column) {
                if (preg_match('/^varchar\((\d+)\)/', $column['type'], $m)) {
                    $this->lengths[$table][$column['name']] = (int) $m[1];
                }
            }
        }

        return $this->lengths[$table];
    }

    /**
     * Rows as lower-case column => value; the first value yielded is the header row
     * (column => column) so the source can be detected before reading on.
     */
    private function rows(string $path, string $extension): Generator
    {
        if (in_array($extension, ['csv', 'txt'], true)) {
            yield from $this->csvRows($path);

            return;
        }
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The file could not be read as an Excel workbook or CSV file.']);
        }
        $header = null;
        foreach ($sheet->toArray(null, true, false, false) as $values) {
            if ($header === null) {
                $header = array_map(fn ($v) => strtolower(trim((string) $v)), $values);
                yield array_combine($header, $header);

                continue;
            }
            yield $this->combine($header, $values);
        }
    }

    private function csvRows(string $path): Generator
    {
        $handle = fopen($path, 'r');
        $first = (string) fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delimiter = collect([',', ';', "\t", '|'])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
        $header = array_map(fn ($v) => strtolower(trim($v, " \t\n\r\0\x0B\"")), str_getcsv($first, $delimiter, '"', ''));
        yield array_combine($header, $header);

        while (($values = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            yield $this->combine($header, $values);
        }
        fclose($handle);
    }

    /** @return array<string, mixed> */
    private function combine(array $header, array $values): array
    {
        $row = [];
        foreach ($header as $i => $name) {
            if ($name !== '') {
                $row[$name] = $values[$i] ?? null;
            }
        }

        return $row;
    }
}
