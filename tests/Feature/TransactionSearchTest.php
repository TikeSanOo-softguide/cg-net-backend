<?php

namespace Tests\Feature;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Models\LedgerTransaction;
use App\Services\Transaction\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class TransactionSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_matches_the_reversed_transaction_number(): void
    {
        $original = LedgerTransaction::factory()->create([
            'transaction_no' => 'TXN-SEARCH-ORIGINAL',
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Failed,
        ]);
        $refund = LedgerTransaction::factory()->create([
            'wallet_id' => $original->wallet_id,
            'reversal_of' => $original->id,
            'type' => LedgerTransactionType::Refund,
            'status' => LedgerTransactionStatus::Completed,
        ]);

        $this->assertContains($refund->id, $this->searchResults('TXN-SEARCH-ORIGINAL'));
    }

    public function test_search_matches_the_related_transaction_number(): void
    {
        $original = LedgerTransaction::factory()->create([
            'transaction_no' => 'TXN-SEARCH-RELATED',
            'type' => LedgerTransactionType::Topup,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        $adjustment = LedgerTransaction::factory()->create([
            'wallet_id' => $original->wallet_id,
            'related_transaction_id' => $original->id,
            'type' => LedgerTransactionType::Adjustment,
            'status' => LedgerTransactionStatus::Completed,
        ]);

        $this->assertContains($adjustment->id, $this->searchResults('TXN-SEARCH-RELATED'));
    }

    /**
     * @return list<int>
     */
    private function searchResults(string $search): array
    {
        $request = Request::create('/billing/transactions?search=' . urlencode($search), 'GET');
        $transactions = app(TransactionService::class)->paginate(app(TransactionService::class)->filters($request));

        return $transactions->getCollection()->pluck('id')->all();
    }
}
