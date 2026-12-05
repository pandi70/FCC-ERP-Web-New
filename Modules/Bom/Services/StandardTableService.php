<?php

namespace Modules\Bom\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The BOM standard tables (old StandardTableCreation / StandardTablesList): for each table, rows of selection parameters
 * (valve size, rating, trim ...) and the part codes with quantities they give. BOM automation reads them.
 */
class StandardTableService
{
    public const STATUSES = [1 => 'Active', 2 => 'Inactive', 3 => 'Obsolete', 4 => 'Archived'];

    public const CATEGORIES = [0 => 'Std', 1 => 'Spl', 2 => 'Restricted', 3 => 'CSP', 4 => 'Temporary', 5 => 'Spl 1', 6 => 'Spl 2', 7 => 'Bes', 8 => 'Spl 3'];

    /** @return array<string, array{name: string, group: string, part_type: ?string, params: array<string, string>, parts: array<string, array{0: string, 1: ?string}>}> */
    public function definitions(): array
    {
        return config('fcc_bom_std_tables', []);
    }

    /** @return array{name: string, group: string, part_type: ?string, params: array<string, string>, parts: array<string, array{0: string, 1: ?string}>} */
    public function definition(string $code): array
    {
        return $this->definitions()[$code] ?? throw ValidationException::withMessages(['table' => "There is no standard table {$code}."]);
    }

    /** The parameters in the table's order, trimmed and lower-cased, so the same selection always gives the same text. */
    public function signature(string $code, array $params): string
    {
        return mb_substr(implode('|', array_map(fn ($k) => mb_strtolower(trim((string) ($params[$k] ?? ''))), array_keys($this->definition($code)['params']))), 0, 600);
    }

    public function query(string $code, array $filters = []): Builder
    {
        $q = DB::table('bom_std_rows')->where('table_code', $code);
        foreach ($filters['params'] ?? [] as $key => $value) {
            if ((string) $value !== '') {
                $q->where("params->{$key}", (string) $value);
            }
        }
        if (($filters['status'] ?? '') !== '') {
            $q->where('part_status', (int) $filters['status']);
        }
        if (($filters['category'] ?? '') !== '') {
            $q->where('category', (int) $filters['category']);
        }
        if (($filters['temp'] ?? '') !== '') {
            $q->where('temp_flag', $filters['temp'] === '1');
        }
        if (($term = trim((string) ($filters['code'] ?? ''))) !== '') {
            $q->where('parts', 'like', '%'.addcslashes($term, '%_\\').'%');
        }

        return $q->orderBy('std_no');
    }

    /** Distinct values of each parameter in a table, for the filters and the entry form. @return array<string, list<string>> */
    public function values(string $code): array
    {
        $values = [];
        foreach (DB::table('bom_std_rows')->where('table_code', $code)->pluck('params') as $json) {
            foreach ((array) json_decode((string) $json, true) as $k => $v) {
                if ((string) $v !== '') {
                    $values[$k][(string) $v] = true;
                }
            }
        }

        return array_map(function ($set) {
            $list = array_map('strval', array_keys($set));
            natsort($list);

            return array_values($list);
        }, $values);
    }

    /** Codes that are not a part code, material code, batch code or part number. @param iterable<string> $codes @return array<string, true> */
    public function unknownCodes(iterable $codes): array
    {
        $codes = collect($codes)->filter(fn ($c) => trim((string) $c) !== '')->map(fn ($c) => trim((string) $c))->unique()->values();
        if ($codes->isEmpty()) {
            return [];
        }
        $known = collect();
        foreach ($codes->chunk(500) as $chunk) {
            $known = $known->merge(DB::table('bom_part_codes')->whereIn('part_code', $chunk)->pluck('part_code'))
                ->merge(DB::table('bom_material_codes')->whereIn('mat_code', $chunk)->pluck('mat_code'))
                ->merge(DB::table('bom_batch_codes')->whereIn('batch_code', $chunk)->pluck('batch_code'))
                ->merge(DB::table('bom_part_numbers')->whereIn('part_number', $chunk)->pluck('part_number'));
        }
        $known = $known->map(fn ($c) => mb_strtolower($c))->flip();

        return $codes->reject(fn ($c) => isset($known[mb_strtolower($c)]))->mapWithKeys(fn ($c) => [$c => true])->all();
    }

    /**
     * Adds a row, or changes one ($id). $data: category, part_status, temp_flag, params [key => value], parts [field => [code, qty]], remarks.
     * The parameters must not repeat an active row of the same category; new part codes must be in the masters unless the row is temporary.
     */
    public function save(string $code, ?int $id, array $data, User $by): int
    {
        $def = $this->definition($code);
        $old = $id ? (DB::table('bom_std_rows')->where('table_code', $code)->find($id) ?? throw ValidationException::withMessages(['row' => 'That row no longer exists.'])) : null;
        $category = (int) ($data['category'] ?? 0);
        $status = (int) ($data['part_status'] ?? 1);
        $temp = (bool) ($data['temp_flag'] ?? false);
        $remarks = trim((string) ($data['remarks'] ?? ''));
        $errors = [];
        if (! isset(self::CATEGORIES[$category])) {
            $errors['row.category'] = 'Choose Std or Spl.';
        }
        if (! isset(self::STATUSES[$status])) {
            $errors['row.part_status'] = 'Choose a status.';
        }
        if ($category !== 0 && $remarks === '') {
            $errors['row.remarks'] = 'Give the special remarks for a non-standard row.';
        }
        $params = [];
        foreach (array_keys($def['params']) as $k) {
            $params[$k] = mb_substr(trim((string) ($data['params'][$k] ?? '')), 0, 60);
        }
        if (implode('', $params) === '') {
            $errors['row.params'] = 'Give the selection parameters.';
        }
        $before = $old ? (array) json_decode((string) $old->parts, true) : [];
        $parts = [];
        $check = [];
        foreach ($def['parts'] as $field => [$label, $qtyField]) {
            $partCode = mb_substr(trim((string) ($data['parts'][$field]['code'] ?? '')), 0, 60);
            if ($partCode === '') {
                continue;
            }
            $qty = $qtyField === null ? null : trim((string) ($data['parts'][$field]['qty'] ?? ''));
            if ($qtyField !== null && (! is_numeric($qty) || (float) $qty <= 0)) {
                $errors["row.parts.{$field}.qty"] = "Give the quantity of {$label}.";
            }
            $parts[$field] = ['code' => $partCode, 'qty' => $qtyField === null ? null : (float) $qty];
            if (($before[$field]['code'] ?? null) !== $partCode) {
                $check[$field] = $partCode;
            }
        }
        if ($parts === []) {
            $errors['row.parts'] = 'Give at least one part code.';
        }
        if (! $temp) {
            $unknown = $this->unknownCodes($check);
            foreach ($check as $field => $partCode) {
                if (isset($unknown[$partCode])) {
                    $errors["row.parts.{$field}.code"] = "{$partCode} is not a part code, material code or part number. Tick temporary to keep it for now.";
                }
            }
        }
        $signature = $this->signature($code, $params);
        if ($errors === [] && $status === 1) {
            $clash = DB::table('bom_std_rows')->where('table_code', $code)->where('signature', $signature)->where('category', $category)->where('temp_flag', $temp)
                ->where('part_status', 1)->when($id, fn ($q) => $q->where('id', '!=', $id))->value('std_no');
            if ($clash !== null) {
                $errors['row.params'] = "An active row with these parameters already exists (Std no {$clash}).";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $values = ['category' => $category, 'part_status' => $status, 'temp_flag' => $temp, 'params' => json_encode($params), 'parts' => json_encode($parts),
            'signature' => $signature, 'remarks' => $remarks === '' ? null : mb_substr($remarks, 0, 500), 'updated_by_code' => $by->empcode, 'updated_at' => now()];
        if ($old) {
            DB::table('bom_std_rows')->where('id', $old->id)->update($values);

            return (int) $old->std_no;
        }

        return DB::transaction(function () use ($code, $values, $by) {
            $next = (int) DB::table('bom_std_rows')->where('table_code', $code)->lockForUpdate()->max('std_no') + 1;
            DB::table('bom_std_rows')->insert($values + ['table_code' => $code, 'std_no' => $next, 'created_by_code' => $by->empcode, 'created_at' => now()]);

            return $next;
        });
    }

    /** Rows matching every given parameter, active first: what BOM automation will pick. @return Collection<int, object> */
    public function lookup(string $code, array $params, int $category = 0): Collection
    {
        return $this->query($code, ['params' => $params])->where('category', $category)->where('part_status', 1)->get()
            ->map(function ($r) {
                $r->params = (array) json_decode((string) $r->params, true);
                $r->parts = (array) json_decode((string) $r->parts, true);

                return $r;
            });
    }
}
