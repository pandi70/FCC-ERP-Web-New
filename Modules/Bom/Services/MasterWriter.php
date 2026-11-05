<?php

namespace Modules\Bom\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create and modify BOM masters with the desktop rules (PartcodeCreation, MaterialcodeCreation,
 * PartNumberCreation, Batchcode, Treecreation, ClusterCreation). Saving issues the record for
 * approval (IssueForApproval); changing an approved record sends it back for approval
 * (ChangesAfterApproval). Codes are given when the record is created and do not change.
 * Values the desktop kept in other columns go to `extra` under the old table name, like imports.
 */
class MasterWriter
{
    /** Part code form fields kept in `extra`: field => old PartCodeMaster column (lower case, as imports store it). */
    public const PART_CODE_EXTRA = ['ext1' => 'ext1', 'ext2' => 'ext2', 'design_input' => 'designinputdocument', 'schedule_drawing' => 'scheduledrawingavailable',
        'customer_part_no' => 'customer_part_no', 'mrp_code' => 'mrp_code', 'supplied_by' => 'partsupplied'];

    /** Material code form fields kept in `extra` (old MaterialCodeMaster columns). */
    public const MATERIAL_EXTRA = ['chemistry', 'mechanical', 'heattreatmentno', 'testcoupon', 'mtpt', 'rtut', 'rtreqd', 'componentgrp', 'componentcategory',
        'productseries1', 'coating', 'gaskettype', 'assemblycode', 'splrequirement'];

    public function __construct(private BomNumbering $numbers) {}

    /**
     * @param  array<string, mixed>  $d  kind (product | resource | customer) and the form fields
     */
    public function savePartCode(array $d, ?int $id, User $by): int
    {
        $details = $this->only($d, ['description', 'part_type', 'part_status', 'part_category', 'uom', 'ref_document', 'issue_no', 'weight', 'special_remarks', 'rspare', 'tooling_pattern_required', 'part_designed']);
        if (isset($d['schedule_drawing']) && $d['schedule_drawing'] !== '') {
            $d['schedule_drawing'] = $d['schedule_drawing'] === 'Yes' ? '1' : '0';
        }
        $extra = $this->only($d, array_diff_key(self::PART_CODE_EXTRA, ['ext1' => 1, 'ext2' => 1]));

        if ($id !== null) {
            if (($d['kind'] ?? null) === 'customer' && ($d['customer_part_no'] ?? '') !== '') {
                $details['suggested_part_code'] = trim($d['customer_part_no']); // where the desktop kept the customer's number
            }

            return $this->update('bom_part_codes', $id, $details, ['PartCodeMaster' => $extra], $by);
        }

        return $this->locked('part-codes', function () use ($d, $details, $extra, $by) {
            $values = match ($d['kind']) {
                'product' => $this->productCode($d),
                'resource' => ['part_code' => $code = $this->numbers->resourceCode(), 'pin' => $d['resource_table'], 'running_number' => substr($code, 3), 'group_code' => '8', 'prc' => 'R'],
                'customer' => ['part_code' => $code = $this->numbers->customerCode($d['customer']), 'pin' => $d['customer'], 'key_number' => '01',
                    'running_number' => substr($code, -8), 'suggested_part_code' => $d['customer_part_no'], 'prc' => 'C'],
            };
            $prc = $values['prc'];
            unset($values['prc']);

            return $this->insert('bom_part_codes', ['kind' => $prc] + $values + $details, ['PartCodeMaster' => array_filter($extra + ['prc_code' => $prc, 'ext1' => $d['ext1'] ?? null, 'ext2' => $d['ext2'] ?? null])], $by);
        });
    }

    /** @param array<string, mixed> $d category (material flag) and the form fields */
    public function saveMaterialCode(array $d, ?int $id, User $by): int
    {
        $details = $this->only($d, ['description', 'add_description', 'material_group', 'material_form', 'material_grade', 'base_spec', 'nace', 'ped', 'api',
            'impact_test', 'std_spl', 'material_status', 'ref_docs', 'issue_no', 'special_remarks', 'sub_material_code1', 'sub_material_code2', 'sub_material_code3', 'sub_material_code4']);
        $extra = $this->only($d, self::MATERIAL_EXTRA);

        if ($id !== null) {
            return $this->update('bom_material_codes', $id, $details, ['MaterialCodeMaster' => $extra], $by);
        }

        return $this->locked('material-codes', function () use ($d, $details, $extra, $by) {
            $code = $this->numbers->materialCode($d['category']);
            $type = DB::table('bom_reference_values')->where(['list' => 'material_flag', 'code' => $d['category']])->value('extra');
            $partType = json_decode((string) $type, true)['MaterialFlagMaster']['parttype'] ?? null;

            return $this->insert('bom_material_codes', ['mat_code' => $code, 'material_flag' => $d['category'], 'part_type' => $partType] + $details, ['MaterialCodeMaster' => array_filter($extra + ['runno' => (string) (int) substr($code, 3)])], $by);
        });
    }

    /** @param array<string, mixed> $d part_code, mat_code, batch_code and the form fields */
    public function savePartNumber(array $d, ?int $id, User $by): int
    {
        $details = $this->only($d, ['description', 'part_type', 'part_category', 'part_status', 'uom', 'estimated_cost', 'batch_size', 'recommended_stock',
            'estimated_weight', 'rec_spare', 'cert_code', 'tpi_code', 'inactive_reason']);
        $errors = [];
        if ($id === null) {
            $partCode = DB::table('bom_part_codes')->where('part_code', $d['part_code'])->first();
            if ($partCode === null) {
                $errors['form.part_code'] = 'Choose an existing part code.';
            } elseif (($partCode->part_type ?? null) !== null && $partCode->part_type !== $d['part_type']) {
                $errors['form.part_type'] = "Part type mismatches with part type in part code ({$partCode->part_type}).";
            }
            if ($d['mat_code'] !== '000' && ! DB::table('bom_material_codes')->where('mat_code', $d['mat_code'])->exists()) {
                $errors['form.mat_code'] = 'Choose an existing material code, or 000 when there is none.';
            }
            if (($d['batch_code'] ?? '') !== '' && ! DB::table('bom_batch_codes')->where('batch_code', $d['batch_code'])->exists()) {
                $errors['form.batch_code'] = 'Kindly choose valid batch code.';
            }
        }
        if ($d['part_category'] !== '0' && trim((string) ($d['special_remarks'] ?? '')) === '' && $id === null) {
            $errors['form.special_remarks'] = 'Kindly give remarks for a special category.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $extra = ['PartNumberMaster' => $this->only($d, ['special_remarks' => 'splpartremarks'])];
        unset($details['special_remarks']);

        if ($id !== null) {
            return $this->update('bom_part_numbers', $id, $details, $extra, $by);
        }
        $number = BomNumbering::partNumber($d['part_code'], $d['mat_code'], $d['batch_code'] ?? null);
        if (DB::table('bom_part_numbers')->where('part_number', $number)->exists()) {
            throw ValidationException::withMessages(['form.part_code' => "Part number {$number} already exists."]);
        }

        return $this->insert('bom_part_numbers', ['part_number' => $number, 'part_code' => $d['part_code'], 'mat_code' => $d['mat_code'],
            'batch_code' => ($d['batch_code'] ?? '') ?: null] + $details, $extra, $by);
    }

    /**
     * A batch code with its lines; changing it stores a new revision and keeps the old one.
     *
     * @param  list<array{description: string, ref_docs?: ?string, issue_no?: ?string}>  $lines
     */
    public function saveBatchCode(?string $batchCode, array $lines, User $by): string
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line.']);
        }

        return $this->locked('batch-codes', function () use ($batchCode, $lines, $by) {
            $code = $batchCode ?? $this->numbers->batchCode();
            $revision = $batchCode === null ? 1
                : (int) DB::table('bom_batch_codes')->where('batch_code', $batchCode)->pluck('revision_no')->map(fn ($r) => (int) $r)->max() + 1;
            foreach (array_values($lines) as $i => $line) {
                DB::table('bom_batch_codes')->insert([
                    'batch_code' => $code, 'revision_no' => (string) $revision, 'sno' => $i + 1, 'description' => $line['description'],
                    'ref_docs' => ($line['ref_docs'] ?? null) ?: $code, 'issue_no' => ($line['issue_no'] ?? null) ?: (string) $revision,
                    'created_by_code' => $this->code($by), 'legacy_created_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $code;
        });
    }

    /**
     * Tree (top part M or A) or cluster (top part X): the top part number and its children.
     *
     * @param  list<array{child_part_number: string, qty: mixed, lead_days?: mixed}>  $items
     */
    public function saveStructure(string $kind, ?string $no, string $parent, array $items, User $by): string
    {
        [$table, $column, $types, $label] = $kind === 'trees'
            ? ['bom_tree_items', 'tree_no', ['M', 'A'], 'Top part number shall be an M or A part.']
            : ['bom_cluster_items', 'cluster_no', ['X'], 'Cluster top part number shall be an X part.'];
        $top = DB::table('bom_part_numbers')->where('part_number', $parent)->first();
        $errors = [];
        if ($top === null) {
            $errors['parent'] = 'Top part number is not in the part number master.';
        } elseif (! in_array($top->part_type, $types, true)) {
            $errors['parent'] = $label;
        }
        $other = DB::table($table)->where('parent_part_number', $parent)->when($no !== null, fn ($q) => $q->where($column, '!=', $no))->value($column);
        if ($other !== null) {
            $errors['parent'] = ($kind === 'trees' ? 'Tree' : 'Cluster')." {$other} is already available for this part number.";
        }
        if ($items === []) {
            $errors['items'] = 'Add at least one child part number.';
        }
        $seen = [];
        $known = DB::table('bom_part_numbers')->whereIn('part_number', array_column($items, 'child_part_number'))->pluck('part_type', 'part_number');
        foreach ($items as $i => $item) {
            $child = $item['child_part_number'];
            match (true) {
                $child === '' => $errors["items.{$i}.child_part_number"] = 'Child part number is empty.',
                $child === $parent => $errors["items.{$i}.child_part_number"] = 'Child part number cannot be the top part number.',
                isset($seen[$child]) => $errors["items.{$i}.child_part_number"] = 'Part number already added.',
                ! isset($known[$child]) => $errors["items.{$i}.child_part_number"] = 'Not in the part number master.',
                ! is_numeric($item['qty']) || $item['qty'] <= 0 => $errors["items.{$i}.qty"] = 'Qty is empty.',
                default => null,
            };
            $seen[$child] = true;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->locked($kind, function () use ($kind, $table, $column, $no, $parent, $items, $known, $by) {
            $no ??= $kind === 'trees' ? $this->numbers->treeNo() : $this->numbers->clusterNo();
            DB::table($table)->where($column, $no)->delete();
            foreach (array_values($items) as $i => $item) {
                DB::table($table)->insert([
                    $column => $no, 'parent_part_number' => $parent, 'child_part_number' => $item['child_part_number'], 'order_by' => $i + 1,
                    'qty' => $item['qty'], 'part_type' => $known[$item['child_part_number']], 'lead_days' => is_numeric($item['lead_days'] ?? null) ? (int) $item['lead_days'] : null,
                    'created_by_code' => $this->code($by), 'legacy_created_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $no;
        });
    }

    /** Product part: Brisch key (component table) + running number + extensions; the user may type the actual code. */
    private function productCode(array $d): array
    {
        $running = $this->numbers->productRunning($d['part_group'], $d['component_table']);
        $suggested = BomNumbering::productCode($d['component_table'], $running, $d['ext1'] ?? null, $d['ext2'] ?? null);
        $actual = trim((string) ($d['part_code'] ?? '')) ?: $suggested;
        if (DB::table('bom_part_codes')->where('part_code', $actual)->exists()) {
            throw ValidationException::withMessages(['form.part_code' => "Part code {$actual} already exists."]);
        }

        return ['part_code' => $actual, 'suggested_part_code' => $suggested, 'pin' => $d['part_group'], 'key_number' => $d['component_table'],
            'running_number' => $running, 'group_code' => $d['part_group'], 'prc' => 'P'];
    }

    private function insert(string $table, array $values, array $extra, User $by): int
    {
        return DB::table($table)->insertGetId($values + [
            'approval_status' => 'awaiting', 'extra' => json_encode(array_filter($extra)) ?: null,
            'created_by_code' => $this->code($by), 'legacy_created_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Changes go back for approval (ChangesAfterApproval); `extra` is merged per old table. */
    private function update(string $table, int $id, array $values, array $extra, User $by): int
    {
        $row = DB::table($table)->find($id) ?? abort(404);
        $stored = json_decode((string) $row->extra, true) ?: [];
        foreach ($extra as $source => $fields) {
            $stored[$source] = array_filter(array_replace($stored[$source] ?? [], $fields), fn ($v) => $v !== null && $v !== '');
        }
        DB::table($table)->where('id', $id)->update($values + [
            'approval_status' => 'awaiting', 'return_reason' => null, 'extra' => json_encode(array_filter($stored)) ?: null,
            'modified_by_code' => $this->code($by), 'legacy_modified_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** One creation at a time per sequence, so two users never get the same number. */
    private function locked(string $sequence, Closure $work): mixed
    {
        return Cache::lock("bom-numbering:{$sequence}", 15)->block(10, fn () => DB::transaction($work));
    }

    /** @param array<int|string, string> $keys field, or field => extra key */
    private function only(array $d, array $keys): array
    {
        $out = [];
        foreach ($keys as $field => $key) {
            $field = is_int($field) ? $key : $field;
            if (array_key_exists($field, $d)) {
                $value = is_string($d[$field]) ? trim($d[$field]) : $d[$field];
                $out[$key] = $value === '' ? null : $value;
            }
        }

        return $out;
    }

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }
}
