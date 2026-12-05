<?php

namespace Modules\Bom\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The standard cost book (old StdCostBook / BOMStdCostMaster): a valve's standard cost by size, class, seat bore, trim and body material. */
class CostBookService
{
    public const KEYS = ['valve_size' => 'Valve size', 'rating' => 'Class', 'seat_bore' => 'Seat bore', 'trim_type' => 'Trim type', 'balancing' => 'Balancing', 'body_style' => 'Body style'];

    /** $data: the six key fields and cost_wcb, cost_cf8m, cost_lcb, cost_a4, cost_a6. */
    public function save(?int $id, array $data, User $by): int
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $k) {
            $values[$k] = mb_substr(trim((string) ($data[$k] ?? '')), 0, $k === 'valve_size' || $k === 'seat_bore' ? 10 : ($k === 'rating' ? 20 : 30));
        }
        $errors = [];
        if ($values['valve_size'] === '') {
            $errors['cost.valve_size'] = 'Give the valve size.';
        }
        if ($values['rating'] === '') {
            $errors['cost.rating'] = 'Give the class.';
        }
        $any = false;
        foreach (array_keys(config('fcc_bom_trim.cost_materials')) as $m) {
            $v = trim((string) ($data["cost_{$m}"] ?? ''));
            if ($v === '') {
                $values["cost_{$m}"] = null;

                continue;
            }
            if (! is_numeric($v) || (float) $v < 0) {
                $errors["cost.cost_{$m}"] = 'Give a cost of 0 or more.';
            }
            $values["cost_{$m}"] = (float) $v;
            $any = true;
        }
        if (! $any && ! isset($errors['cost.valve_size'])) {
            $errors['cost.cost_wcb'] = 'Give the cost for at least one body material.';
        }
        if ($errors === [] && DB::table('bom_std_costs')->where(array_intersect_key($values, self::KEYS))->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            $errors['cost.valve_size'] = 'A cost for this size, class, seat bore, trim and body style already exists.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $values += ['updated_by_code' => $by->empcode, 'updated_at' => now()];
        if ($id) {
            if (! DB::table('bom_std_costs')->where('id', $id)->exists()) {
                throw ValidationException::withMessages(['cost' => 'That cost no longer exists.']);
            }
            DB::table('bom_std_costs')->where('id', $id)->update($values);

            return $id;
        }

        return DB::table('bom_std_costs')->insertGetId($values + ['created_by_code' => $by->empcode, 'created_at' => now()]);
    }

    public function delete(int $id): void
    {
        DB::table('bom_std_costs')->where('id', $id)->delete();
    }
}
