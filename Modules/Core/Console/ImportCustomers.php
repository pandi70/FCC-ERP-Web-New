<?php

namespace Modules\Core\Console;

use App\Support\CsvReader;
use App\Support\NumberingService;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Customer;
use Modules\Core\Services\CustomerService;
use Throwable;

/**
 * Imports the legacy customer master (SVMASTER.dbo.customermaster) from a CSV
 * export with column names in the first row. Safe to run again: customers are
 * matched on their code and updated.
 */
class ImportCustomers extends Command
{
    protected $signature = 'fcc:import-customers {file : CSV or tab-separated export of customermaster, with header row}
                            {--dry-run : Check the file without saving anything}';

    protected $description = 'Import customers from the old SQL Server ERP (customermaster export)';

    /** legacy column (lower case) => new column */
    private const MAP = [
        'cuscompanyname' => 'company_name',
        'cusaddress1' => 'address1',
        'cusaddress2' => 'address2',
        'cuscity' => 'city',
        'cusstate' => 'state',
        'cuspincode' => 'pincode',
        'cuscountry' => 'country',
        'cusphone1' => 'phone1',
        'cusphone2' => 'phone2',
        'cusfax' => 'fax',
        'cusemail' => 'email',
        'cuswebsite' => 'website',
        'cuscategory' => 'category',
        'cuspan' => 'pan',
        'cusgst' => 'gst',
    ];

    private const MAX_LENGTH = [
        'company_name' => 200, 'address1' => 255, 'address2' => 255, 'city' => 80, 'state' => 80,
        'pincode' => 15, 'country' => 80, 'phone1' => 40, 'phone2' => 40, 'fax' => 40,
        'email' => 150, 'website' => 150, 'category' => 60, 'pan' => 10, 'gst' => 15,
    ];

    public function handle(NumberingService $numbers, CustomerService $customers): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $created = $updated = 0;
        $problems = [];

        DB::beginTransaction();

        try {
            // One summary entry in the activity log instead of one per customer.
            activity()->withoutLogging(function () use (&$created, &$updated, &$problems) {
                foreach (CsvReader::rows($this->argument('file')) as $line => $row) {
                    if (! array_key_exists('customercode', $row)) {
                        throw new \RuntimeException('The file has no "customercode" column. Export with column names in the first row.');
                    }

                    $code = $row['customercode'];
                    if ($code === null || ($row['cuscompanyname'] ?? null) === null) {
                        $problems[] = "Line {$line}: missing customer code or company name - skipped";

                        continue;
                    }

                    $data = [];
                    foreach (self::MAP as $legacy => $column) {
                        $value = $row[$legacy] ?? null;
                        if ($value !== null && mb_strlen($value) > self::MAX_LENGTH[$column]) {
                            $problems[] = "Line {$line} ({$code}): {$column} longer than ".self::MAX_LENGTH[$column].' characters - cut';
                            $value = mb_substr($value, 0, self::MAX_LENGTH[$column]);
                        }
                        $data[$column] = $value;
                    }
                    $data['pan'] = $data['pan'] !== null ? strtoupper($data['pan']) : null;
                    $data['gst'] = $data['gst'] !== null ? strtoupper($data['gst']) : null;

                    [$data['customer_since'], $data['legacy_date']] = $this->parseDate($row['cusdate'] ?? null);
                    if ($data['legacy_date'] !== null) {
                        $problems[] = "Line {$line} ({$code}): date \"{$data['legacy_date']}\" not recognised - kept as text";
                    }

                    $customer = Customer::query()->where('code', $code)->first() ?? new Customer;
                    $customer->exists ? $updated++ : $created++;
                    $customer->fill($data);
                    $customer->code = $code;
                    $customer->save();
                }
            });

            if (! $dryRun) {
                activity('import')->withProperties(['file' => basename($this->argument('file')), 'created' => $created, 'updated' => $updated])
                    ->log('Imported customers from old ERP');
            }

            // New customers created on the web continue after the highest imported code.
            $numbers->ensure(CustomerService::SEQUENCE, 0, $customers->highestNumericCode() + 1, CustomerService::CODE_PADDING);

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($problems as $problem) {
            $this->warn($problem);
        }
        $this->info(($dryRun ? '[Dry run - nothing saved] ' : '')."Created {$created}, updated {$updated}, warnings ".count($problems).'.');

        return self::SUCCESS;
    }

    /** @return array{0: ?string, 1: ?string} [Y-m-d date, original text if it could not be read] */
    private function parseDate(?string $value): array
    {
        if ($value === null) {
            return [null, null];
        }

        foreach (['Y-m-d H:i:s.v', 'Y-m-d H:i:s', 'Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd-M-Y', 'd M Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            // Round-trip check rejects overflowing values such as 31/02/2020.
            if ($date !== false && $date->format($format) === $value) {
                return [$date->format('Y-m-d'), null];
            }
        }

        return [null, mb_substr($value, 0, 30)];
    }
}
