<?php

namespace Modules\Stores\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Issue orders, issue slips and return notes (desktop Assembly Issue, Return Note). */
class IssueService
{
    /** ISSOrderCompleted of a reversed order */
    public const CANCELLED = 5;

    public function __construct(private NumberingService $numbers, private StockService $stock) {}

    /** BOMs ready for an assembly order (desktop frmIssueSlipView): live, not trading, serial quantity still to order. */
    public function availableBoms(int $unit, string $term = '', bool $onlyCovered = false)
    {
        $ordered = DB::table('str_issue_orders')->where('system_generated', true)->where('completed', '!=', self::CANCELLED)->groupBy('serial_no')->selectRaw('serial_no, SUM(ord_qty) as ordered');

        return DB::table('mrp_serials as s')->join('bom_assemblies as b', 'b.bom_no', '=', 's.bom_no')->leftJoinSub($ordered, 'o', 'o.serial_no', '=', 's.serial_no')
            ->where('s.unit', $unit)->where('b.status', 2)->whereIn('b.process_status', [2, 5])->whereRaw('s.qty - s.issued_qty > 0')->whereRaw('s.qty - COALESCE(o.ordered, 0) > 0')
            ->where(fn ($q) => $q->whereNull('s.manufacture_status')->orWhere('s.manufacture_status', '!=', 'Trading'))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('s.status', 2)->where('s.old_status', 2))->orWhere(fn ($w) => $w->whereIn('s.status', [2, 5])->where('s.old_status', 5)))
            ->when(trim($term) !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.serial_no', 'like', '%'.trim($term).'%')->orWhere('s.wo_no', 'like', '%'.trim($term).'%')->orWhere('s.bom_no', 'like', '%'.trim($term).'%')))
            ->when($onlyCovered, fn ($q) => $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('mrp_shortages as m')->whereColumn('m.serial_no', 's.serial_no')->where('m.to_order', '>', 0)))
            ->orderBy('s.assembly_date')->orderBy('s.serial_no')
            ->select(['s.wo_no', 's.serial_no', 's.tag_no', 's.bom_no', 's.qty', 's.assembly_date'])->selectRaw('s.qty - COALESCE(o.ordered, 0) as balance');
    }

    /** What the BOM needs for this many units: one line per part, clusters shown as their items. @return array<string, float> */
    public function orderParts(string $bomNo, float $qty): array
    {
        $parts = [];
        foreach (DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->where('qty', '>', 0)->orderBy('sno')->get() as $l) {
            if ($l->part_type === 'X') {
                $items = DB::table('bom_assembly_cluster_lines as c')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'c.part_number')->where('c.bom_no', $bomNo)->where('c.cluster_no', $l->part_name)->where('c.part_type', '!=', 'X')
                    ->orderBy('c.id')->get(['c.part_number', 'c.qty', 'c.part_type', 'c.tree_no', 'c.sub_level', 'p.automation']);
                foreach ($items as $c) {
                    // Automation trees stay as one item: their lower levels are built, not issued
                    $lowerLevel = (int) $c->automation > 0 && (int) $c->sub_level !== 1 && ! in_array($c->part_type, ['A', 'M'], true) && str_starts_with(strtoupper((string) $c->tree_no), 'TREE');
                    if (! $lowerLevel) {
                        $parts[$c->part_number] = ($parts[$c->part_number] ?? 0) + (float) $l->qty * (float) $c->qty * $qty;
                    }
                }
            } else {
                $parts[$l->part_number] = ($parts[$l->part_number] ?? 0) + (float) $l->qty * $qty;
            }
        }

        return $parts;
    }

    /**
     * Assembly Order (desktop Issue Requisition Slip): Planning or Stores raises it when the serial is ready to build.
     *
     * @param  array{qty: mixed, due_date: string, remarks?: ?string, removed?: list<string>}  $h
     */
    public function raiseOrder(int $unit, string $bomNo, array $h, User $by): object
    {
        $row = $this->availableBoms($unit)->where('s.bom_no', $bomNo)->first();
        if ($row === null) {
            throw ValidationException::withMessages(['bom' => 'This BOM is not ready for an assembly order, or the serial is already ordered.']);
        }
        if (DB::table('bom_spec_amendments')->where('serial_no', $row->serial_no)->where('cancelled', false)->whereNull('bom_no')->exists()) {
            throw ValidationException::withMessages(['bom' => 'Spec amendment is pending for this serial number.']);
        }
        if ((float) DB::table('str_fg_components')->where('serial_no', $row->serial_no)->whereNotNull('stores_on')->sum('qty') >= (float) $row->qty) {
            throw ValidationException::withMessages(['bom' => 'FG to components is raised for this serial number.']);
        }
        $qty = (float) ($h['qty'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Invalid quantity not acceptable.']);
        }
        if ($qty > (float) $row->balance + 0.0005) {
            throw ValidationException::withMessages(['qty' => 'Maximum quantity shall be '.(float) $row->balance.'.']);
        }
        $parts = array_diff_key($this->orderParts($bomNo, $qty), array_flip($h['removed'] ?? []));
        if ($parts === []) {
            throw ValidationException::withMessages(['bom' => 'Assembly order cannot be raised without part number.']);
        }
        $obsolete = DB::table('bom_part_numbers')->whereIn('part_number', array_keys($parts))->where('part_status', 'O')->value('part_number');
        if ($obsolete !== null) {
            throw ValidationException::withMessages(['bom' => "Obsolete part number available in this BOM: {$obsolete}."]);
        }

        return DB::transaction(function () use ($unit, $bomNo, $h, $qty, $row, $parts, $by) {
            $no = $this->number('iss', 'ISS', 5, 'str_issue_orders', 'iss_no', $unit);
            $id = DB::table('str_issue_orders')->insertGetId(['unit' => $unit, 'iss_no' => $no, 'order_no' => $row->wo_no, 'serial_no' => $row->serial_no, 'bom_no' => $bomNo, 'iss_date' => now()->toDateString(), 'due_date' => $h['due_date'], 'system_generated' => true,
                'ord_qty' => $qty, 'remarks' => ($h['remarks'] ?? '') ?: null, 'ordered_by_code' => $by->empcode ?: $by->username, 'created_at' => now(), 'updated_at' => now()]);
            $rates = DB::table('str_stock')->where('unit', $unit)->whereIn('part_number', array_keys($parts))->pluck('unit_value', 'part_number');
            $sno = 0;
            foreach ($parts as $part => $need) {
                DB::table('str_issue_order_lines')->insert(['iss_no' => $no, 'sno' => ++$sno, 'part_number' => $part, 'qty_required' => round($need, 3), 'unit_value' => (float) ($rates[$part] ?? 0)]);
            }

            return DB::table('str_issue_orders')->find($id);
        });
    }

    /** Valve orders wait for Planning's kit request; spares and manual orders do not (desktop AssemblyIssue). */
    public function needsKit(object $order): bool
    {
        return (bool) $order->system_generated && ! DB::table('mrp_serials')->where('serial_no', $order->serial_no)->where('spare', true)->exists();
    }

    /** Assembly Order - Kit (desktop IssueView_Plan): Planning says the kit can be prepared. */
    public function requestKit(string $issNo, User $by): void
    {
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->first() ?? abort(404);
        if ($order->kit_by_code !== null) {
            throw ValidationException::withMessages(['order' => 'The kit is already requested.']);
        }
        DB::table('str_issue_orders')->where('id', $order->id)->update(['kit_by_code' => $by->empcode ?: $by->username, 'kit_on' => now()->toDateString(), 'updated_at' => now()]);
    }

    /** Reverse an order with nothing left issued, so the BOM can be ordered again (desktop "Assembly order is reversed"). */
    public function reverseOrder(string $issNo, User $by): void
    {
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->first() ?? abort(404);
        if ((int) $order->completed === self::CANCELLED) {
            throw ValidationException::withMessages(['order' => 'This order is already reversed.']);
        }
        if (DB::table('str_issue_order_lines')->where('iss_no', $issNo)->where('qty_issued', '>', 0)->exists()) {
            throw ValidationException::withMessages(['order' => 'Parts are issued on this order. Return them first.']);
        }
        DB::table('str_issue_orders')->where('id', $order->id)->update(['completed' => self::CANCELLED, 'reversed_by_code' => $by->empcode ?: $by->username, 'reversed_on' => now()->toDateString(), 'updated_at' => now()]);
    }

    /**
     * @param  array{issue_date: string, issued_to_code: string, remarks?: ?string}  $h
     * @param  array<int|string, mixed>  $quantities  order line id => quantity
     */
    public function issue(string $issNo, array $h, array $quantities, User $by): object
    {
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->first() ?? abort(404);
        if ((int) $order->completed === self::CANCELLED) {
            throw ValidationException::withMessages(['lines' => 'This assembly order is reversed.']);
        }
        if ($this->needsKit($order) && $order->kit_by_code === null) {
            throw ValidationException::withMessages(['lines' => 'Planning has not requested the kit for this assembly order.']);
        }
        $date = Carbon::parse($h['issue_date'])->startOfDay();
        $this->stock->assertDateOpen($order->unit, $date, 'issue_date');
        if ($order->iss_date !== null && Carbon::parse($order->iss_date)->gt($date)) {
            throw ValidationException::withMessages(['issue_date' => 'Order date is later than the issue date. Kindly check.']);
        }
        $last = DB::table('str_issues')->where('iss_no', $issNo)->max('issue_date');
        if ($last !== null && Carbon::parse($last)->gt($date)) {
            throw ValidationException::withMessages(['issue_date' => 'Current issue date is less than the last issue date. Kindly check.']);
        }
        $wanted = array_filter(array_map('floatval', $quantities), fn ($q) => $q > 0);
        if ($wanted === []) {
            throw ValidationException::withMessages(['lines' => 'Kindly enter the quantity to issue.']);
        }
        $code = $by->empcode ?: $by->username;

        return DB::transaction(function () use ($order, $h, $wanted, $date, $code) {
            $no = $this->number('issue', 'IssQ', 5, 'str_issues', 'issue_no', $order->unit);
            $id = DB::table('str_issues')->insertGetId(['unit' => $order->unit, 'issue_no' => $no, 'iss_no' => $order->iss_no, 'serial_no' => $order->serial_no, 'issue_date' => $date->toDateString(), 'issued_to_code' => $h['issued_to_code'],
                'issued_by_code' => $code, 'remarks' => ($h['remarks'] ?? '') ?: null, 'created_at' => now(), 'updated_at' => now()]);
            $sno = 0;
            foreach ($wanted as $lineId => $qty) {
                $line = DB::table('str_issue_order_lines')->where('id', $lineId)->where('iss_no', $order->iss_no)->lockForUpdate()->first() ?? throw ValidationException::withMessages(['lines' => 'Order changed. Kindly reopen it.']);
                if ($qty > (float) $line->qty_required - (float) $line->qty_issued + 0.0005) {
                    throw ValidationException::withMessages(["lines.{$lineId}" => "Quantity issued is greater than requested quantity for {$line->part_number}."]);
                }
                $value = (float) DB::table('str_stock')->where('unit', $order->unit)->where('part_number', $line->part_number)->value('unit_value');
                $this->stock->post($order->unit, $line->part_number, 'issue', 0, $qty, $date, ['doc_no' => $no, 'line' => ++$sno, 'by' => $code, 'remarks' => $order->serial_no]);
                DB::table('str_issue_lines')->insert(['issue_id' => $id, 'sno' => $sno, 'part_number' => $line->part_number, 'qty' => $qty, 'unit_value' => $value]);
                DB::table('str_issue_order_lines')->where('id', $line->id)->update(['qty_issued' => round((float) $line->qty_issued + $qty, 3)]);
            }
            $this->syncSerial($order);

            return DB::table('str_issues')->find($id);
        });
    }

    /** A return note is raised by Assembly; the stock comes back only when Stores accepts it. */
    public function raiseReturn(int $issueId, array $quantities, string $reason, string $date, User $by): object
    {
        $issue = DB::table('str_issues')->find($issueId) ?? abort(404);
        $wanted = array_filter(array_map('floatval', $quantities), fn ($q) => $q > 0);
        if ($wanted === []) {
            throw ValidationException::withMessages(['lines' => 'Kindly enter the quantity returned.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Kindly enter the reason.']);
        }
        $this->stock->assertDateOpen($issue->unit, Carbon::parse($date)->startOfDay(), 'ret_date');

        return DB::transaction(function () use ($issue, $wanted, $reason, $date, $by) {
            $no = $this->number('ret', 'RET', 4, 'str_return_notes', 'ret_no', $issue->unit);
            $id = DB::table('str_return_notes')->insertGetId(['unit' => $issue->unit, 'ret_no' => $no, 'ret_date' => $date, 'issue_id' => $issue->id, 'issue_no' => $issue->issue_no, 'iss_no' => $issue->iss_no, 'serial_no' => $issue->serial_no,
                'reason' => mb_substr(trim($reason), 0, 200), 'raised_by_code' => $by->empcode ?: $by->username, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($wanted as $lineId => $qty) {
                $line = DB::table('str_issue_lines')->where('id', $lineId)->where('issue_id', $issue->id)->first() ?? throw ValidationException::withMessages(['lines' => 'Issue changed. Kindly reopen it.']);
                $pending = (float) DB::table('str_return_note_lines as l')->join('str_return_notes as n', 'n.id', '=', 'l.return_note_id')->where('l.issue_line_id', $line->id)->where('n.accepted', false)->sum('l.qty');
                if ($qty > (float) $line->qty - (float) $line->qty_returned - (float) $line->qty_line_rejected - $pending + 0.0005) {
                    throw ValidationException::withMessages(["lines.{$lineId}" => 'Quantity issued is less than return quantity.']);
                }
                DB::table('str_return_note_lines')->insert(['return_note_id' => $id, 'issue_line_id' => $line->id, 'part_number' => $line->part_number, 'qty' => $qty]);
            }

            return DB::table('str_return_notes')->find($id);
        });
    }

    public function acceptReturn(int $noteId, User $by): void
    {
        $note = DB::table('str_return_notes')->find($noteId) ?? abort(404);
        if ($note->accepted) {
            throw ValidationException::withMessages(['return' => 'Already accepted.']);
        }
        $today = now()->startOfDay();
        $this->stock->assertDateOpen($note->unit, $today, 'return');
        $code = $by->empcode ?: $by->username;
        DB::transaction(function () use ($note, $today, $code) {
            foreach (DB::table('str_return_note_lines')->where('return_note_id', $note->id)->get() as $l) {
                $issueLine = DB::table('str_issue_lines')->find($l->issue_line_id);
                $this->stock->post($note->unit, $l->part_number, 'return', (float) $l->qty, 0, $today, ['doc_no' => $note->ret_no, 'by' => $code, 'unit_value' => $issueLine?->unit_value]);
                DB::table('str_issue_lines')->where('id', $l->issue_line_id)->increment('qty_returned', (float) $l->qty);
                DB::table('str_issue_order_lines')->where('iss_no', $note->iss_no)->where('part_number', $l->part_number)->decrement('qty_issued', (float) $l->qty);
            }
            DB::table('str_return_notes')->where('id', $note->id)->update(['accepted' => true, 'accepted_by_code' => $code, 'accepted_on' => $today->toDateString(), 'updated_at' => now()]);
            $this->syncSerial(DB::table('str_issue_orders')->where('iss_no', $note->iss_no)->first());
        });
    }

    /** A serial leaves MRP once its system order is fully issued (desktop SpareIssQty). */
    public function syncSerial(?object $order): void
    {
        if ($order === null || ! $order->system_generated) {
            return;
        }
        $open = DB::table('str_issue_order_lines')->where('iss_no', $order->iss_no)->whereRaw('qty_required - qty_issued > 0.0005')->exists();
        DB::table('mrp_serials')->where('serial_no', $order->serial_no)->update(['issued_qty' => $open ? 0 : DB::raw('qty'), 'updated_at' => now()]);
    }

    /** Prefix + financial year + running digits, continuing from what is already used. */
    public function number(string $key, string $prefix, int $digits, string $table, string $column, int $unit, int $first = 1): string
    {
        $yy = (string) now()->subMonths(3)->format('y');
        $start = strlen($prefix) + 2;
        $used = DB::table($table)->where($column, 'like', "{$prefix}{$yy}%")->pluck($column)->map(fn ($n) => (int) substr((string) $n, $start))->max() ?? 0;
        $this->numbers->ensure("{$key}.{$yy}", $unit, max($used + 1, $first), $digits, "{$prefix}{$yy}");

        return $this->numbers->next("{$key}.{$yy}", $unit);
    }
}
