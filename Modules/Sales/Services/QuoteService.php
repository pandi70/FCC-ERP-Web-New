<?php

namespace Modules\Sales\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Quote;
use Modules\Sales\Support\Money;

/**
 * Quote register (CR Rev 4.4, 2.2).
 * - Save as draft: stored without validation, no quote number yet.
 * - Save (confirm): validated by the screen, quote number Q+YY+5 digits given once.
 * - Revisions: each new revision row keeps a copy of the quote as it was before.
 */
class QuoteService
{
    public function __construct(private SalesNumbers $numbers) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array{payment_term_id: int, percent: string}>  $paymentTerms
     * @param  array<int, array{series_id: int, quantity: int}>  $series
     */
    public function save(?Quote $quote, array $data, array $paymentTerms, array $series, User $by, int $unit, bool $asDraft, ?string $revisionNote = null): Quote
    {
        return DB::transaction(function () use ($quote, $data, $paymentTerms, $series, $by, $unit, $asDraft, $revisionNote) {
            if ($quote === null) {
                $quote = new Quote;
                $quote->unit = $unit;
                $quote->created_by = $by->id;
            } elseif ($revisionNote !== null && trim($revisionNote) !== '' && $quote->exists) {
                $this->addRevision($quote, $revisionNote, $by);
            }

            $quote->fill($data);
            $quote->updated_by = $by->id;
            $quote->days_overdue = $quote->computeDaysOverdue();

            if (! $asDraft) {
                $quote->is_draft = false;
                $quote->quote_no ??= $this->numbers->quote();
            } elseif (! $quote->exists) {
                $quote->is_draft = true;
            }
            // A confirmed quote stays confirmed; saving it as draft again is not offered.
            $quote->save();

            $quote->paymentTerms()->delete();
            foreach ($paymentTerms as $row) {
                $quote->paymentTerms()->create(['payment_term_id' => $row['payment_term_id'], 'percent' => $row['percent']]);
            }
            $quote->seriesQuantities()->delete();
            foreach ($series as $row) {
                $quote->seriesQuantities()->create(['series_id' => $row['series_id'], 'quantity' => $row['quantity']]);
            }

            return $quote;
        });
    }

    /** Keep the current state as a revision row (QuoteRegisterRevision). */
    private function addRevision(Quote $quote, string $description, User $by): void
    {
        $stored = $quote->newQuery()->with('paymentTerms', 'seriesQuantities')->findOrFail($quote->id);
        $next = (int) $quote->revisions()->max('revision_no') + 1;

        $quote->revisions()->create([
            'revision_no' => $next,
            'revision_date' => now()->toDateString(),
            'description' => mb_substr(trim($description), 0, 255),
            'snapshot' => $stored->getAttributes() + [
                'payment_terms' => $stored->paymentTerms->map->only(['payment_term_id', 'percent'])->all(),
                'series' => $stored->seriesQuantities->map->only(['series_id', 'quantity'])->all(),
            ],
            'created_by' => $by->id,
        ]);
    }

    /** Sum of payment term percentages, e.g. "100.00". @param array<int, array{percent: string}> $paymentTerms */
    public static function paymentTermsTotal(array $paymentTerms): string
    {
        return Money::sum(array_map(fn ($r) => (string) ($r['percent'] ?? '0'), $paymentTerms));
    }
}
