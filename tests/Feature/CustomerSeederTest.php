<?php

namespace Tests\Feature;

use App\Models\CustomerPackage;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\CustomerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_one_hundred_customers_without_related_records(): void
    {
        $seeder = app(CustomerSeeder::class);
        $seeder->run();

        $this->assertDatabaseCount('users', 100);
        $this->assertCount(100, $seeder->seededUserIds);
        $this->assertSame(
            100,
            User::query()->whereKey($seeder->seededUserIds)->count(),
        );
        $this->assertSame(100, User::query()->distinct()->count('name'));
        $this->assertDatabaseCount((new CustomerPackage)->getTable(), 0);
        $this->assertDatabaseCount((new Wallet)->getTable(), 0);
        $this->assertDatabaseCount((new LedgerTransaction)->getTable(), 0);
        $this->assertDatabaseCount('ledger_accounts', 0);
    }
}
