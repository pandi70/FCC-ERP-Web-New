<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Part codes are product parts, resource part numbers or customer part numbers (old
| PartCodeMaster.PRC_Code P / R / C), each with its own screen as in the desktop menu.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bom_part_codes', function (Blueprint $table) {
            $table->char('kind', 1)->default('P')->after('part_code'); // P product | R resource | C customer
            $table->index('kind');
        });

        DB::table('bom_part_codes')->select(['id', 'extra'])->orderBy('id')->chunkById(1000, function ($rows) {
            $ids = ['R' => [], 'C' => []];
            foreach ($rows as $row) {
                $code = strtoupper((string) (json_decode((string) $row->extra, true)['PartCodeMaster']['prc_code'] ?? 'P'));
                if (isset($ids[$code])) {
                    $ids[$code][] = $row->id;
                }
            }
            foreach ($ids as $kind => $list) {
                if ($list !== []) {
                    DB::table('bom_part_codes')->whereIn('id', $list)->update(['kind' => $kind]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('bom_part_codes', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
