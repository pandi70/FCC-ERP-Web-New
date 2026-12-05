<?php

namespace Modules\Bom\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports what the old ERP kept about each BOM's path (desktop BOMchecked, BOMAmenddetails, BOMHolddetails, and from BOMMaster the
 * progress ticks, remarks, amendment type and category and hold). Reads CSV exports named after the tables. Safe to run again.
 */
class ImportOldBomHistory extends Command
{
    protected $signature = 'bom:import-old-history {folder}';

    protected $description = 'Import the check, amendment and hold history of old BOMs';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $boms = DB::table('bom_assemblies')->pluck('stage', 'bom_no');
        $at = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateTimeString();
        $s = fn ($v, int $max = 20) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);

        DB::table('bom_events')->where('note', 'like', 'Old ERP%')->delete();
        $events = [];
        $add = function (string $bom, string $event, ?string $by, ?string $when, string $note) use (&$events, $boms) {
            if (isset($boms[$bom]) && $when !== null) {
                $events[] = ['bom_no' => $bom, 'event' => $event, 'by_code' => $by, 'at' => $when, 'note' => $note];
            }
        };
        foreach (CsvReader::rows("{$dir}/BOMchecked.csv") as $r) {
            $bom = trim($r['bomnum']);
            $add($bom, 'issued', $s($r['bomreleasetocheckby']), $at($r['bomreleasetocheckdt']), 'Old ERP: issued for checking');
            $add($bom, 'released', $s($r['bomcheckedby']), $at($r['bomcheckeddt']), 'Old ERP: checked and released');
        }
        foreach (CsvReader::rows("{$dir}/BOMAmenddetails.csv") as $r) {
            $add(trim($r['bomnum']), 'amended', $s($r['amendempcode']), $at($r['amenddate']), 'Old ERP: amended');
        }
        $holds = [];
        foreach (CsvReader::rows("{$dir}/BOMHolddetails.csv") as $r) {
            $bom = trim($r['bomnum']);
            $add($bom, 'held', $s($r['holdempcode']), $at($r['holddate']), 'Old ERP: held for the manufacturing process');
            $holds[$bom] = [$s($r['holdempcode']), $at($r['holddate'])];
        }
        foreach (array_chunk($events, 200) as $chunk) {
            DB::table('bom_events')->insert($chunk);
        }

        // Desktop BOMStatusautomation: 8 and 10 to 13 are Type A amendments, 9 and 14 to 17 Type B; 20 and 21 are on hold
        $updated = 0;
        foreach (CsvReader::rows("{$dir}/BOMMasterFlags.csv") as $r) {
            $bom = trim($r['bomnum']);
            if (! isset($boms[$bom])) {
                continue;
            }
            $automation = (int) $r['automation'];
            $type = match (true) {
                in_array($automation, [8, 10, 11, 12, 13], true) => 'A',
                in_array($automation, [9, 14, 15, 16, 17], true) => 'B',
                default => null,
            };
            $category = trim((string) $r['category']);
            $values = ['done_body' => (bool) (int) $r['rm'], 'done_trim' => (bool) (int) $r['tr'], 'done_actuator' => (bool) (int) $r['act'], 'done_accessories' => (bool) (int) $r['acc'],
                'remarks' => $s($r['remarks'], 500), 'amend_category' => in_array($category, ['', '0', '99'], true) ? null : $category];
            if ($type !== null) {
                $values['amend_type'] = $type;
            }
            if (in_array($automation, [20, 21], true) && isset($holds[$bom])) {
                $values += ['held_at' => $holds[$bom][1], 'held_by_code' => $holds[$bom][0]];
            }
            $updated += DB::table('bom_assemblies')->where('bom_no', $bom)->update($values);
        }
        $this->info(count($events)." history entries, {$updated} BOMs updated.");

        return self::SUCCESS;
    }
}
