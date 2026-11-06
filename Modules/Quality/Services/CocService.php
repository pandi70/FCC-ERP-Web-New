<?php

namespace Modules\Quality\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Certificate of Conformity (desktop COC): parts picked from a serial's BOM, with heat numbers, under one number per work order. */
class CocService
{
    public const TYPES = [1 => 'BS EN 10204:2004 Type 2.1', 2 => 'BS EN 10204:2004 Type 2.2'];

    /** The BOM a serial was built from: the one on the serial, or its latest. */
    private function bomNo(string $serial): ?string
    {
        return DB::table('mrp_serials')->where('serial_no', $serial)->value('bom_no') ?? DB::table('bom_assemblies')->where('serial_no', $serial)->orderByDesc('id')->value('bom_no');
    }

    /** General lists the BOM lines; detailed adds what their clusters and trees hold. */
    public function bomLines(string $serial, bool $detailed, string $part = ''): Collection
    {
        $bom = $this->bomNo($serial);
        if ($bom === null) {
            return collect();
        }
        $rows = DB::table('bom_assembly_lines')->where('bom_no', $bom)->orderBy('sno')->get(['part_number', 'qty'])->map(fn ($l) => ['part_number' => $l->part_number, 'qty' => (float) $l->qty]);
        if ($detailed) {
            $rows = $rows->merge(DB::table('bom_assembly_cluster_lines')->where('bom_no', $bom)->get(['part_number', 'qty'])->map(fn ($l) => ['part_number' => $l->part_number, 'qty' => (float) $l->qty]))
                ->merge($rows->flatMap(fn ($l) => DB::table('bom_tree_items')->where('parent_part_number', $l['part_number'])->whereColumn('child_part_number', '!=', 'parent_part_number')->get(['child_part_number', 'qty'])
                    ->map(fn ($c) => ['part_number' => $c->child_part_number, 'qty' => round((float) $c->qty * $l['qty'], 3)])))
                ->sortBy('part_number');
        }
        $names = DB::table('bom_part_numbers')->whereIn('part_number', $rows->pluck('part_number')->unique()->all())->pluck('description', 'part_number');

        return $rows->filter(fn ($l) => trim((string) $l['part_number']) !== '' && ($part === '' || stripos($l['part_number'], $part) !== false))->map(fn ($l) => $l + ['description' => $names[$l['part_number']] ?? null])->values();
    }

    /** What the certificate starts with for a serial, as far as the web ERP knows the order. @return array<string, string>|null */
    public function header(string $serial): ?array
    {
        $wo = DB::table('mrp_serials')->where('serial_no', $serial)->value('wo_no') ?? DB::table('bom_assemblies')->where('serial_no', $serial)->value('wo_no');
        if ($wo === null) {
            return null;
        }
        $order = DB::table('work_orders as w')->leftJoin('customers as c', 'c.id', '=', 'w.customer_id')->where('w.wo_no', $wo)->first(['c.company_name', 'w.project', 'w.customer_po_no']);

        return ['wo_no' => $wo, 'customer' => (string) ($order->company_name ?? ''), 'project' => (string) ($order->project ?? ''), 'customer_po' => (string) ($order->customer_po_no ?? '')];
    }

    /** Desktop number: first six of the work order, then a running number. */
    private function number(string $wo): string
    {
        $prefix = mb_substr($wo, 0, 6);
        $last = DB::table('qc_cocs')->where('coc_no', 'like', "{$prefix}/%")->lockForUpdate()->pluck('coc_no')->map(fn ($n) => (int) substr($n, -3))->max() ?? 0;

        return sprintf('%s/%03d', $prefix, $last + 1);
    }

    /** @param list<array{serial_no: string, part_number: string, qty: float|string, heat_no: ?string}> $lines */
    public function save(int $unit, array $header, array $lines, ?string $by): string
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['coc' => 'Add the parts for the certificate.']);
        }
        if (! isset(self::TYPES[(int) ($header['coc_type'] ?? 0)])) {
            throw ValidationException::withMessages(['head.coc_type' => 'Choose the certificate type.']);
        }
        foreach ($lines as $i => $l) {
            if ((float) $l['qty'] <= 0) {
                throw ValidationException::withMessages(["cart.{$i}.qty" => 'Enter the quantity of '.$l['part_number'].'.']);
            }
        }

        return DB::transaction(function () use ($unit, $header, $lines, $by) {
            $no = $this->number($header['wo_no']);
            $id = DB::table('qc_cocs')->insertGetId(['unit' => $unit, 'coc_no' => $no, 'coc_date' => now()->toDateString(), 'coc_type' => (int) $header['coc_type'], 'wo_no' => $header['wo_no'], 'serial_no' => $lines[0]['serial_no'],
                'customer' => $header['customer'] ?: null, 'project' => $header['project'] ?: null, 'customer_po' => $header['customer_po'] ?: null, 'created_by_code' => $by, 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_values($lines) as $i => $l) {
                DB::table('qc_coc_lines')->insert(['coc_id' => $id, 'sno' => $i + 1, 'serial_no' => $l['serial_no'], 'part_number' => $l['part_number'], 'qty' => (float) $l['qty'], 'heat_no' => trim((string) ($l['heat_no'] ?? '')) ?: 'NA']);
            }

            return $no;
        });
    }
}
