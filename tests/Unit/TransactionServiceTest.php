<?php

namespace Tests\Unit;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Models\LedgerTransaction;
use App\Services\Transaction\TransactionService;
use Illuminate\Http\Request;
use Tests\TestCase;

class TransactionServiceTest extends TestCase
{
    public function test_unfiltered_transaction_page_has_no_default_date_range(): void
    {
        $filters = app(TransactionService::class)->filters(Request::create('/billing/transactions', 'GET'));

        $this->assertSame('', $filters['from']);
        $this->assertSame('', $filters['to']);
    }

    public function test_transaction_deep_links_do_not_get_a_default_date_range(): void
    {
        $request = Request::create('/billing/transactions?search=FTTH-1&open_transaction=FTTH-1', 'GET');
        $filters = app(TransactionService::class)->filters($request);

        $this->assertSame('', $filters['from']);
        $this->assertSame('', $filters['to']);
    }

    public function test_explicitly_empty_dates_remain_unbounded(): void
    {
        $request = Request::create('/billing/transactions?from=&to=', 'GET');
        $filters = app(TransactionService::class)->filters($request);

        $this->assertSame('', $filters['from']);
        $this->assertSame('', $filters['to']);
    }

    public function test_transactions_are_ordered_by_created_at_then_id_descending(): void
    {
        $filters = app(TransactionService::class)->filters(Request::create('/billing/transactions', 'GET'));
        $orders = app(TransactionService::class)->query($filters)->getQuery()->orders;

        $this->assertSame(
            [['column' => 'created_at', 'direction' => 'desc'], ['column' => 'id', 'direction' => 'desc']],
            $orders,
        );
    }

    public function test_refund_payload_has_no_resolution_details_when_none_are_stored(): void
    {
        $refund = new LedgerTransaction([
            'type' => LedgerTransactionType::Refund,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        $refund->setRelation('entries', collect());
        $refund->setRelation('wallet', null);
        $refund->setRelation('billPayment', null);
        $refund->setRelation('packageOrder', null);
        $refund->setRelation('reversalOf', null);
        $refund->setRelation('relatedTransaction', null);
        $refund->setRelation('topUpCard', null);

        $payload = app(TransactionService::class)->payload($refund);

        $this->assertNull($payload['note']);
        $this->assertNull($payload['resolved_by']);
        $this->assertNull($payload['resolved_at']);
    }

    public function test_refund_payload_includes_the_original_transaction_note(): void
    {
        $refund = new LedgerTransaction([
            'type' => LedgerTransactionType::Refund,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        $refund->setRelation('entries', collect());
        $refund->setRelation('wallet', null);
        $refund->setRelation('billPayment', null);
        $refund->setRelation('packageOrder', null);
        $refund->setRelation('reversalOf', new LedgerTransaction(['note' => 'Manual refund reason']));
        $refund->setRelation('relatedTransaction', null);
        $refund->setRelation('topUpCard', null);

        $payload = app(TransactionService::class)->payload($refund);

        $this->assertSame('Manual refund reason', $payload['reversal_of_note']);
    }
}
