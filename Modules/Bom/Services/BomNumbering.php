<?php

namespace Modules\Bom\Services;

use Illuminate\Support\Facades\DB;

/**
 * Next codes, as the desktop creation screens work them out (highest existing + 1):
 *
 *   product part code    Brisch key + 3-digit running no. per part group + key, + "/ext1" + "/ext2"   1171003/01
 *   resource part code   "R" + 2-digit year + 8-digit running no.                                    R2500000465
 *   customer part code   customer id + 9-digit running no.                                           K1000000001
 *   material code        category prefix + 3-digit running no.                                       M01173
 *   tree / cluster       "TREEA" + 4-digit no. / "CLUSTER" + no.                                      TREEA1748
 *   batch code           "P" + 4-digit no.                                                            P0006
 *   part number          part code - material code [- batch code]                                    1001001-M01122-P0006
 *
 * Call inside the transaction that inserts the record; callers lock per sequence.
 */
class BomNumbering
{
    /** Material category (flag) => code prefix (desktop ColorChanges / MatCodeRunNoN). */
    public const MATERIAL_PREFIX = [
        'M01' => 'M01', 'M03' => 'M03', 'M06' => 'M06', 'M07' => 'M07', 'M08' => 'M08', 'M09' => 'M09', 'M10' => 'M10', 'M11' => 'M11',
        'MR09' => 'M02', 'MR10' => 'M04', 'MR11' => 'M05',
    ];

    public function productRunning(string $partGroup, string $key): string
    {
        $max = DB::table('bom_part_codes')->where('pin', $partGroup)->where('key_number', $key)->pluck('running_number')
            ->filter(fn ($v) => ctype_digit((string) $v))->map(fn ($v) => (int) $v)->max();

        return str_pad((string) ((int) $max + 1), 3, '0', STR_PAD_LEFT);
    }

    public static function productCode(string $key, string $running, ?string $ext1, ?string $ext2): string
    {
        return $key.$running.($ext1 !== null && $ext1 !== '' ? '/'.$ext1 : '').($ext2 !== null && $ext2 !== '' ? '/'.$ext2 : '');
    }

    public function resourceCode(?int $year = null): string
    {
        $prefix = 'R'.str_pad((string) (($year ?? (int) now()->format('y')) % 100), 2, '0', STR_PAD_LEFT);

        return $prefix.$this->next('bom_part_codes', 'part_code', $prefix, 8);
    }

    public function customerCode(string $customerId): string
    {
        return $customerId.$this->next('bom_part_codes', 'part_code', $customerId, 9);
    }

    public function materialCode(string $flag): string
    {
        $prefix = self::MATERIAL_PREFIX[$flag] ?? throw new \InvalidArgumentException("Unknown material category {$flag}.");

        return $prefix.$this->next('bom_material_codes', 'mat_code', $prefix, 3);
    }

    public function treeNo(): string
    {
        return 'TREEA'.$this->next('bom_tree_items', 'tree_no', 'TREEA', 4);
    }

    public function clusterNo(): string
    {
        return 'CLUSTER'.$this->next('bom_cluster_items', 'cluster_no', 'CLUSTER', 0);
    }

    public function batchCode(): string
    {
        return 'P'.$this->next('bom_batch_codes', 'batch_code', 'P', 4);
    }

    public static function partNumber(string $partCode, string $matCode, ?string $batchCode): string
    {
        return $partCode.'-'.$matCode.($batchCode !== null && $batchCode !== '' ? '-'.$batchCode : '');
    }

    /** Highest number after the prefix among codes that are prefix + digits only, plus one, zero-padded. */
    private function next(string $table, string $column, string $prefix, int $digits): string
    {
        $max = DB::table($table)->where($column, 'like', addcslashes($prefix, '%_\\').'%')->distinct()->pluck($column)
            ->map(fn ($code) => substr((string) $code, strlen($prefix)))
            ->filter(fn ($rest) => ctype_digit($rest) && ($digits === 0 || strlen($rest) === $digits))
            ->map(fn ($rest) => (int) $rest)
            ->max();

        return str_pad((string) ((int) $max + 1), $digits, '0', STR_PAD_LEFT);
    }
}
