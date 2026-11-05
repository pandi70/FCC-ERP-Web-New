<?php

namespace Modules\Bom\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reads the master definitions of config/masters.php. */
final class BomMasters
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return config('fcc_bom_masters', []);
    }

    /** Masters that have an old table to import (not the resource / customer part number pages). @return array<string, array<string, mixed>> */
    public static function importable(): array
    {
        return array_filter(self::all(), fn ($d) => ! isset($d['variant_of']));
    }

    /** @return array<string, mixed> */
    public static function definition(string $master): array
    {
        return self::all()[$master] ?? throw new InvalidArgumentException("Unknown BOM master [{$master}].");
    }

    public static function exists(string $master): bool
    {
        return array_key_exists($master, self::all());
    }

    /** New column => label, from the column maps (first old name wins). @return array<string, string> */
    public static function fields(string $master): array
    {
        $def = self::definition($master);
        $fields = $def['list'] ?? [];
        foreach ($def['sources'] ?? (isset($def['variant_of']) ? self::definition($def['variant_of'])['sources'] : []) as $map) {
            foreach ($map as $old => [$new]) {
                $fields[$new] ??= $old;
            }
        }

        return $fields;
    }

    /**
     * Names of reference codes used by a record: field => [code => name].
     *
     * @return array<string, array<string, string>>
     */
    public static function referenceNames(string $master, object $record): array
    {
        $names = [];
        foreach (self::definition($master)['reference'] ?? [] as $field => $list) {
            $code = $record->{$field} ?? null;
            if (is_array($list)) {
                [$list, $prefix] = $list;
                $code = $code === null || $code === '' || ($record->{$prefix} ?? null) === null ? null : $record->{$prefix}.'-'.$code;
            }
            if ($code !== null && $code !== '') {
                $name = DB::table('bom_reference_values')->where('list', $list)->where('code', $code)->value('name');
                if ($name !== null) {
                    $names[$field] = $name;
                }
            }
        }

        return $names;
    }
}
