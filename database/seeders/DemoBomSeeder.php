<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Bom\Services\AssemblyBomService;
use Modules\Bom\Services\EcoService;
use RuntimeException;

/**
 * DEMO DATA for trying the Bill of Materials screens on a development PC: parts, a tree and a cluster, a document,
 * and BOMs at every step (draft, for checking, live, amended under Type A, held, spare), with an ECO.
 * Every row it makes starts with DEMO, so it never touches real data. Never run on the live system.
 *
 *   php artisan db:seed --class=DemoBomSeeder     (runs again cleanly)
 *   php artisan bom:demo-clear                   (removes it)
 */
class DemoBomSeeder extends Seeder
{
    public const WO = 'DEMO26EX';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be loaded in production.');
        }
        self::clear();
        $by = User::query()->where('username', 'admin')->first() ?? User::query()->firstOrFail();
        $now = now();

        // Masters: a valve body made from a casting, a gasket kit cluster, a trim set and a spare plug
        foreach ([
            ['DEMO-BODY', 'DEMO Valve body 2in 300#', 'DEMO-PC-BODY', 'Each'], ['DEMO-CASTING', 'DEMO Body casting WCB', 'DEMO-PC-CAST', 'Each'],
            ['DEMO-BONNET', 'DEMO Bonnet 2in', 'DEMO-PC-BONNET', 'Each'], ['DEMO-PLUG', 'DEMO Plug SS316', 'DEMO-PC-PLUG', 'Each'], ['DEMO-BAR', 'DEMO Round bar SS316 40mm', 'DEMO-PC-BAR', 'mm'],
            ['DEMO-SEAT', 'DEMO Seat ring SS316', 'DEMO-PC-SEAT', 'Each'], ['DEMO-KIT', 'DEMO Gasket and packing kit', 'DEMO-PC-KIT', 'Set'], ['DEMO-GASKET', 'DEMO Spiral wound gasket', 'DEMO-PC-GASKET', 'Each'],
            ['DEMO-PACKING', 'DEMO PTFE packing set', 'DEMO-PC-PACKING', 'Set'], ['DEMO-ACTUATOR', 'DEMO Spring diaphragm actuator', 'DEMO-PC-ACT', 'Each'], ['DEMO-POSITIONER', 'DEMO Smart positioner', 'DEMO-PC-POS', 'Each'],
        ] as [$part, $description, $code, $uom]) {
            DB::table('bom_part_codes')->insert(['part_code' => $code, 'description' => $description, 'part_type' => 'P', 'ref_document' => $part === 'DEMO-PLUG' ? 'DEMO-DRG-001' : null, 'issue_no' => 1, 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('bom_part_numbers')->insert(['part_number' => $part, 'part_code' => $code, 'description' => $description, 'uom' => $uom, 'part_status' => 'A', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('bom_documents')->insert(['ref_document' => 'DEMO-DRG-001', 'issue_no' => 1, 'description' => 'DEMO Plug drawing', 'status' => 2, 'created_at' => $now, 'updated_at' => $now]);
        foreach ([['DEMO-TREE-BODY', 'DEMO-BODY', 'DEMO-CASTING', 1], ['DEMO-TREE-PLUG', 'DEMO-PLUG', 'DEMO-BAR', 120]] as [$tree, $parent, $child, $qty]) {
            DB::table('bom_tree_items')->insert(['tree_no' => $tree, 'parent_part_number' => $parent, 'child_part_number' => $child, 'qty' => $qty, 'part_type' => 'P', 'order_by' => 1, 'lead_days' => 0]);
        }
        foreach ([['DEMO-GASKET', 2], ['DEMO-PACKING', 1]] as $i => [$child, $qty]) {
            DB::table('bom_cluster_items')->insert(['cluster_no' => 'DEMO-CLUSTER-KIT', 'parent_part_number' => 'DEMO-KIT', 'child_part_number' => $child, 'qty' => $qty, 'part_type' => 'P', 'order_by' => $i + 1, 'lead_days' => 0]);
        }

        // Serials of one demo work order, and a spare
        foreach (range(1, 6) as $i) {
            DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => sprintf('DEMO-001-%03d', $i), 'tag_no' => sprintf('DEMO-FV-%03d', $i), 'qty' => 1, 'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('mrp_serials')->insert(['unit' => 1, 'wo_no' => self::WO, 'serial_no' => 'DEMO-002-001', 'tag_no' => 'DEMO-PLUG', 'qty' => 4, 'spare' => true, 'status' => 0, 'hold_status' => 'R', 'manufacture_status' => 'Manufactured', 'created_at' => $now, 'updated_at' => $now]);

        $boms = app(AssemblyBomService::class);
        $make = function (string $serial) use ($boms, $by): string {
            $no = $boms->create(1, $serial, $by)->bom_no;
            foreach ([['DEMO-BODY', 1, 'A'], ['DEMO-BONNET', 1, 'A'], ['DEMO-PLUG', 1, 'B'], ['DEMO-SEAT', 1, 'B'], ['DEMO-KIT', 1, 'B'], ['DEMO-ACTUATOR', 1, 'C'], ['DEMO-POSITIONER', 1, 'D']] as [$part, $qty, $section]) {
                $boms->addLine($no, $part, $qty, $section);
            }
            DB::table('bom_assemblies')->where('bom_no', $no)->update(['remarks' => 'DEMO BOM']);

            return $no;
        };
        $live = function (string $no) use ($boms, $by): void {
            $boms->issueForChecking($no, $by);
            $boms->release($no, $by);
            $boms->releaseForIndent($no, now()->addDays(30)->toDateString(), now()->addDays(50)->toDateString(), $by);
        };

        $make('DEMO-001-001');                                                              // draft
        $boms->issueForChecking($make('DEMO-001-002'), $by);                                // for checking
        $live($make('DEMO-001-003'));                                                       // live
        $amended = $make('DEMO-001-004');
        $live($amended);
        $boms->addLine($boms->amend($amended, $by, 'A', '1')->bom_no, 'DEMO-GASKET', 2, 'B');    // Type A amendment in progress
        $held = $make('DEMO-001-005');
        $live($held);
        $boms->hold($held, $by);                                                            // on hold
        $boms->setProgress($make('DEMO-001-006'), ['done_body' => true, 'done_trim' => true]);  // draft with progress
        $boms->createSpare(1, 'DEMO-002-001', $by);                                          // spare, released at once

        // An engineering change on the plug drawing, accepted and prepared
        $ecos = app(EcoService::class);
        $eco = $ecos->request(['eco_type' => 'A', 'doc_type' => 2, 'doc_no' => 'DEMO-DRG-001', 'part_reference' => 'DEMO-PC-PLUG', 'request_text' => 'DEMO: change plug seat angle to 30 degrees'], $by);
        $ecos->decide($eco->eco_no, true, true, null, $by);
        $ecos->saveEco($eco->eco_no, ['change_text' => 'DEMO: seat angle 30 degrees for tighter shut-off', 'change_category' => 1, 'customer_approval' => '0', 'impact_supplied' => '1', 'impact_top_part' => '0'], [], $by);
    }

    /** Removes every DEMO row the seeder makes. */
    public static function clear(): void
    {
        $boms = DB::table('bom_assemblies')->where('wo_no', self::WO)->pluck('bom_no');
        DB::table('bom_assembly_lines')->whereIn('bom_no', $boms)->delete();
        DB::table('bom_assembly_cluster_lines')->whereIn('bom_no', $boms)->delete();
        DB::table('bom_events')->whereIn('bom_no', $boms)->delete();
        DB::table('bom_assemblies')->whereIn('bom_no', $boms)->delete();
        DB::table('mrp_serials')->where('wo_no', self::WO)->delete();
        $ecos = DB::table('bom_ecos')->where('doc_no', 'like', 'DEMO-%')->pluck('eco_no');
        DB::table('bom_eco_codes')->whereIn('eco_no', $ecos)->delete();
        DB::table('bom_eco_dispositions')->whereIn('eco_no', $ecos)->delete();
        DB::table('bom_ecos')->whereIn('eco_no', $ecos)->delete();
        DB::table('bom_document_revisions')->where('ref_document', 'like', 'DEMO-%')->delete();
        DB::table('bom_documents')->where('ref_document', 'like', 'DEMO-%')->delete();
        DB::table('bom_tree_items')->where('tree_no', 'like', 'DEMO-%')->delete();
        DB::table('bom_cluster_items')->where('cluster_no', 'like', 'DEMO-%')->delete();
        DB::table('bom_part_numbers')->where('part_number', 'like', 'DEMO-%')->delete();
        DB::table('bom_part_codes')->where('part_code', 'like', 'DEMO-%')->delete();
    }
}
