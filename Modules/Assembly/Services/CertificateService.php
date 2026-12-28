<?php

namespace Modules\Assembly\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valve test certificate (C# Production "Valve Test Certificate"): one per valve serial with a running card, numbered
 * VTC/<WO>/001 in the order they are made on the work order. Its test values are the running card's (entered there);
 * the certificate adds the additional inspection / testing checks and the print.
 */
class CertificateService
{
    public function __construct(private FloorService $floor) {}

    private function code(User $by): string
    {
        return $by->empcode ?: $by->username;
    }

    /** Valve serials of a work order that have a running card, with their certificate if any. */
    public function serials(int $unit, string $wo): Collection
    {
        return DB::table('asm_running_cards as c')->join('mrp_serials as s', 's.serial_no', '=', 'c.serial_no')
            ->leftJoin('asm_test_certificates as v', 'v.serial_no', '=', 'c.serial_no')
            ->where('c.unit', $unit)->where('c.wo_no', $wo)->orderBy('c.serial_no')
            ->get(['c.serial_no', 's.tag_no', 'c.card_no', 'c.valve_calibration_on', 'v.vtc_no', 'v.vtc_date']);
    }

    /** Recent certificates, for the list. */
    public function list(int $unit, string $term = ''): Collection
    {
        return DB::table('asm_test_certificates')->where('unit', $unit)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('wo_no', 'like', "%{$term}%")->orWhere('serial_no', 'like', "%{$term}%")->orWhere('vtc_no', 'like', "%{$term}%")))
            ->orderByDesc('id')->limit(100)->get();
    }

    public function create(int $unit, string $serial, User $by): object
    {
        $card = DB::table('asm_running_cards')->where('unit', $unit)->where('serial_no', $serial)->first();
        if ($card === null) {
            throw ValidationException::withMessages(['serial' => 'Invalid running card number: save the running card of this serial first.']);
        }
        if (DB::table('asm_test_certificates')->where('serial_no', $serial)->exists()) {
            throw ValidationException::withMessages(['serial' => 'Valve test certificate is already made for this serial number.']);
        }

        return DB::transaction(function () use ($unit, $card, $by) {
            $n = DB::table('asm_test_certificates')->where('wo_no', $card->wo_no)->lockForUpdate()->count();
            do {
                $no = sprintf('VTC/%s/%03d', $card->wo_no, ++$n);
            } while (DB::table('asm_test_certificates')->where('vtc_no', $no)->exists());
            $blank = array_map(fn () => ['ref_doc' => '', 'result' => ''], config('fcc_assembly.vtc_checks'));
            DB::table('asm_test_certificates')->insert(['unit' => $unit, 'vtc_no' => $no, 'vtc_date' => now()->toDateString(), 'wo_no' => $card->wo_no, 'serial_no' => $card->serial_no,
                'card_no' => $card->card_no, 'checks' => json_encode($blank), 'created_by_code' => $this->code($by), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('asm_test_certificates')->where('vtc_no', $no)->first();
        });
    }

    /** @return array<string, array{ref_doc: string, result: string}> */
    public function checks(?object $vtc): array
    {
        $saved = json_decode((string) ($vtc->checks ?? ''), true) ?: [];

        return array_map(fn ($k) => ['ref_doc' => (string) ($saved[$k]['ref_doc'] ?? ''), 'result' => (string) ($saved[$k]['result'] ?? '')],
            array_combine(array_keys(config('fcc_assembly.vtc_checks')), array_keys(config('fcc_assembly.vtc_checks'))));
    }

    /** @param array<string, mixed> $checks */
    public function saveChecks(int $unit, string $serial, array $checks, User $by): void
    {
        $vtc = DB::table('asm_test_certificates')->where('unit', $unit)->where('serial_no', $serial)->first();
        if ($vtc === null) {
            throw ValidationException::withMessages(['serial' => 'Make the valve test certificate first.']);
        }
        $clean = [];
        foreach (array_keys(config('fcc_assembly.vtc_checks')) as $k) {
            $clean[$k] = ['ref_doc' => mb_substr(trim((string) ($checks[$k]['ref_doc'] ?? '')), 0, 100), 'result' => mb_substr(trim((string) ($checks[$k]['result'] ?? '')), 0, 100)];
        }
        DB::table('asm_test_certificates')->where('id', $vtc->id)->update(['checks' => json_encode($clean), 'updated_by_code' => $this->code($by), 'updated_at' => now()]);
    }

    /**
     * Everything the running card and certificate prints show.
     *
     * @return array<string, mixed>
     */
    public function printData(int $unit, string $serial): array
    {
        $card = DB::table('asm_running_cards')->where('unit', $unit)->where('serial_no', $serial)->first();
        abort_if($card === null, 404);
        $wo = DB::table('work_orders as w')->leftJoin('customers as c', 'c.id', '=', 'w.customer_id')->where('w.wo_no', $card->wo_no)
            ->first(['w.wo_no', 'w.wo_date', 'w.customer_po_no', 'w.customer_po_date', 'c.company_name']);
        $vtc = DB::table('asm_test_certificates')->where('serial_no', $serial)->first();
        $names = DB::table('users')->whereNotNull('empcode')->pluck('name', 'empcode');

        return [
            'card' => $card, 'wo' => $wo, 'vtc' => $vtc, 'checks' => $this->checks($vtc), 'data' => $this->floor->cardData($card),
            'tag' => DB::table('mrp_serials')->where('serial_no', $serial)->value('tag_no'), 'valve' => $this->floor->valveDetails($serial),
            'tabs' => config('fcc_assembly_card'), 'checkNames' => config('fcc_assembly.vtc_checks'), 'names' => $names, 'company' => config('fcc.company'),
        ];
    }
}
