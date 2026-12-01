<?php

namespace Tests\Unit;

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

        $this->assertSame([
            ['column' => 'created_at', 'direction' => 'desc'],
            ['column' => 'id', 'direction' => 'desc'],
        ], $orders);
    }
}
