<?php

namespace Modules\Assembly\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Assembly\Services\FloorService;

/**
 * Imports the old desktop running cards (ARC_* tables) from CSV exports in {folder} (scripts/export-old-running-cards.ps1 writes them).
 * Every tab of config running_card.php is filled from its old table; the card keeps its old number and date.
 * Safe to run again: cards are matched on the card number. A serial that already has a card made in the web ERP is left alone,
 * and a card whose serial is not in MRP is skipped. Sign-off employee codes are copied as they are.
 */
class ImportOldRunningCards extends Command
{
    protected $signature = 'assembly:import-old {folder} {--unit=1}';

    protected $description = 'Import the old assembly running cards (ARC tables) from the old ERP';

    public function handle(FloorService $floor): int
    {
        $dir = rtrim((string) $this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        if (! is_file("{$dir}/ARC_AssemblyRunningCardMaster.csv")) {
            $this->error("ARC_AssemblyRunningCardMaster.csv not found in {$dir}.");

            return self::FAILURE;
        }
        $t = fn ($v) => trim((string) $v);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || strtoupper($v) === 'NULL' || str_contains($v, '1900') ? '' : Carbon::parse($v)->toDateString();
        $dt = fn ($v) => ($v = trim((string) $v)) === '' || strtoupper($v) === 'NULL' || str_contains($v, '1900') ? '' : Carbon::parse($v)->format('d-m-Y H:i');
        $by = fn ($v) => in_array($v = trim((string) $v), ['', '0'], true) ? '' : $v;
        $key = function (string $file) use ($dir) {
            $o = [];
            if (is_file("{$dir}/{$file}.csv")) {
                foreach (CsvReader::rows("{$dir}/{$file}.csv") as $r) {
                    if (trim((string) ($r['assemblyrunningcardno'] ?? '')) !== '') {
                        $o[trim(($r['assemblyrunningcardno'] ?? ''))][] = $r;
                    }
                }
            } else {
                $this->warn("{$file}.csv not found: that tab stays empty.");
            }

            return $o;
        };
        $mat = $key('ARC_MaterialTraceabilityDetails');
        $add = $key('ARC_MaterialTraceabilityAdditional');
        $fat = $key('ARC_FactoryAcceptanceTests');
        $pos = $key('ARC_PositionCalibration');
        $fun = $key('ARC_FunctionalTests');
        $vp = $key('ARC_PaintCertification');
        $ap = $key('ARC_ACTPaintCertification');
        $vw = $key('ARC_WeatherCondition');
        $aw = $key('ARC_ATCWeatherCondition');
        $vc = $key('ARC_PaintingCoatingReport');
        $ac = $key('ARC_ACTPaintingCoatingReport');
        $n = 0;
        $skip = [];
        $web = [];

        foreach (CsvReader::rows("$dir/ARC_AssemblyRunningCardMaster.csv") as $m) {
            $no = $t(($m['assemblyrunningcardno'] ?? ''));
            $serial = $t(($m['serialno'] ?? ''));
            $wo = DB::table('mrp_serials')->where('unit', $unit)->where('serial_no', $serial)->value('wo_no');
            if ($no === '' || $wo === null) {
                $skip[] = $serial !== '' ? $serial : '(blank)';

                continue;
            }
            $mine = DB::table('asm_running_cards')->where('serial_no', $serial)->first(['card_no']);
            if ($mine !== null && $mine->card_no !== $no) {
                $web[] = $serial; // a card made in the web ERP is kept

                continue;
            }
            $x = $floor->cardData(null);
            $x['valve']['f'] = ['act_serial' => $t(($m['actserialno'] ?? '')), 'positioner_serial' => $t(($m['positionerserialno'] ?? ''))];
            if ($r = (isset($mat[$no]) ? end($mat[$no]) : null)) {
                $x['material']['f']['valve_type'] = in_array($t(($r['convaltype'] ?? '')), ['G', 'B'], true) ? $t(($r['convaltype'] ?? '')) : '';
                foreach (['body' => 'Body', 'bonnet' => 'BonnetDisc', 'plug' => 'PlugShaft', 'seat' => 'SeatShaft', 'cage' => 'CageClamp', 'studs' => 'Studs', 'nuts' => 'Nuts'] as $row => $p) {
                    $p = strtolower($p);
                    $x['material']['g']['parts'][$row] = ['part' => $t(($r["{$p}partnumber"] ?? '')), 'mat' => '', 'heat' => $t(($r["{$p}heatno"] ?? '')), 'unique' => $t(($r["{$p}fccuniqueno"] ?? '')), 'ndt' => $t(($r["{$p}ndtno"] ?? ''))];
                }
                $x['material']['g']['parts']['row8'] = ['part' => $t(($r['partnumber8'] ?? '')), 'mat' => '', 'heat' => $t(($r['heatno8'] ?? '')), 'unique' => $t(($r['fccuniqueno8'] ?? '')), 'ndt' => $t(($r['ndtno8'] ?? ''))];
            }
            foreach ($add[$no] ?? [] as $r) {
                $x['material']['x'][] = ['component' => $t(($r['component'] ?? '')), 'part' => $t(($r['partnumber'] ?? '')), 'mat' => $t(($r['matcode'] ?? '')), 'heat' => $t(($r['heatno'] ?? '')), 'unique' => $t(($r['fccuniqueno'] ?? '')), 'ndt' => $t(($r['ndtno'] ?? ''))];
            }
            if ($r = (isset($fat[$no]) ? end($fat[$no]) : null)) {
                foreach (['shell' => ['shelltest', 'shelltestresult'], 'seat' => ['seatleak', 'seatleakresult'], 'gasket' => ['gasketleak', 'gasketleakresult'], 'packing' => ['packingleak', 'packingtestresult'], 'actuator' => ['actuatorleak', 'actuatorleaktestresult']] as $row => [$p, $res]) {
                    $x['fat']['g']['tests'][$row] = ['medium' => $t($r["{$p}testmedium"] ?? $r["{$p}medium"] ?? ''), 'pressure' => $t($r["{$p}testpressure"] ?? ''), 'instrument' => $t($r["{$p}instrument"] ?? ''),
                        'duration' => $t($r["{$p}duration"] ?? ''), 'limit' => $t($r["{$p}allowablelimit"] ?? ''), 'result' => $t($r[$res] ?? ''), 'remarks' => $t($r["{$p}remarks"] ?? '')];
                }
            }
            if ($r = (isset($pos[$no]) ? end($pos[$no]) : null)) {
                $x['position']['f'] = ['air_fail' => $t(($r['airfail'] ?? '')), 'signal_fail' => $t(($r['signalfail'] ?? '')), 'power_fail' => $t(($r['powerfail'] ?? ''))];
                foreach (['0', '25', '50', '75', '100'] as $i) {
                    $x['position']['g']['calibration'][$i] = ['pos_open' => $t(($r["positionercalibrationopening$i"] ?? '')), 'pos_close' => $t(($r["positionercalibrationclosing$i"] ?? '')), 'db_open' => $t(($r["deadbandopening$i"] ?? '')), 'db_close' => $t(($r["deadbandclosing$i"] ?? '')),
                        'linearity' => $t(($r["linearity$i"] ?? '')), 'hysteresis' => $t(($r["hysteresis$i"] ?? '')), 'pt_open' => $t(($r["positionertransmitteropening$i"] ?? '')), 'pt_close' => $t(($r["positionertransmitterclose$i"] ?? ''))];
                }
            }
            $cal = ['', ''];
            if ($r = (isset($fun[$no]) ? end($fun[$no]) : null)) {
                $x['functional']['f'] = ['actuator_remarks' => $t(($r['actuatorfunctionremarks'] ?? '')), 'pt_remarks' => $t(($r['ptfunctionremarks'] ?? '')), 'solenoid_remarks' => $t(($r['solenoidfunctionremarks'] ?? '')), 'limit_switch_remarks' => $t(($r['limitswitchfunctionremarks'] ?? '')),
                    'sub_assembly_weight' => $t(($r['subassemblyweight'] ?? '')), 'valve_weight' => $t(($r['valveweight'] ?? '')), 'stroke_length' => $t(($r['actualstrokelength'] ?? '')), 'observation' => $t($r['observation'] ?? ''),
                    'calibrated_by' => $by($r['calibratedby'] ?? ''), 'remarks' => $t(($r['remarks'] ?? '') ?: ($r['functionaltestremarks'] ?? ''))];
                foreach (['open' => 'open', 'close' => 'close', 'cycle' => 'cycle'] as $row => $p) {
                    $x['functional']['g']['stroke'][$row] = ['req' => $t(($r["{$p}req"] ?? '')), 'actual' => $t(($r["{$p}actual"] ?? '')), 'result' => $t(($r["{$p}testresults"] ?? ''))];
                }
                foreach (['kit_released' => ['kitreleasedby', 'kitreleaseddate'], 'valve_assembled' => ['valveassmbledby', 'valveassmbleddate'], 'act_assembled' => ['actassembledby', 'actassembleddate'],
                    'accessories' => ['accessoriesfitter', 'accessoriesfittingdate'], 'painted' => ['paintedby', 'painteddate'], 'valve_calibration' => ['valvecalibrationby', 'valvecalibrationdate']] as $k => [$b, $o]) {
                    $x['functional']['s'][$k] = ['by' => $by(($r[$b] ?? '')), 'on' => $by(($r[$b] ?? '')) === '' ? '' : $d(($r[$o] ?? ''))];
                }
                foreach (['shell_test' => ['shelltestby', 'shelltestdate'], 'seat_test' => ['seatleaktestby', 'seatleaktestdate'], 'gasket_test' => ['gasketleaktestby', 'gasketleaktestdate'],
                    'packing_test' => ['packingleaktestby', 'packingleaktestdate'], 'actuator_test' => ['actuatorleaktestby', 'actuatorleaktestdate']] as $k => [$b, $o]) {
                    $x['fat']['s'][$k] = ['by' => $by($r[$b] ?? ''), 'on' => $by($r[$b] ?? '') === '' ? '' : $d($r[$o] ?? '')];
                }
                $cal = [$x['functional']['s']['valve_calibration']['by'], $x['functional']['s']['valve_calibration']['on']];
            }
            foreach (['valve_paint' => [$vp, $vw, $vc], 'act_paint' => [$ap, $aw, $ac]] as $tab => [$cert, $wx, $coat]) {
                if ($r = (isset($cert[$no]) ? end($cert[$no]) : null)) {
                    $x[$tab]['f'] = ['surface_standard' => $t(($r['surfacestandard'] ?? '')), 'salt_contamination' => $t(($r['saltcontamination'] ?? '')), 'surface_preparation' => $t(($r['surfacepreparation'] ?? '')), 'dust_level' => $t(($r['dustlevel'] ?? '')),
                        'blasting_abrasive' => $t(($r['blastingabrasive'] ?? '')), 'rub_test' => $t(($r['rubtest'] ?? '')), 'abrasive_contamination' => $t(($r['abrasivecontamination'] ?? '')), 'surface_profile_height' => $t(($r['surfaceprofileheight'] ?? ''))];
                }
                if ($r = (isset($wx[$no]) ? end($wx[$no]) : null)) {
                    foreach (['blasting' => ['blasting', 'blastingrh', 'blastingdatetime'], 'primer' => ['primer', 'primerrh', 'primerdatetime'], 'top' => ['topcoat', 'topcoatdewrh', 'topcoatdewdatetime'], 'final' => ['finalcoat', 'finalcoatrh', 'finalcoatdatetime']] as $row => [$p, $rh, $at]) {
                        $x[$tab]['g']['weather'][$row] = ['ambient' => $t(($r["{$p}ambienttemp"] ?? '')), 'surface' => $t(($r["{$p}surfacetemp"] ?? '')), 'dew' => $t(($r["{$p}dewpoint"] ?? '')), 'rh' => $t(($r[$rh] ?? '')), 'at' => $dt(($r[$at] ?? ''))];
                    }
                }
                if ($r = (isset($coat[$no]) ? end($coat[$no]) : null)) {
                    foreach (['primer' => ['primer', 'primer', 'primebatchno', 'primerexpirydate', 'primerexpirydate2', 'primercoat'], 'top' => ['topcoat', 'top', 'topcoatbatchno', 'topexpirydate', 'topexpirydate2', 'topcoat'],
                        'final' => ['finalcoat', 'final', 'finalcoatbatchno', 'finalexpirydate', 'finalexpirydate2', 'finalcoat']] as $row => [$p, $e, $batch, $ex, $ex2, $c]) {
                        $x[$tab]['g']['coating'][$row] = ['make' => $t($r["{$p}paintmake"] ?? ''), 'generic' => $t($r["{$p}generictype"] ?? ''), 'product' => $t($r["{$p}product"] ?? ''), 'batch' => $t($r[$batch] ?? ''),
                            'expiry' => $d($r[$ex] ?? ''), 'expiry2' => $d($r[$ex2] ?? ''), 'coats' => $t($r["{$c}noofcoats"] ?? ''), 'curing' => $t($r["{$c}curingperiod"] ?? ''), 'req_dft' => $t($r["{$c}requireddft"] ?? ''),
                            'act_dft' => $t($r["{$c}actualdft"] ?? ''), 'colour' => $t($r["{$c}colourcode"] ?? '')];
                    }
                    foreach (['performed' => ['performedby', 'performeddate'], 'inspected' => ['inspectedby', 'inspecteddate'], 'reviewed' => ['revverby', 'revverdate']] as $k => [$b, $o]) {
                        $x[$tab]['s'][$k] = ['by' => $by($r[$b] ?? ''), 'on' => $by($r[$b] ?? '') === '' ? '' : $d($r[$o] ?? '')];
                    }
                }
            }
            DB::table('asm_running_cards')->updateOrInsert(['card_no' => $no], ['unit' => $unit, 'card_date' => $d(($m['assemblyrunningcarddate'] ?? '')) ?: now()->toDateString(), 'wo_no' => $wo, 'serial_no' => $serial, 'data' => json_encode($x),
                'valve_calibration_by' => $cal[0] ?: null, 'valve_calibration_on' => $cal[1] ?: null, 'created_by_code' => $by(($m['createdby'] ?? '')) ?: null, 'updated_by_code' => $by(($m['modifyby'] ?? '')) ?: null, 'created_at' => now(), 'updated_at' => now()]);
            $n++;
        }
        $this->info("Running cards: {$n}");
        if ($web !== []) {
            $this->warn('Kept the web ERP card of '.count($web).' serial(s): '.implode(', ', $web));
        }
        if ($skip !== []) {
            $this->warn('Skipped '.count($skip).' card(s), serial not in MRP: '.implode(', ', $skip));
        }

        return self::SUCCESS;
    }
}
