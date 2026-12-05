<?php

namespace Modules\Bom\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** BOM reports (desktop View and Reports menus: BOM status, W/o and serial wise BOM, in-complete list, parts added and deleted, codes used in a work order). */
class BomReportService
{
    /** key => [label, group, filters used, description, state choices] */
    public const REPORTS = [
        'status' => ['BOM status', 'BOM', ['from', 'to', 'wo', 'serial', 'state'], 'Every BOM with its stage, hold, amendment and progress.', AssemblyBomService::STAGES],
        'lines' => ['BOM lines (W/o and serial wise)', 'BOM', ['wo', 'serial', 'part', 'state'], 'Part numbers of each BOM, with cluster items under their cluster.', AssemblyBomService::STAGES],
        'incomplete' => ['In-complete list', 'BOM', ['wo', 'serial'], 'Lines of open and live BOMs whose part is not approved, or whose tree or cluster is empty.'],
        'changes' => ['Parts added and deleted', 'Amendments', ['from', 'to', 'wo', 'serial'], 'What each amendment changed against the revision before it.'],
        'usage' => ['Codes used in a work order', 'Usage', ['wo', 'part'], 'Part numbers, part codes and material codes used in the live BOMs of each work order.'],
    ];

    /** @return array<string, array<int, mixed>> */
    public function reports(): array
    {
        return self::REPORTS;
    }

    /** @return array<string, string> */
    public function months(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>}
     */
    public function run(string $report, array $f): array
    {
        return match ($report) {
            'status' => $this->status($f),
            'lines' => $this->lines($f),
            'incomplete' => $this->incomplete($f),
            'changes' => $this->changes($f),
            'usage' => $this->usage($f),
        };
    }

    private function boms(array $f, bool $dates = false): Builder
    {
        return DB::table('bom_assemblies as b')
            ->when(($f['wo'] ?? '') !== '', fn ($q) => $q->where('b.wo_no', 'like', '%'.$f['wo'].'%'))
            ->when(($f['serial'] ?? '') !== '', fn ($q) => $q->where('b.serial_no', 'like', '%'.$f['serial'].'%'))
            ->when(($f['state'] ?? '') !== '', fn ($q) => $q->where('b.stage', $f['state']))
            ->when($dates && ($f['from'] ?? '') !== '', fn ($q) => $q->where('b.bom_date', '>=', $f['from']))
            ->when($dates && ($f['to'] ?? '') !== '', fn ($q) => $q->where('b.bom_date', '<=', $f['to']));
    }

    private function status(array $f): array
    {
        $categories = DB::table('bom_amendment_categories')->pluck('description', 'code');
        $rows = $this->boms($f, true)->orderByDesc('b.bom_date')->orderByDesc('b.bom_no')
            ->selectRaw('b.*, (SELECT COUNT(*) FROM bom_assembly_lines l WHERE l.bom_no = b.bom_no) as line_count')->get()
            ->map(function ($b) use ($categories) {
                $done = collect(AssemblyBomService::PROGRESS)->keys()->filter(fn ($k) => (bool) $b->{$k})->count();

                return ['bom' => $b->bom_no, 'date' => $this->date($b->bom_date), 'wo' => $b->wo_no, 'serial' => $b->serial_no, 'tag' => $b->tag_no, 'lines' => (int) $b->line_count,
                    'stage' => AssemblyBomService::STAGES[$b->stage] ?? $b->stage, 'hold' => $b->held_at ? 'On hold' : '', 'spare' => $b->spare ? 'Yes' : '',
                    'amend' => $b->amend_type ? "Type {$b->amend_type}".($b->amend_category ? ' - '.($categories[$b->amend_category] ?? $b->amend_category) : '') : '',
                    'progress' => $done === count(AssemblyBomService::PROGRESS) ? 'Complete' : ($done > 0 ? "{$done} of ".count(AssemblyBomService::PROGRESS) : ''),
                    'released' => $this->date($b->released_at), 'planned' => $this->date($b->planned_at)];
            });

        return $this->result(['bom' => 'BOM', 'date' => 'BOM date', 'wo' => 'WO', 'serial' => 'Serial', 'tag' => 'Tag', 'lines' => 'Lines', 'stage' => 'Stage', 'hold' => 'Hold', 'spare' => 'Spare',
            'amend' => 'Amendment', 'progress' => 'Progress', 'released' => 'Released', 'planned' => 'For indent'], $rows, ['lines']);
    }

    private function lines(array $f): array
    {
        $boms = $this->boms($f)->orderBy('b.wo_no')->orderBy('b.serial_no')->get(['b.bom_no', 'b.wo_no', 'b.serial_no', 'b.stage'])->keyBy('bom_no');
        $names = fn (Collection $parts) => DB::table('bom_part_numbers')->whereIn('part_number', $parts->unique()->all())->pluck('description', 'part_number');
        $lines = DB::table('bom_assembly_lines')->whereIn('bom_no', $boms->keys()->all())->orderBy('bom_no')->orderBy('sno')->get();
        $clusters = DB::table('bom_assembly_cluster_lines')->whereIn('bom_no', $boms->keys()->all())->get()->groupBy(fn ($c) => $c->bom_no.'|'.$c->cluster_no);
        $desc = $names($lines->pluck('part_number')->merge($clusters->flatten()->pluck('part_number')));
        $part = trim((string) ($f['part'] ?? ''));
        $rows = collect();
        foreach ($lines as $l) {
            $b = $boms[$l->bom_no];
            $row = fn ($p, $qty, $type, $under) => ['wo' => $b->wo_no, 'serial' => $b->serial_no, 'bom' => $b->bom_no, 'sno' => (int) $l->sno, 'section' => $l->section, 'part' => $p, 'description' => $desc[$p] ?? null, 'qty' => (float) $qty, 'type' => $type, 'under' => $under];
            $rows->push($row($l->part_number, $l->qty, $l->part_type, $l->part_name));
            if ($l->part_type === 'X') {
                foreach ($clusters[$l->bom_no.'|'.$l->part_name] ?? [] as $c) {
                    $rows->push($row($c->part_number, (float) $c->qty * (float) $l->qty, $c->part_type, "in {$l->part_number}"));
                }
            }
        }
        if ($part !== '') {
            $rows = $rows->filter(fn ($r) => stripos((string) $r['part'], $part) !== false);
        }

        return $this->result(['wo' => 'WO', 'serial' => 'Serial', 'bom' => 'BOM', 'sno' => 'S.no', 'section' => 'Sec.', 'part' => 'Part number', 'description' => 'Description', 'qty' => 'Qty', 'type' => 'Type', 'under' => 'Tree / cluster'], $rows, ['qty']);
    }

    /** Desktop InCompletePN and InCompleteTreeCluster. */
    private function incomplete(array $f): array
    {
        $boms = $this->boms($f)->whereIn('b.stage', ['draft', 'checking', 'released', 'live'])->get(['b.bom_no', 'b.wo_no', 'b.serial_no', 'b.stage'])->keyBy('bom_no');
        $lines = DB::table('bom_assembly_lines as l')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->whereIn('l.bom_no', $boms->keys()->all())
            ->orderBy('l.bom_no')->orderBy('l.sno')->get(['l.*', 'p.description', 'p.approval_status']);
        $trees = DB::table('bom_tree_items')->whereIn('parent_part_number', $lines->pluck('part_number')->all())->distinct()->pluck('parent_part_number')->flip();
        $clusters = DB::table('bom_assembly_cluster_lines')->whereIn('bom_no', $boms->keys()->all())->get()->groupBy(fn ($c) => $c->bom_no.'|'.$c->cluster_no);
        $rows = $lines->map(function ($l) use ($trees, $clusters) {
            $why = match (true) {
                $l->approval_status === null => 'Not in the part number master',
                $l->approval_status !== 'approved' => 'Part number not approved',
                in_array($l->part_type, ['M', 'A'], true) && ! isset($trees[$l->part_number]) => 'Made part with no tree',
                $l->part_type === 'X' && ! isset($clusters[$l->bom_no.'|'.$l->part_name]) => 'Cluster with no items',
                default => null,
            };

            return $why === null ? null : ['bom' => $l->bom_no, 'part' => $l->part_number, 'description' => $l->description, 'type' => $l->part_type, 'reason' => $why];
        })->filter()->map(fn ($r) => ['wo' => $boms[$r['bom']]->wo_no, 'serial' => $boms[$r['bom']]->serial_no, 'stage' => AssemblyBomService::STAGES[$boms[$r['bom']]->stage] ?? ''] + $r);

        return $this->result(['wo' => 'WO', 'serial' => 'Serial', 'bom' => 'BOM', 'stage' => 'Stage', 'part' => 'Part number', 'description' => 'Description', 'type' => 'Type', 'reason' => 'Why incomplete'], $rows, []);
    }

    /** Desktop Parts Added and Parts Deleted reports. */
    private function changes(array $f): array
    {
        $boms = $this->boms($f, true)->whereNotNull('b.old_bom_no')->orderByDesc('b.bom_date')->get(['b.bom_no', 'b.old_bom_no', 'b.wo_no', 'b.serial_no', 'b.bom_date', 'b.amend_type']);
        $qty = fn (string $bom) => DB::table('bom_assembly_lines')->where('bom_no', $bom)->groupBy('part_number')->selectRaw('part_number, SUM(qty) as qty')->pluck('qty', 'part_number')->map(fn ($q) => (float) $q);
        $rows = collect();
        foreach ($boms as $b) {
            [$new, $old] = [$qty($b->bom_no), $qty($b->old_bom_no)];
            foreach ($new->keys()->merge($old->keys())->unique()->sort() as $part) {
                $change = match (true) {
                    ! isset($old[$part]) => 'Added',
                    ! isset($new[$part]) => 'Deleted',
                    abs($old[$part] - $new[$part]) > 0.0005 => 'Qty changed',
                    default => null,
                };
                if ($change !== null) {
                    $rows->push(['bom' => $b->bom_no, 'old' => $b->old_bom_no, 'type' => $b->amend_type ? "Type {$b->amend_type}" : '', 'date' => $this->date($b->bom_date), 'wo' => $b->wo_no, 'serial' => $b->serial_no,
                        'part' => $part, 'change' => $change, 'old_qty' => $old[$part] ?? 0.0, 'new_qty' => $new[$part] ?? 0.0]);
                }
            }
        }
        $names = DB::table('bom_part_numbers')->whereIn('part_number', $rows->pluck('part')->unique()->all())->pluck('description', 'part_number');
        $rows = $rows->map(fn ($r) => $r + ['description' => $names[$r['part']] ?? null]);

        return $this->result(['bom' => 'BOM', 'old' => 'Amends', 'type' => 'Amendment', 'date' => 'Date', 'wo' => 'WO', 'serial' => 'Serial', 'part' => 'Part number', 'description' => 'Description', 'change' => 'Change', 'old_qty' => 'Old qty', 'new_qty' => 'New qty'], $rows, []);
    }

    /** Desktop TotalPCMCPNTreeClusterusedinWorkorder. */
    private function usage(array $f): array
    {
        $rows = DB::table('bom_assembly_lines as l')->join('bom_assemblies as b', 'b.bom_no', '=', 'l.bom_no')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')
            ->where('b.stage', 'live')->when(($f['wo'] ?? '') !== '', fn ($q) => $q->where('b.wo_no', 'like', '%'.$f['wo'].'%'))->when(($f['part'] ?? '') !== '', fn ($q) => $q->where('l.part_number', 'like', '%'.$f['part'].'%'))
            ->groupBy('b.wo_no', 'l.part_number', 'p.description', 'p.part_code', 'p.mat_code', 'l.part_type', 'l.part_name')->orderBy('b.wo_no')->orderBy('l.part_number')
            ->selectRaw('b.wo_no, l.part_number, p.description, p.part_code, p.mat_code, l.part_type, l.part_name, SUM(l.qty) as qty, COUNT(DISTINCT b.serial_no) as serials')->get()
            ->map(fn ($r) => ['wo' => $r->wo_no, 'part' => $r->part_number, 'description' => $r->description, 'part_code' => $r->part_code, 'mat_code' => $r->mat_code, 'type' => $r->part_type, 'under' => $r->part_name, 'serials' => (int) $r->serials, 'qty' => (float) $r->qty]);

        return $this->result(['wo' => 'WO', 'part' => 'Part number', 'description' => 'Description', 'part_code' => 'Part code', 'mat_code' => 'Material code', 'type' => 'Type', 'under' => 'Tree / cluster', 'serials' => 'Serials', 'qty' => 'Total qty'], $rows, ['qty']);
    }

    private function result(array $columns, Collection $rows, array $sum): array
    {
        $totals = [];
        foreach ($sum as $col) {
            $totals[$col] = round($rows->sum(fn ($r) => (float) ($r[$col] ?? 0)), 2);
        }

        return ['columns' => $columns, 'rows' => $rows->values(), 'totals' => $totals, 'money' => []];
    }

    private function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }
}
