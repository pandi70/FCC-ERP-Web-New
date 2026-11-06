<?php

namespace Modules\Stores\Services;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;

/** Type-ahead results with the store stock, shared by the stock screens. */
class PartSearch
{
    /** @return list<array{value: string, label: string, meta: string}> */
    public function search(string $term, string $by): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $column = $by === 'description' ? 'p.description' : 'p.part_number';
        $query = DB::table('bom_part_numbers as p')->leftJoin('str_stock as s', fn ($j) => $j->on('s.part_number', '=', 'p.part_number')->where('s.unit', app(UnitContext::class)->id()));
        foreach (preg_split('/\s+/', $term) as $word) {
            $query->where($column, 'like', "%{$word}%");
        }

        return $query->orderByDesc('s.on_hand')->orderBy('p.part_number')->limit(25)->get(['p.part_number', 'p.description', 's.on_hand'])
            ->map(fn ($p) => ['value' => $p->part_number, 'label' => (string) $p->description, 'meta' => 'Stock '.(float) $p->on_hand])->all();
    }
}
