<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $lastId = 0;

        while (true) {
            $rows = DB::table('top_up_card as cards')
                ->join('ledger_transactions as transactions', 'transactions.id', '=', 'cards.ledger_transaction_id')
                ->join('wallets', 'wallets.id', '=', 'transactions.wallet_id')
                ->whereNull('cards.recipient_user_id')
                ->where('cards.id', '>', $lastId)
                ->select(['cards.id', 'wallets.user_id'])
                ->orderBy('cards.id')
                ->limit(1000)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                DB::table('top_up_card')
                    ->where('id', $row->id)
                    ->update(['recipient_user_id' => $row->user_id]);
            }

            $lastId = (int) $rows->last()->id;
        }
    }

    public function down(): void {}
};
