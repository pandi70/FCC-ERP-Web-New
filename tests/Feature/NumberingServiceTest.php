<?php

namespace Tests\Feature;

use App\Support\NumberingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class NumberingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_are_sequential_padded_and_prefixed(): void
    {
        $numbers = app(NumberingService::class);
        $numbers->ensure('po', 1, 1, 5, 'PO/');

        $this->assertSame('PO/00001', $numbers->next('po', 1));
        $this->assertSame('PO/00002', $numbers->next('po', 1));
    }

    public function test_each_unit_has_its_own_counter(): void
    {
        $numbers = app(NumberingService::class);
        $numbers->ensure('dc', 1, 10);
        $numbers->ensure('dc', 2, 500);

        $this->assertSame('10', $numbers->next('dc', 1));
        $this->assertSame('500', $numbers->next('dc', 2));
    }

    public function test_ensure_only_moves_the_counter_forward(): void
    {
        $numbers = app(NumberingService::class);
        $numbers->ensure('wo', 0, 100);
        $numbers->ensure('wo', 0, 50);

        $this->assertSame('100', $numbers->next('wo'));
    }

    public function test_missing_sequence_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);

        app(NumberingService::class)->next('not-set-up');
    }
}
