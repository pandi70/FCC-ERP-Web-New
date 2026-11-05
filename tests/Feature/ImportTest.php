<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Customer;
use Modules\Core\Models\LookupValue;
use Modules\Core\Services\CustomerService;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fcc').'.csv';
        file_put_contents($path, $content);

        return $path;
    }

    public function test_customers_import_maps_legacy_columns_and_is_repeatable(): void
    {
        $file = $this->csv(
            "\xEF\xBB\xBFCustomercode\tcuscompanyname\tcusCity\tcusgst\tcusDate\tcusTIN\n".
            "0012\tAlpha Refineries\tChennai\t33abcde1234f1z5\t15/03/2019\tOLD-TIN\n".
            "0040\tBeta Chemicals\tMumbai\tNULL\tsometime 2018\t\n"
        );

        $this->artisan('fcc:import-customers', ['file' => $file])
            ->expectsOutputToContain('Created 2, updated 0')
            ->assertSuccessful();

        $alpha = Customer::where('code', '0012')->firstOrFail();
        $this->assertSame('Alpha Refineries', $alpha->company_name);
        $this->assertSame('33ABCDE1234F1Z5', $alpha->gst);
        $this->assertSame('2019-03-15', $alpha->customer_since->toDateString());

        $beta = Customer::where('code', '0040')->firstOrFail();
        $this->assertNull($beta->gst);
        $this->assertNull($beta->customer_since);
        $this->assertSame('sometime 2018', $beta->legacy_date);

        // Running again updates instead of duplicating.
        $this->artisan('fcc:import-customers', ['file' => $file])->expectsOutputToContain('Created 0, updated 2');
        $this->assertSame(2, Customer::count());

        // The next code created on the web follows the highest imported code.
        $this->assertSame('0041', app(CustomerService::class)->nextCode());
    }

    public function test_sqlcmd_dash_line_under_header_is_ignored(): void
    {
        $file = $this->csv("customercode,cuscompanyname\n------------,--------------\n0001,Alpha\n");

        $this->artisan('fcc:import-customers', ['file' => $file])->expectsOutputToContain('Created 1,')->assertSuccessful();

        $this->assertSame(['0001'], Customer::pluck('code')->all());
    }

    public function test_customers_dry_run_saves_nothing(): void
    {
        $file = $this->csv("customercode,cuscompanyname\n0001,Alpha\n");

        $this->artisan('fcc:import-customers', ['file' => $file, '--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Customer::count());
    }

    public function test_customers_file_without_code_column_fails(): void
    {
        $file = $this->csv("name,city\nAlpha,Chennai\n");

        $this->artisan('fcc:import-customers', ['file' => $file])->assertFailed();
    }

    public function test_lookup_import_keeps_legacy_ids_and_extra_fields(): void
    {
        $file = $this->csv("Sno,CurrencyType,Code,sales\n1,Indian Rupee,INR,1\n2,US Dollar,USD,84.25\nX,Bad,BAD,0\n");

        $this->artisan('fcc:import-lookup', [
            'list' => 'currency', 'file' => $file, '--id' => 'Sno', '--name' => 'CurrencyType',
            '--meta' => ['code:Code', 'sales_rate:sales'],
        ])->expectsOutputToContain('2 values imported')->assertSuccessful();

        $usd = LookupValue::where('list', 'currency')->where('legacy_id', 2)->firstOrFail();
        $this->assertSame('US Dollar', $usd->name);
        $this->assertSame(['code' => 'USD', 'sales_rate' => '84.25'], $usd->meta);
    }

    public function test_lookup_import_rejects_unknown_list(): void
    {
        $file = $this->csv("Sno,Name\n1,A\n");

        $this->artisan('fcc:import-lookup', ['list' => 'nope', 'file' => $file, '--id' => 'Sno', '--name' => 'Name'])
            ->assertFailed();
    }
}
