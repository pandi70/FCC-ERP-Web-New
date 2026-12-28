<?php

namespace Modules\Bom\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assembly BOM of a serial (desktop BOM Creation, Step 4 BOM Checking / Release, release for indent).
 * draft -> checking -> released (Engineering) -> live (Planning: MRP now plans it). Amending makes the next -NN revision:
 * under Type A the old revision stays live until the new one replaces it, under Type B MRP drops it at once.
 * A hold stops manufacturing for the serial. The old status columns are kept as MRP reads them.
 */
class AssemblyBomService
{
    public const STAGES = ['draft' => 'Draft', 'checking' => 'For checking', 'released' => 'Released', 'live' => 'Live for MRP', 'superseded' => 'Superseded', 'cancelled' => 'Cancelled'];

    public const SECTIONS = ['A' => 'Valve body / bonnet', 'B' => 'Trim parts', 'C' => 'Actuator', 'D' => 'Accessories', 'E' => 'Fittings and tubings'];

    public const AMEND_TYPES = ['A' => 'Type A: MRP goes on with the existing BOM until the amendment is released', 'B' => 'Type B: MRP stops for the existing BOM at once'];

    public const PROGRESS = ['done_body' => 'Valve body / bonnet', 'done_trim' => 'Trim parts', 'done_actuator' => 'Actuator', 'done_accessories' => 'Accessories'];

    public function __construct(private NumberingService $numbers) {}

    /** Serials a BOM can be started for: not yet holding an open or live BOM. @return Collection<int, object> */
    public function serialsWithoutBom(int $unit): Collection
    {
        $taken = DB::table('bom_assemblies')->whereNotIn('stage', ['superseded', 'cancelled'])->whereNotNull('serial_no')->pluck('serial_no')->flip();
        $web = DB::table('work_order_lines as l')->join('work_orders as w', 'w.id', '=', 'l.work_order_id')->where('w.unit', $unit)->where('w.status', '!=', 'cancelled')->whereNotNull('l.serial_no')
            ->get(['w.wo_no', 'l.serial_no', 'l.tag_no', 'l.quantity as qty']);
        $old = DB::table('mrp_serials')->where('unit', $unit)->whereNotIn('status', [4, 10])->whereColumn('qty', '>', 'issued_qty')->get(['wo_no', 'serial_no', 'tag_no', 'qty']);

        return $web->concat($old)->unique('serial_no')->reject(fn ($s) => isset($taken[$s->serial_no]))->sortBy('serial_no')->values();
    }

    /** B + financial year + 5 digits, e.g. B2600012. */
    private function nextNumber(): string
    {
        $yy = (string) now()->subMonths(3)->format('y');
        $used = DB::table('bom_assemblies')->where('bom_no', 'like', "B{$yy}%")->pluck('bom_no')->map(fn ($n) => (int) substr(explode('-', $n)[0], 3))->max() ?? 0;
        $this->numbers->ensure("assembly-bom.{$yy}", 0, $used + 1, 5, "B{$yy}");

        return $this->numbers->next("assembly-bom.{$yy}");
    }

    public function create(int $unit, string $serialNo, User $by, ?string $copyFrom = null): object
    {
        $serial = $this->serialsWithoutBom($unit)->firstWhere('serial_no', $serialNo)
            ?? throw ValidationException::withMessages(['serial' => 'This serial already has a BOM, or is not an open serial.']);

        return DB::transaction(function () use ($unit, $serial, $by, $copyFrom) {
            DB::table('mrp_serials')->insertOrIgnore(['unit' => $unit, 'wo_no' => $serial->wo_no, 'serial_no' => $serial->serial_no, 'tag_no' => $serial->tag_no, 'qty' => $serial->qty, 'hold_status' => 'R',
                'manufacture_status' => 'Manufactured', 'created_at' => now(), 'updated_at' => now()]);
            $no = $this->nextNumber();
            DB::table('bom_assemblies')->insert(['bom_no' => $no, 'bom_date' => now()->toDateString(), 'wo_no' => $serial->wo_no, 'serial_no' => $serial->serial_no, 'tag_no' => $serial->tag_no, 'stage' => 'draft',
                'automation' => false, 'created_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('mrp_serials')->where('serial_no', $serial->serial_no)->update(['bom_no' => $no, 'updated_at' => now()]);
            if ($copyFrom !== null && $copyFrom !== '') {
                $this->copyLines($copyFrom, $no);
            }

            return $this->find($no);
        });
    }

    private function copyLines(string $from, string $to): void
    {
        $lines = DB::table('bom_assembly_lines')->where('bom_no', $from)->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['copy_from' => "BOM {$from} has no lines to copy."]);
        }
        DB::table('bom_assembly_lines')->insert($lines->map(fn ($l) => ['bom_no' => $to, 'sno' => $l->sno, 'section' => $l->section, 'part_number' => $l->part_number, 'qty' => $l->qty, 'part_type' => $l->part_type,
            'part_name' => $l->part_name, 'lead_days' => $l->lead_days])->all());
        $clusters = DB::table('bom_assembly_cluster_lines')->where('bom_no', $from)->get();
        if ($clusters->isNotEmpty()) {
            DB::table('bom_assembly_cluster_lines')->insert($clusters->map(fn ($c) => ['bom_no' => $to, 'cluster_no' => $c->cluster_no, 'part_number' => $c->part_number, 'qty' => $c->qty, 'part_type' => $c->part_type,
                'tree_no' => $c->tree_no, 'lead_days' => $c->lead_days])->all());
        }
    }

    public function find(string $bomNo): object
    {
        return DB::table('bom_assemblies')->where('bom_no', $bomNo)->first() ?? abort(404);
    }

    /** Desktop FindPartType: a part with a tree is made (M), a cluster head is X, others bought (P). @return array{0: string, 1: ?string} */
    public function partType(string $part): array
    {
        if (($tree = DB::table('bom_tree_items')->where('parent_part_number', $part)->value('tree_no')) !== null) {
            return ['M', $tree];
        }
        if (($cluster = DB::table('bom_cluster_items')->where('parent_part_number', $part)->value('cluster_no')) !== null) {
            return ['X', $cluster];
        }

        return ['P', null];
    }

    public function addLine(string $bomNo, string $part, float $qty, ?string $section): void
    {
        $this->mustBeDraft($bomNo);
        $part = trim($part);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['line.qty' => 'Kindly enter the quantity.']);
        }
        if (! DB::table('bom_part_numbers')->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['line.part_number' => 'Not in the part number master.']);
        }
        if (DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->where('part_number', $part)->exists()) {
            throw ValidationException::withMessages(['line.part_number' => 'This part number is already in the BOM.']);
        }
        [$type, $name] = $this->partType($part);
        DB::transaction(function () use ($bomNo, $part, $qty, $section, $type, $name) {
            DB::table('bom_assembly_lines')->insert(['bom_no' => $bomNo, 'sno' => (int) DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->max('sno') + 1, 'section' => $section ?: null, 'part_number' => $part, 'qty' => $qty,
                'part_type' => $type, 'part_name' => $name, 'lead_days' => (int) DB::table('pur_lead_times')->where('part_number', $part)->value('lead_days')]);
            if ($type === 'X') {
                DB::table('bom_assembly_cluster_lines')->where('bom_no', $bomNo)->where('cluster_no', $name)->delete();
                foreach (DB::table('bom_cluster_items')->where('cluster_no', $name)->whereColumn('child_part_number', '!=', 'parent_part_number')->get() as $c) {
                    DB::table('bom_assembly_cluster_lines')->insert(['bom_no' => $bomNo, 'cluster_no' => $name, 'part_number' => $c->child_part_number, 'qty' => $c->qty, 'part_type' => $c->part_type, 'lead_days' => $c->lead_days]);
                }
            }
        });
    }

    public function removeLine(string $bomNo, int $lineId): void
    {
        $this->mustBeDraft($bomNo);
        $line = DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->where('id', $lineId)->first();
        if ($line !== null) {
            DB::table('bom_assembly_lines')->where('id', $lineId)->delete();
            if ($line->part_type === 'X') {
                DB::table('bom_assembly_cluster_lines')->where('bom_no', $bomNo)->where('cluster_no', $line->part_name)->delete();
            }
        }
    }

    public function issueForChecking(string $bomNo, User $by): void
    {
        $this->mustBeDraft($bomNo);
        if (! DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->exists()) {
            throw ValidationException::withMessages(['bom' => 'Add part numbers before issuing the BOM for checking.']);
        }
        $this->update($bomNo, ['stage' => 'checking', 'issued_by_code' => $this->code($by), 'issued_at' => now(), 'return_reason' => null]);
        $this->event($bomNo, 'issued', $by);
    }

    public function returnForCorrection(string $bomNo, string $reason, ?User $by = null): void
    {
        $this->mustBe($bomNo, 'checking', 'Only a BOM under checking can be returned.');
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Kindly enter the reason.']);
        }
        $this->update($bomNo, ['stage' => 'draft', 'return_reason' => mb_substr(trim($reason), 0, 300)]);
        $this->event($bomNo, 'returned', $by, trim($reason));
    }

    /** Engineering release. Refused while a part is unapproved or a made part or cluster has nothing under it (desktop ReleasedFunction). */
    public function release(string $bomNo, User $by): void
    {
        $this->mustBe($bomNo, 'checking', 'BOM not issued for checking.');
        $lines = DB::table('bom_assembly_lines')->where('bom_no', $bomNo)->get();
        $open = DB::table('bom_part_numbers')->whereIn('part_number', $lines->pluck('part_number'))->where('approval_status', '!=', 'approved')->pluck('part_number');
        if ($open->isNotEmpty()) {
            throw ValidationException::withMessages(['bom' => 'Updations required for incomplete part numbers: '.$open->take(5)->implode(', ')]);
        }
        foreach ($lines as $l) {
            if ($l->part_type === 'X' && ! DB::table('bom_assembly_cluster_lines')->where('bom_no', $bomNo)->where('cluster_no', $l->part_name)->exists()) {
                throw ValidationException::withMessages(['bom' => "Updations required for tree or cluster: {$l->part_number}"]);
            }
            if (in_array($l->part_type, ['M', 'A'], true) && ! DB::table('bom_tree_items')->where('parent_part_number', $l->part_number)->exists()) {
                throw ValidationException::withMessages(['bom' => "Updations required for tree or cluster: {$l->part_number}"]);
            }
        }
        $this->update($bomNo, ['stage' => 'released', 'status' => 1, 'process_status' => 1, 'released_by_code' => $this->code($by), 'released_at' => now()]);
        $this->event($bomNo, 'released', $by);
    }

    /** MS-4B and MS-6B from the serial's released schedule, to offer when Planning releases. @return array{0: ?string, 1: ?string} */
    public function scheduleDates(string $serialNo): array
    {
        $line = DB::table('manufacturing_schedule_lines as l')->join('manufacturing_schedules as s', 's.id', '=', 'l.manufacturing_schedule_id')->join('work_order_lines as w', 'w.id', '=', 'l.work_order_line_id')
            ->where('w.serial_no', $serialNo)->where('s.status', 'released')->orderByDesc('l.id')->first(['l.ms4b_date', 'l.ms6b_date']);

        return [$line?->ms4b_date, $line?->ms6b_date];
    }

    /** Planning release for indent: from now on MRP plans this serial from this BOM. The previous revision is superseded. */
    public function releaseForIndent(string $bomNo, string $assemblyDate, string $exWorksDate, User $by): void
    {
        $bom = $this->mustBe($bomNo, 'released', 'Engineering must release the BOM first.');
        if (Carbon::parse($exWorksDate)->lt(Carbon::parse($assemblyDate))) {
            throw ValidationException::withMessages(['ex_works_date' => 'MS-6B cannot be before MS-4B.']);
        }
        DB::transaction(function () use ($bom, $bomNo, $assemblyDate, $exWorksDate, $by) {
            $amended = $bom->old_bom_no !== null;
            if ($amended) {
                DB::table('bom_assemblies')->where('bom_no', $bom->old_bom_no)->update(['stage' => 'superseded', 'process_status' => 4, 'updated_at' => now()]);
            }
            $this->update($bomNo, ['stage' => 'live', 'status' => 2, 'process_status' => $amended ? 5 : 2, 'planned_delivery' => $exWorksDate, 'planned_by' => $this->code($by), 'planned_at' => now()]);
            $serial = DB::table('mrp_serials')->where('serial_no', $bom->serial_no)->first();
            DB::table('mrp_serials')->where('serial_no', $bom->serial_no)->update(['bom_no' => $bomNo, 'assembly_date' => $assemblyDate, 'delivery_date' => $exWorksDate, 'old_status' => $amended ? 2 : (int) ($serial->status ?? 0),
                'status' => $amended ? 5 : 2, 'updated_at' => now()]);
            DB::table('bom_spec_amendments')->where('serial_no', $bom->serial_no)->whereNull('bom_no')->where('cancelled', false)->update(['bom_no' => $bomNo, 'updated_at' => now()]);
            $this->event($bomNo, 'planned', $by, "MS-4B {$assemblyDate}, MS-6B {$exWorksDate}");
        });
    }

    /**
     * Desktop BOM Amendment. Type A: the next -NN revision as a draft copy, and the current one stays live until it is released.
     * Type B: the same, but MRP stops planning the current one at once. A held BOM can only be amended under Type B,
     * and one not yet live simply reopens as a draft.
     */
    public function amend(string $bomNo, User $by, string $type = 'A', ?string $category = null): object
    {
        $bom = $this->find($bomNo);
        $type = strtoupper(trim($type));
        if (! isset(self::AMEND_TYPES[$type])) {
            throw ValidationException::withMessages(['amend_type' => 'Kindly select any one option for Amend.']);
        }
        if ($category === null || ! DB::table('bom_amendment_categories')->where('code', $category)->exists()) {
            throw ValidationException::withMessages(['amend_category' => 'Kindly choose BOM Amendment Category.']);
        }
        $held = $bom->held_at !== null;
        if ($held && $type === 'A') {
            throw ValidationException::withMessages(['amend_type' => 'A held BOM can only be amended under Type B.']);
        }
        if ($held && $bom->stage !== 'live') {
            return DB::transaction(function () use ($bom, $bomNo, $category, $by) {
                $this->update($bomNo, ['stage' => 'draft', 'status' => 0, 'process_status' => 0, 'amend_type' => 'B', 'amend_category' => $category] + $this->endHold($bom));
                $this->event($bomNo, 'amended', $by, 'Type B: hold ended, reopened for editing');

                return $this->find($bomNo);
            });
        }
        if ($bom->stage !== 'live') {
            throw ValidationException::withMessages(['bom' => 'Only a live BOM can be amended.']);
        }
        $base = explode('-', $bomNo)[0];
        if (DB::table('bom_assemblies')->where('serial_no', $bom->serial_no)->whereIn('stage', ['draft', 'checking', 'released'])->exists()) {
            throw ValidationException::withMessages(['bom' => 'An amendment of this serial is already open.']);
        }
        $last = DB::table('bom_assemblies')->where('bom_no', 'like', "{$base}-%")->pluck('bom_no')->map(fn ($n) => (int) substr($n, strlen($base) + 1))->max() ?? 0;
        $no = $base.'-'.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT);

        return DB::transaction(function () use ($bom, $bomNo, $no, $by, $type, $category, $held) {
            DB::table('bom_assemblies')->insert(['bom_no' => $no, 'old_bom_no' => $bomNo, 'amend_type' => $type, 'amend_category' => $category, 'bom_date' => now()->toDateString(), 'wo_no' => $bom->wo_no, 'serial_no' => $bom->serial_no,
                'tag_no' => $bom->tag_no, 'stage' => 'draft', 'automation' => $bom->automation, 'spare' => (bool) ($bom->spare ?? false), 'created_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);
            $this->copyLines($bomNo, $no);
            if ($type === 'B') {
                // MRP reads process status 7 as amended under Type B and leaves the BOM out
                $this->update($bomNo, ['stage' => 'superseded', 'process_status' => 7] + ($held ? $this->endHold($bom) : []));
            }
            $this->event($bomNo, 'amended', $by, "Type {$type} into {$no}");

            return $this->find($no);
        });
    }

    /** Desktop Hold (manufacturing process): the serial cannot get an Assembly Order until the BOM is amended under Type B. */
    public function hold(string $bomNo, User $by): void
    {
        $bom = $this->find($bomNo);
        if (! in_array($bom->stage, ['draft', 'checking', 'released', 'live'], true)) {
            throw ValidationException::withMessages(['bom' => 'Only an open or live BOM can be held.']);
        }
        if ($bom->held_at !== null) {
            throw ValidationException::withMessages(['bom' => 'This BOM is already on hold.']);
        }
        if (DB::table('str_issue_orders')->where('serial_no', $bom->serial_no)->where('iss_type', 0)->where('system_generated', true)->where('completed', '!=', 5)->exists()) {
            throw ValidationException::withMessages(['bom' => 'Assembly order raised, not able to hold.']);
        }
        DB::transaction(function () use ($bom, $bomNo, $by) {
            $status = DB::table('mrp_serials')->where('serial_no', $bom->serial_no)->value('status');
            $this->update($bomNo, ['held_at' => now(), 'held_by_code' => $this->code($by), 'held_from_status' => $status]);
            DB::table('mrp_serials')->where('serial_no', $bom->serial_no)->update(['status' => 3, 'updated_at' => now()]);
            $this->event($bomNo, 'held', $by, 'Manufacturing process');
        });
    }

    /** Clears the hold and gives the serial its status back. @return array<string, null> */
    private function endHold(object $bom): array
    {
        if ($bom->held_at !== null && $bom->held_from_status !== null) {
            DB::table('mrp_serials')->where('serial_no', $bom->serial_no)->where('status', 3)->update(['status' => $bom->held_from_status, 'updated_at' => now()]);
        }

        return ['held_at' => null, 'held_by_code' => null, 'held_from_status' => null];
    }

    /** Desktop BOM - Spare: open spare serials with no BOM, leaving out trading items and the SD, SW, WE and WD orders. @return Collection<int, object> */
    public function spareSerials(int $unit): Collection
    {
        $taken = DB::table('bom_assemblies')->whereNotIn('stage', ['superseded', 'cancelled'])->whereNotNull('serial_no')->pluck('serial_no')->flip();

        return DB::table('mrp_serials')->where('unit', $unit)->where('spare', true)->whereNotIn('status', [4, 10])->where('manufacture_status', '!=', 'Trading')->whereColumn('qty', '>', 'issued_qty')
            ->orderBy('wo_no')->orderBy('serial_no')->get(['wo_no', 'serial_no', 'tag_no', 'qty'])
            ->reject(fn ($s) => isset($taken[$s->serial_no]) || in_array(substr((string) $s->wo_no, -2), ['SD', 'SW', 'WE', 'WD'], true))->values();
    }

    /** A spare's BOM is the spare part itself, made from its tree or cluster, and is released at once without checking. */
    public function createSpare(int $unit, string $serialNo, User $by): object
    {
        $serial = $this->spareSerials($unit)->firstWhere('serial_no', $serialNo)
            ?? throw ValidationException::withMessages(['spare' => 'This serial is not an open spare without a BOM.']);
        [$type] = $this->partType((string) $serial->tag_no);
        if ($type === 'P') {
            throw ValidationException::withMessages(['spare' => "Tree/Cluster not available for the part number {$serial->tag_no} at {$serialNo}."]);
        }

        return DB::transaction(function () use ($unit, $serial, $by) {
            $no = $this->create($unit, $serial->serial_no, $by)->bom_no;
            // one per unit, as the desktop (BOMSparesD Quantity = 1): the assembly order and MRP multiply by the spare quantity
            $this->addLine($no, (string) $serial->tag_no, 1, null);
            $this->update($no, ['spare' => true, 'stage' => 'released', 'status' => 1, 'process_status' => 1, 'released_by_code' => $this->code($by), 'released_at' => now()]);
            $this->event($no, 'spare', $by, 'Spare BOM released from the part tree');

            return $this->find($no);
        });
    }

    /** Desktop BOM progress status: which sections are done. Only while the BOM is a draft. @param array<string, bool> $done */
    public function setProgress(string $bomNo, array $done): void
    {
        $this->mustBeDraft($bomNo);
        $this->update($bomNo, collect(self::PROGRESS)->keys()->mapWithKeys(fn ($k) => [$k => (bool) ($done[$k] ?? false)])->all());
    }

    /** Desktop Update BOM Remarks. */
    public function setRemarks(string $bomNo, string $remarks): void
    {
        $bom = $this->find($bomNo);
        if (in_array($bom->stage, ['superseded', 'cancelled'], true)) {
            throw ValidationException::withMessages(['remarks' => 'This BOM is no longer in use.']);
        }
        $this->update($bomNo, ['remarks' => mb_substr(trim($remarks), 0, 500) ?: null]);
    }

    /** @return Collection<int, object> */
    public function history(string $bomNo): Collection
    {
        return DB::table('bom_events')->where('bom_no', $bomNo)->orderBy('at')->orderBy('id')->get();
    }

    private function event(string $bomNo, string $event, ?User $by, ?string $note = null): void
    {
        DB::table('bom_events')->insert(['bom_no' => $bomNo, 'event' => $event, 'by_code' => $by ? $this->code($by) : null, 'at' => now(), 'note' => $note ? mb_substr($note, 0, 300) : null]);
    }

    private function mustBeDraft(string $bomNo): object
    {
        return $this->mustBe($bomNo, 'draft', 'Only a draft BOM can change.');
    }

    private function mustBe(string $bomNo, string $stage, string $message): object
    {
        $bom = $this->find($bomNo);
        if ($bom->held_at !== null) {
            throw ValidationException::withMessages(['bom' => 'This BOM is on hold. Amend it under Type B to go on.']);
        }
        if ($bom->stage !== $stage) {
            throw ValidationException::withMessages(['bom' => $message]);
        }

        return $bom;
    }

    private function update(string $bomNo, array $values): void
    {
        DB::table('bom_assemblies')->where('bom_no', $bomNo)->update($values + ['updated_at' => now()]);
    }

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }
}
