<?php

namespace Tests\Feature;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\BatchStatus;
use App\Enums\TopUpCardStatus;
use App\Jobs\ExportTopUpCardHistoryJob;
use App\Jobs\ImportGeneratedTopUpCardsJob;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\Office;
use App\Models\TopUpCard;
use App\Models\User;
use App\Support\AppPermissions;
use App\Support\CsvImportException;
use App\Support\TopUpCardHistoryQuery;
use App\Support\TopUpCardPin;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TopUpCardManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RolePermissionSeeder::sync();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_guests_cannot_view_top_up_cards(): void
    {
        $this->get('/top-up-cards/card-import')->assertRedirect('/login');
    }

    public function test_admins_without_permission_are_forbidden(): void
    {
        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')->get('/top-up-cards/card-import')->assertForbidden();
    }

    public function test_admins_can_import_csv_with_a_single_data_row(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $office = $this->makeOffice('Office 31', 'Main Street', '31');
        $serialNo = '2609111128316006';

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent(
                    'cards.csv',
                    "serial_no,pin,amount,generate_date\n{$serialNo},1234567890123456,1000,2026-11-03\n",
                ),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('success')
            ->assertRedirect('/top-up-cards/card-import');

        Queue::assertPushed(ImportGeneratedTopUpCardsJob::class, 1);
        Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job']->handle();

        $card = TopUpCard::query()->where('serial_no', $serialNo)->firstOrFail();
        $this->assertSame(TopUpCardStatus::Pending, $card->status);
        $this->assertSame('1234567890123456', Crypt::decryptString($card->pin_encrypted));
        $this->assertNull($card->activated_at);
        $this->assertNull($card->expires_at);
        $this->assertSame($office->id, $card->office_id);
        $this->assertDatabaseHas('batches', [
            'id' => $card->batch_id,
            'quantity' => 1,
            'total_value' => 1000,
            'status' => 'pending',
            'expires_at' => null,
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-import')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->where('batchPage.data.0.id', $card->batch_id)
                    ->where('batchPage.data.0.batch_no', $card->batch->batch_no),
            );
    }

    public function test_batch_import_page_can_show_cards_from_one_batch_without_leaking_pins_to_staff(): void
    {
        $batch = Batch::factory()->create();
        $cards = TopUpCard::factory()
            ->count(2)
            ->create(['batch_id' => $batch->id]);
        $firstCard = $cards->firstOrFail();
        $superAdmin = Admin::factory()->create();
        $superAdmin->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($superAdmin, 'web')
            ->get('/top-up-cards/card-import?cards=all&batch='.$batch->id.'&return_batch=all')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->where('selectedBatch.batch_no', $batch->batch_no)
                    ->where('canViewPins', true)
                    ->where('cardPage.per_page', 15)
                    ->where('cardPage.total', 2)
                    ->where('cardPage.data.0.serial_no', $firstCard->serial_no)
                    ->where('cardPage.data.0.pin', Crypt::decryptString($firstCard->pin_encrypted)),
            );

        $staffOfficer = Admin::factory()->create();
        $staffOfficer->assignRole(AppPermissions::StaffOfficer);

        $this->actingAs($staffOfficer, 'web')
            ->get('/top-up-cards/card-import?cards=all&batch='.$batch->id.'&return_batch=all')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->where('canViewPins', false)
                    ->where('cardPage.data.0.pin', null),
            );
    }

    public function test_batch_card_filters_apply_only_within_the_selected_batch(): void
    {
        $batch = Batch::factory()->create();
        $otherBatch = Batch::factory()->create();
        $card = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'serial_no' => 'FILTER-2601',
            'status' => TopUpCardStatus::Active,
            'amount' => 50,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'serial_no' => 'FILTER-2602',
            'status' => TopUpCardStatus::Pending,
            'amount' => 50,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $otherBatch->id,
            'serial_no' => 'FILTER-2601-OTHER',
            'status' => TopUpCardStatus::Active,
            'amount' => 50,
        ]);
        $admin = Admin::factory()->create();
        $admin->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($admin, 'web')
            ->get(
                '/top-up-cards/card-import?cards=all&batch='.
                    $batch->id.
                    '&search=FILTER-2601&status=active&amount=50',
            )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->where('cardFilters.batch', (string) $batch->id)
                    ->where('cardFilters.search', 'FILTER-2601')
                    ->where('cardFilters.status', 'active')
                    ->where('cardPage.total', 1)
                    ->where('cardPage.data.0.id', $card->id)
                    ->where('cardStats.total_cards', 1)
                    ->where('cardStats.active_cards', 1)
                    ->where('cardStats.pending_cards', 0),
            );
    }

    public function test_batch_card_details_treat_overdue_active_cards_as_expired_before_scheduled_update(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $batch = Batch::factory()->create();
        $overdue = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-16',
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-17',
        ]);
        $admin = Admin::factory()->create();
        $admin->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($admin, 'web')
            ->get("/top-up-cards/card-import?cards=all&batch={$batch->id}&status=expired")
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->has('cardPage.data', 1)
                    ->where('cardPage.data.0.id', $overdue->id)
                    ->where('cardPage.data.0.status', TopUpCardStatus::Expired->value)
                    ->where('cardStats.expired_cards', 1)
                    ->where('cardStats.expired_value', 100),
            );
    }

    public function test_pending_import_batch_can_be_activated_with_two_year_validity(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $this->travelTo(now()->setDate(2026, 11, 10)->startOfDay());
        $batch = Batch::factory()->create([
            'status' => 'pending',
            'expires_at' => null,
        ]);
        $cards = TopUpCard::factory()
            ->count(2)
            ->create([
                'batch_id' => $batch->id,
                'status' => TopUpCardStatus::Pending,
                'activated_at' => null,
                'expires_at' => null,
            ]);

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/activate')
            ->assertRedirect();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::TopUpCardBatchImport->value,
            'description' => 'top_up_cards_batch_activated',
            'event' => 'status_changed',
            'subject_id' => $batch->id,
            'causer_id' => $actor->id,
        ]);

        $this->assertDatabaseHas('batches', [
            'id' => $batch->id,
            'status' => 'active',
            'expires_at' => '2028-11-10 00:00:00',
        ]);

        foreach ($cards as $card) {
            $this->assertDatabaseHas('top_up_card', [
                'id' => $card->id,
                'status' => 'active',
                'activated_at' => '2026-11-10',
                'expires_at' => '2028-11-10',
            ]);
        }

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/activate')
            ->assertRedirect();
    }

    public function test_blocked_batches_cannot_be_activated(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create(['status' => 'blocked']);

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/activate')
            ->assertStatus(409);
    }

    public function test_admins_can_import_csv_cards_while_preserving_generation_flow(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $office31 = $this->makeOffice('Office 31', 'Main Street', '31');
        $office11 = $this->makeOffice('Office 11', 'Second Street', '11');

        $csv = implode("\n", [
            'serial_no , pin , amount, generate_date',
            '2609111128316006,1234567890123456,1000,2026-11-03',
            '2609110128112982,2234567890123456,2500,2026-11-04',
        ]);

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/top-up-cards/card-import');

        Queue::assertPushed(ImportGeneratedTopUpCardsJob::class, 1);
        Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job']->handle();

        $batchId = TopUpCard::query()->where('serial_no', '2609111128316006')->value('batch_id');
        $this->assertNotNull($batchId);

        $this->assertDatabaseHas('top_up_card', [
            'serial_no' => '2609111128316006',
            'amount' => 1000,
            'status' => TopUpCardStatus::Pending,
            'redeemed_at' => null,
            'redeemed_by' => null,
            'office_id' => $office31->id,
            'batch_id' => $batchId,
            'ledger_transaction_id' => null,
        ]);

        $this->assertDatabaseHas('top_up_card', [
            'serial_no' => '2609110128112982',
            'amount' => 2500,
            'status' => TopUpCardStatus::Pending,
            'redeemed_at' => null,
            'redeemed_by' => null,
            'office_id' => $office11->id,
            'batch_id' => $batchId,
            'ledger_transaction_id' => null,
        ]);

        $this->assertDatabaseHas('batches', [
            'id' => $batchId,
            'quantity' => 2,
            'total_value' => 3500,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::TopUpCardBatchImport->value,
            'description' => 'top_up_cards_batch_import_succeeded',
            'event' => 'succeeded',
            'subject_id' => $batchId,
            'causer_id' => $actor->id,
        ]);

        $batchMetadata = Batch::query()->findOrFail($batchId)->metadata;
        $this->assertSame(2, $batchMetadata['total_cards']);
        $this->assertSame('3500', $batchMetadata['total_value']);
        $this->assertSame(
            [
                ['office_cd' => '31', 'PointValue' => 1000, 'quantity' => 1],
                ['office_cd' => '11', 'PointValue' => 2500, 'quantity' => 1],
            ],
            $batchMetadata['items'],
        );
        $this->assertArrayNotHasKey('source', $batchMetadata);
        $this->assertArrayNotHasKey('generation_token', $batchMetadata);
        $this->assertArrayNotHasKey('amounts', $batchMetadata);
    }

    public function test_csv_import_reports_duplicate_pin_and_does_not_create_a_batch(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $this->makeOffice('Office 31', 'Main Street', '31');
        $duplicatePin = '1234567890123456';
        TopUpCard::factory()->create(['pin' => TopUpCardPin::hash($duplicatePin)]);
        $initialBatchCount = Batch::query()->count();
        $csv = "serial_no,pin,amount,generate_date\n2609111128316007,{$duplicatePin},1000,2026-11-03\n";

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertRedirect('/top-up-cards/card-import');

        $job = Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job'];

        try {
            $job->handle();
            $this->fail('An import must reject a PIN that already exists.');
        } catch (CsvImportException $exception) {
            $this->assertSame('csv.import_errors.duplicate_pin', $exception->translationKey);
            $this->assertSame(['line' => 2], $exception->replace);
            $job->failed($exception);
        }

        $this->assertSame($initialBatchCount, Batch::query()->count());
        $this->assertSame(
            'csv.import_errors.duplicate_pin',
            Cache::get('top_up_card_generation:'.$job->token)['message'],
        );
        $this->assertSame(['line' => 2], Cache::get('top_up_card_generation:'.$job->token)['message_replace']);
    }

    public function test_csv_import_rejects_blank_values_in_any_column_before_creating_a_batch(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $csv = "serial_no,pin,amount,generate_date\nTOPUP-BLANK-COLUMN-0001,1234567890123456,1000,\n";

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertRedirect('/top-up-cards/card-import');

        $job = Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job'];

        try {
            $job->handle();
            $this->fail('An import must reject rows with blank values in any column.');
        } catch (CsvImportException $exception) {
            $this->assertSame('csv.import_errors.invalid_row', $exception->translationKey);
            $this->assertSame(['line' => 2], $exception->replace);
            $job->failed($exception);
        }

        $this->assertSame(0, Batch::query()->count());
    }

    public function test_csv_import_validates_all_rows_before_checking_database_duplicates(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $this->makeOffice('Office 31', 'Main Street', '31');
        TopUpCard::factory()->create(['serial_no' => '2609111128316006']);
        $initialBatchCount = Batch::query()->count();
        $csv = implode("\n", [
            'serial_no,pin,amount,generate_date',
            '2609111128316006,5234567890123456,1000,2030-12-31',
            '2609111128316007,6234567890123456,invalid,2030-12-31',
        ]);

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertRedirect('/top-up-cards/card-import');

        $job = Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job'];

        try {
            $job->handle();
            $this->fail('The invalid amount must be reported before database duplicates are checked.');
        } catch (CsvImportException $exception) {
            $this->assertSame('csv.import_errors.invalid_row', $exception->translationKey);
            $this->assertSame(['line' => 3], $exception->replace);
        }

        $this->assertSame($initialBatchCount, Batch::query()->count());
    }

    public function test_csv_import_rolls_back_batch_and_all_cards_when_any_chunk_fails(): void
    {
        config(['top_up_cards.chunk_size' => 1]);
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $this->makeOffice('Office 31', 'Main Street', '31');
        $csv = implode("\n", [
            'serial_no,pin,amount,generate_date',
            '2609111128316008,3234567890123456,1000,2030-12-31',
            '2609111128316009,4234567890123456,1000,2030-12-31',
        ]);

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertRedirect('/top-up-cards/card-import');

        $job = Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job'];
        DB::unprepared(
            "CREATE TRIGGER fail_top_up_card_insert BEFORE INSERT ON top_up_card WHEN NEW.serial_no = '2609111128316009' BEGIN SELECT RAISE(ABORT, 'simulated insert failure'); END",
        );

        try {
            $job->handle();
            $this->fail('The simulated card insert failure should abort the import.');
        } catch (\Throwable $exception) {
            $job->failed($exception);
        }

        $this->assertSame(0, Batch::query()->count());
        $this->assertSame(0, TopUpCard::query()->count());
    }

    public function test_deleting_a_batch_is_blocked_while_top_up_cards_exist(): void
    {
        $batch = Batch::factory()->create();
        $card = TopUpCard::factory()->create(['batch_id' => $batch->id]);

        try {
            $batch->delete();
            $this->fail('Deleting a batch with top-up cards must fail due to FK restrict.');
        } catch (\Throwable) {
            // sqlite FK / restrictOnDelete
        }

        $this->assertDatabaseHas('batches', ['id' => $batch->id]);
        $this->assertDatabaseHas('top_up_card', ['id' => $card->id]);
    }

    public function test_office_crud_uses_localized_fields_and_contact_details(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $office = $this->makeOffice('Old office', 'Old street', '41');

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/offices')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/Office')
                    ->where('offices.0.name_en', 'Old office')
                    ->where('offices.0.address_en', 'Old street')
                    ->where('offices.0.phone_num1', '09123456789')
                    ->where('offices.0.latitude', null)
                    ->where('offices.0.longitude', null)
                    ->where('offices.0.telegram_link', null)
                    ->where('offices.0.wechat_link', null)
                    ->where('offices.0.viber_link', null),
            );

        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$office->id}", [
                'name_en' => 'Updated Office',
                'name_mm' => 'ပြင်ဆင်ထားသော ရုံး',
                'name_zh' => '更新后的办公室',
                'cd' => '42',
                'address_en' => 'Updated Street',
                'address_mm' => 'ပြင်ဆင်ထားသော လိပ်စာ',
                'address_zh' => '更新后的地址',
                'latitude' => '16.8661',
                'longitude' => '96.1951',
                'phone_num1' => '09223456780',
                'phone_num2' => '09223456781',
                'phone_num3' => null,
                'telegram_link' => 'https://t.me/updated-office',
                'wechat_link' => 'https://wechat.example/updated-office',
                'viber_link' => 'viber://chat?number=09223456780',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('offices', [
            'id' => $office->id,
            'name_en' => 'Updated Office',
            'name_mm' => 'ပြင်ဆင်ထားသော ရုံး',
            'name_zh' => '更新后的办公室',
            'address_en' => 'Updated Street',
            'address_mm' => 'ပြင်ဆင်ထားသော လိပ်စာ',
            'address_zh' => '更新后的地址',
            'latitude' => '16.8661000',
            'longitude' => '96.1951000',
            'cd' => '42',
            'phone_num1' => '09223456780',
            'phone_num2' => '09223456781',
            'phone_num3' => null,
            'telegram_link' => 'https://t.me/updated-office',
            'wechat_link' => 'https://wechat.example/updated-office',
            'viber_link' => 'viber://chat?number=09223456780',
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'top_up_card_office',
            'description' => 'office_updated',
            'event' => 'updated',
            'subject_id' => $office->id,
            'causer_id' => $actor->id,
        ]);

        $this->actingAs($actor, 'web')
            ->delete("/top-up-cards/offices/{$office->id}")
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('offices', ['id' => $office->id]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'top_up_card_office',
            'description' => 'office_deleted',
            'event' => 'deleted',
            'subject_id' => $office->id,
            'causer_id' => $actor->id,
        ]);
    }

    public function test_office_coordinates_are_optional_and_validated(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $payload = [
            'name_en' => 'Coordinates Office',
            'name_mm' => 'တည်နေရာရုံး',
            'name_zh' => '坐标网点',
            'cd' => '43',
            'address_en' => 'Main Street',
            'address_mm' => 'လိပ်စာ',
            'address_zh' => '地址',
            'phone_num1' => '09223456789',
            'latitude' => '-90',
            'longitude' => '180',
        ];

        $this->actingAs($actor, 'web')->post('/top-up-cards/offices', $payload)->assertSessionHasNoErrors();

        $office = Office::query()->where('cd', '43')->firstOrFail();
        $this->assertSame('-90.0000000', $office->fresh()->latitude);
        $this->assertSame('180.0000000', $office->fresh()->longitude);

        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$office->id}", [...$payload, 'latitude' => '90.00000001'])
            ->assertSessionHasErrors('latitude');

        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$office->id}", [...$payload, 'longitude' => '-180.12345678'])
            ->assertSessionHasErrors('longitude');
    }

    public function test_office_mutations_require_their_specific_permissions(): void
    {
        $this->autoGrantPermissions = false;
        $deniedAdmin = Admin::factory()->create();
        $office = $this->makeOffice('Permission Office', 'Main Street', '47');
        $payload = [
            'name_en' => 'Authorized Office',
            'name_mm' => 'အတည်ပြုရုံး',
            'name_zh' => '授权办公室',
            'cd' => '48',
            'address_en' => 'Main Street',
            'address_mm' => 'လိပ်စာ',
            'address_zh' => '地址',
            'phone_num1' => '09223456789',
        ];

        $this->actingAs($deniedAdmin, 'web')->post('/top-up-cards/offices', $payload)->assertForbidden();
        $this->actingAs($deniedAdmin, 'web')
            ->put("/top-up-cards/offices/{$office->id}", $payload)
            ->assertForbidden();
        $this->actingAs($deniedAdmin, 'web')
            ->delete("/top-up-cards/offices/{$office->id}")
            ->assertForbidden();

        $authorizedAdmin = Admin::factory()->create();
        $authorizedAdmin->givePermissionTo(['top-up-cards.create', 'top-up-cards.update', 'top-up-cards.delete']);

        $this->actingAs($authorizedAdmin, 'web')->post('/top-up-cards/offices', $payload)->assertSessionHasNoErrors();

        $createdOffice = Office::query()->where('cd', '48')->firstOrFail();
        $payload['cd'] = '49';

        $this->actingAs($authorizedAdmin, 'web')
            ->put("/top-up-cards/offices/{$createdOffice->id}", $payload)
            ->assertSessionHasNoErrors();

        $this->actingAs($authorizedAdmin, 'web')
            ->delete("/top-up-cards/offices/{$createdOffice->id}")
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('offices', ['id' => $createdOffice->id]);
    }

    public function test_office_social_links_reject_unsafe_schemes_and_accept_supported_service_schemes(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $payload = [
            'name_en' => 'Social Link Office',
            'name_mm' => 'လူမှုကွန်ရက်ရုံး',
            'name_zh' => '社交链接办公室',
            'cd' => '50',
            'address_en' => 'Main Street',
            'address_mm' => 'လိပ်စာ',
            'address_zh' => '地址',
            'phone_num1' => '09223456789',
            'telegram_link' => 'https://t.me/office',
            'wechat_link' => 'weixin://dl/chat?wechatid=office',
            'viber_link' => 'viber://chat?number=09223456789',
        ];

        $this->actingAs($actor, 'web')->post('/top-up-cards/offices', $payload)->assertSessionHasNoErrors();

        $office = Office::query()->where('cd', '50')->firstOrFail();
        $payload['telegram_link'] = 'javascript:alert(1)';

        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$office->id}", $payload)
            ->assertSessionHasErrors('telegram_link');

        $this->assertDatabaseHas('offices', [
            'id' => $office->id,
            'wechat_link' => 'weixin://dl/chat?wechatid=office',
            'viber_link' => 'viber://chat?number=09223456789',
        ]);
    }

    public function test_office_phone_numbers_allow_valid_myanmar_numbers_with_plus_and_hyphens(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/offices', [
                'name_en' => 'Phone Format Office',
                'name_mm' => 'ဖုန်းပုံစံရုံး',
                'name_zh' => '电话格式网点',
                'cd' => '23',
                'address_en' => 'Main Street',
                'address_mm' => 'လိပ်စာ',
                'address_zh' => '地址',
                'phone_num1' => '+95-9-22345678',
                'phone_num2' => '09-22345678',
                'phone_num3' => null,
            ])
            ->assertSessionHasNoErrors();

        $office = Office::query()->where('cd', '23')->firstOrFail();

        $this->actingAs($actor, 'web')
            ->put('/top-up-cards/offices/'.$office->id, [
                'name_en' => 'Phone Format Office',
                'name_mm' => 'ဖုန်းပုံစံရုံး',
                'name_zh' => '电话格式网点',
                'cd' => '23',
                'address_en' => 'Main Street',
                'address_mm' => 'လိပ်စာ',
                'address_zh' => '地址',
                'phone_num1' => '+95-9-22345678',
                'phone_num2' => '09 ABC',
                'phone_num3' => null,
            ])
            ->assertSessionHasErrors('phone_num2');
    }

    public function test_office_crud_rejects_invalid_myanmar_phone_numbers(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $payload = [
            'name_en' => 'Phone Validation Office',
            'name_mm' => 'ဖုန်းစစ်ဆေးရေးရုံး',
            'name_zh' => '电话验证网点',
            'cd' => '24',
            'address_en' => 'Main Street',
            'address_mm' => 'လိပ်စာ',
            'address_zh' => '地址',
            'phone_num1' => '09223456789',
            'phone_num2' => null,
            'phone_num3' => null,
        ];

        foreach (['0', '0988', '09123456789'] as $invalidPhone) {
            $this->actingAs($actor, 'web')
                ->post('/top-up-cards/offices', [
                    ...$payload,
                    'cd' => match ($invalidPhone) {
                        '0' => '24',
                        '0988' => '25',
                        default => '26',
                    },
                    'phone_num1' => $invalidPhone,
                ])
                ->assertSessionHasErrors('phone_num1');
        }

        $office = $this->makeOffice('Existing office', 'Main Street', '27');
        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$office->id}", [...$payload, 'cd' => '27', 'phone_num2' => '0988'])
            ->assertSessionHasErrors('phone_num2');
    }

    public function test_office_create_and_update_reject_duplicate_codes(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $existing = $this->makeOffice('Existing office', 'Main Street', '28');
        $payload = [
            'name_en' => 'Another office',
            'name_mm' => 'အခြားရုံး',
            'name_zh' => '其他办公室',
            'cd' => '28',
            'address_en' => 'Main Street',
            'address_mm' => 'လိပ်စာ',
            'address_zh' => '地址',
            'phone_num1' => '09223456789',
            'phone_num2' => null,
            'phone_num3' => null,
        ];

        $this->actingAs($actor, 'web')->post('/top-up-cards/offices', $payload)->assertSessionHasErrors('cd');

        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$existing->id}", [...$payload, 'cd' => '29'])
            ->assertSessionHasNoErrors();

        $this->makeOffice('Another existing office', 'Main Street', '28');
        $this->actingAs($actor, 'web')
            ->put("/top-up-cards/offices/{$existing->id}", $payload)
            ->assertSessionHasErrors('cd');
    }

    public function test_admins_can_block_a_valid_card(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $card = TopUpCard::factory()->create();

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/'.$card->id.'/block')
            ->assertRedirect();

        $this->assertSame(TopUpCardStatus::Blocked, $card->fresh()->status);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'top_up_card_blocked',
            'event' => ActivityLogEvent::Blocked->value,
            'subject_id' => $card->id,
            'causer_id' => $actor->id,
        ]);
    }

    public function test_office_assignment_lists_batches_with_cards_regardless_of_status(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $blocked = TopUpCard::factory()->create(['status' => TopUpCardStatus::Blocked]);
        $active = TopUpCard::factory()->create(['status' => TopUpCardStatus::Active]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-import')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->has('batchPage.data', 2)
                    ->where('batchPage.per_page', 15)
                    ->where('batchPage.data.0.id', $active->batch_id)
                    ->where('batchPage.data.1.id', $blocked->batch_id)
                    ->where('filters.status', ''),
            );
    }

    public function test_office_assignment_filters_by_batch_status(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $activeBatch = Batch::factory()->create(['status' => 'active']);
        $blockedBatch = Batch::factory()->create(['status' => 'blocked']);
        TopUpCard::factory()->create(['batch_id' => $activeBatch->id, 'status' => TopUpCardStatus::Active]);
        TopUpCard::factory()->create(['batch_id' => $blockedBatch->id, 'status' => TopUpCardStatus::Active]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-import?status=blocked')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardImport')
                    ->has('batchPage.data', 1)
                    ->where('batchPage.data.0.id', $blockedBatch->id)
                    ->where('batchPage.data.0.status', 'blocked'),
            );
    }

    public function test_batch_list_shows_overdue_active_batches_as_expired_immediately(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $overdueBatch = Batch::factory()->create([
            'status' => BatchStatus::Active,
            'expires_at' => today()->subDay(),
        ]);
        $activeBatch = Batch::factory()->create([
            'status' => BatchStatus::Active,
            'expires_at' => today()->addDay(),
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-import')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('batchPage.data.0.id', $activeBatch->id)
                    ->where('batchPage.data.0.status', 'active')
                    ->where('batchPage.data.1.id', $overdueBatch->id)
                    ->where('batchPage.data.1.status', 'expired'),
            );

        $this->get('/top-up-cards/card-import?status=expired')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('batchPage.data', 1)
                    ->where('batchPage.data.0.id', $overdueBatch->id)
                    ->where('batchPage.data.0.status', 'expired'),
            );
    }

    public function test_blocking_batch_only_blocks_pending_and_unredeemed_active_cards(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create(['status' => 'active']);
        $pendingCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Pending,
        ]);
        $activeCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Active,
        ]);
        $usedCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
        ]);
        $expiredCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Expired,
        ]);
        $blockedCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Blocked,
        ]);
        $redeemedActiveCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Active,
            'redeemed_at' => now(),
        ]);

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/block')
            ->assertRedirect();

        $this->assertDatabaseHas('batches', [
            'id' => $batch->id,
            'status' => 'blocked',
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $activeCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $pendingCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $usedCard->id,
            'status' => TopUpCardStatus::Used->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $expiredCard->id,
            'status' => TopUpCardStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $blockedCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $redeemedActiveCard->id,
            'status' => TopUpCardStatus::Active->value,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::TopUpCardBatchImport->value,
            'description' => 'top_up_cards_batch_blocked',
            'event' => 'status_changed',
            'subject_id' => $batch->id,
            'causer_id' => $actor->id,
        ]);

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/block')
            ->assertRedirect();
    }

    public function test_blocking_already_blocked_batch_syncs_remaining_unredeemed_cards(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create(['status' => 'blocked']);
        $activeCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Active,
        ]);
        $pendingCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Pending,
        ]);
        $usedCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
        ]);

        $this->actingAs($actor, 'web')
            ->patch('/top-up-cards/batches/'.$batch->id.'/block')
            ->assertRedirect();

        $this->assertDatabaseHas('top_up_card', [
            'id' => $activeCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $pendingCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $usedCard->id,
            'status' => TopUpCardStatus::Used->value,
        ]);
    }

    public function test_office_assign_csv_import_rejects_existing_active_cards(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $batch = Batch::query()->create([
            'batch_no' => 'IMPORT-BATCH-0001',
            'total_value' => 1000,
            'quantity' => 1,
            'status' => 'active',
            'expires_at' => now()->addDays(30)->toDateString(),
            'metadata' => [
                'items' => [['office_cd' => '88', 'amount' => 1000, 'quantity' => 1]],
            ],
        ]);
        $this->makeOffice('Office 88', 'Main Street', '88');
        $card = TopUpCard::factory()->create([
            'serial_no' => '2609111128886006',
            'status' => TopUpCardStatus::Active,
            'batch_id' => $batch->id,
        ]);

        $csv = "serial_no,pin,amount,generate_date\n2609111128886006,1234567890123456,1000,2026-11-03\n";

        $this->actingAs($actor, 'web')
            ->post('/top-up-cards/cards/import', [
                'file' => UploadedFile::fake()->createWithContent('cards.csv', $csv),
                'return' => 'assign',
            ])
            ->assertRedirect('/top-up-cards/card-import');

        Queue::assertPushed(ImportGeneratedTopUpCardsJob::class, 1);
        $job = Queue::pushedJobs()[ImportGeneratedTopUpCardsJob::class][0]['job'];

        try {
            $job->handle();
            $this->fail('An import must reject a serial number that already exists.');
        } catch (CsvImportException $exception) {
            $this->assertSame('csv.import_errors.serial_already_exists', $exception->translationKey);
            $this->assertSame(['line' => 2], $exception->replace);
            $job->failed($exception);
        }

        $this->assertSame(TopUpCardStatus::Active, $card->fresh()->status);
    }

    public function test_card_history_can_filter_by_office_and_returns_office_name_and_code(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $office = $this->makeOffice('Central Office', 'Main Street', '31');
        $otherOffice = $this->makeOffice('North Office', 'North Street', '11');
        $matchingCard = TopUpCard::factory()->create(['office_id' => $office->id]);
        TopUpCard::factory()->create(['office_id' => $otherOffice->id]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?office='.$office->id)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->has('cards.data', 1)
                    ->where('cards.data.0.id', $matchingCard->id)
                    ->where('cards.data.0.office.name', 'Central Office')
                    ->where('cards.data.0.office.code', '31')
                    ->where('cards.per_page', 15)
                    ->where('offices.0.code', '31')
                    ->where('filters.office', (string) $office->id),
            );
    }

    public function test_card_history_normalizes_decimal_amount_filters_and_lists_existing_values(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $card = TopUpCard::factory()->create(['amount' => 100]);
        TopUpCard::factory()->create(['amount' => 250]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&amount=100.00')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('filters.amount', '100.00')
                    ->where('amounts', fn ($amounts) => collect($amounts)->contains('100.00') && collect($amounts)->contains('250.00'))
                    ->has('cards.data', 1)
                    ->where('cards.data.0.id', $card->id),
            );
    }

    public function test_card_history_rejects_invalid_date_ranges_for_page_and_export(): void
    {
        $admin = Admin::factory()->create();
        $admin->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($admin, 'web')
            ->get('/top-up-cards/card-history?from=2026-13-40')
            ->assertSessionHasErrors('from');

        $this->actingAs($admin, 'web')
            ->postJson('/top-up-cards/card-history/export', [
                'from' => '2026-12-10',
                'to' => '2026-12-09',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_card_history_shows_available_pins_but_leaves_legacy_hashes_blank(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $visiblePin = '1234567890123456';
        $cardWithPin = TopUpCard::factory()->create([
            'pin' => TopUpCardPin::hash($visiblePin),
            'pin_encrypted' => Crypt::encryptString($visiblePin),
        ]);
        $legacyCard = TopUpCard::factory()->create([
            'pin_encrypted' => null,
            'created_at' => now()->addSecond(),
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('canViewPins', true)
                    ->where('cards.data.0.id', $legacyCard->id)
                    ->where('cards.data.0.pin', null)
                    ->where('cards.data.1.id', $cardWithPin->id)
                    ->where('cards.data.1.pin', $visiblePin),
            );
    }

    public function test_card_history_export_includes_filtered_pins_and_requires_system_export_permission(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $batch = Batch::factory()->create();
        $pin = '1234567890123456';
        $card = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'pin' => TopUpCardPin::hash($pin),
            'pin_encrypted' => Crypt::encryptString($pin),
            'amount' => 100,
        ]);
        TopUpCard::factory()->create(['amount' => 500]);

        $response = $this->actingAs($actor, 'web')
            ->postJson('/top-up-cards/card-history/export', [
                'batch' => (string) $batch->id,
                'amount' => '100',
            ])
            ->assertAccepted()
            ->assertJsonPath('status', 'queued');
        $exportId = $response->json('id');
        $this->assertIsString($exportId);

        $this->actingAs($actor, 'web')
            ->getJson('/top-up-cards/card-history/export/'.$exportId.'/status')
            ->assertOk()
            ->assertJsonPath('status', 'queued');

        $csv = $this->runCardHistoryExport($exportId);
        $rows = $this->parseCsv($csv);
        $this->assertSame(
            [
                'Serial No.',
                'PIN',
                'Point Value',
                'Status',
                'Batch No.',
                'Office',
                'Activated At',
                'Expires At',
                'Redeemed By',
                'Redeemed At',
                'Transaction No.',
            ],
            $rows[0],
        );
        $this->assertSame($card->serial_no, $rows[1][0]);
        $this->assertSame($pin, $rows[1][1]);
        $this->assertCount(2, $rows);

        $this->actingAs($actor, 'web')
            ->getJson('/top-up-cards/card-history/export/'.$exportId.'/status')
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('processed', 1);
        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history/export/'.$exportId.'/download')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeaderContains('content-disposition', '.csv');

        $otherAdmin = Admin::factory()->create();
        $otherAdmin->assignRole(AppPermissions::SuperAdmin);
        $this->actingAs($otherAdmin, 'web')
            ->getJson('/top-up-cards/card-history/export/'.$exportId.'/status')
            ->assertNotFound();

        $this->autoGrantPermissions = false;
        $viewer = Admin::factory()->create();
        $viewer->givePermissionTo('top-up-cards.view');

        $this->actingAs($viewer, 'web')->postJson('/top-up-cards/card-history/export')->assertForbidden();
    }

    public function test_staff_officers_cannot_view_or_export_card_pins(): void
    {
        $staffOfficer = Admin::factory()->create();
        $staffOfficer->assignRole(AppPermissions::StaffOfficer);
        $staffOfficer->givePermissionTo(AppPermissions::SystemExport);
        Storage::fake('local');
        Queue::fake();
        $pin = '1234567890123456';
        $card = TopUpCard::factory()->create([
            'pin' => TopUpCardPin::hash($pin),
            'pin_encrypted' => Crypt::encryptString($pin),
        ]);
        $this->actingAs($staffOfficer, 'web')
            ->withSession([
                'top_up_card_export_batch' => [['id' => $card->id, 'serial_no' => $card->serial_no, 'pin' => $pin]],
            ])
            ->get('/top-up-cards/card-history?batch=all')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('canViewPins', false)
                    ->missing('generated')
                    ->where('cards.data.0.pin', null),
            );

        $response = $this->actingAs($staffOfficer, 'web')
            ->postJson('/top-up-cards/card-history/export', ['batch' => 'all'])
            ->assertAccepted();
        $rows = $this->parseCsv($this->runCardHistoryExport($response->json('id')));
        $this->assertNotContains('PIN', $rows[0]);
        $this->assertSame($card->serial_no, $rows[1][0]);
        $this->assertCount(count($rows[0]), $rows[1]);

        $staffOfficer->givePermissionTo(AppPermissions::TopUpCardViewPin);
        $this->actingAs($staffOfficer, 'web')
            ->get('/top-up-cards/card-history?batch=all')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('canViewPins', true)
                    ->where('cards.data.0.pin', $pin),
            );
    }

    public function test_batch_import_page_shows_import_date_for_date_range(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $office = $this->makeOffice('Office 31', 'Main Street', '31');
        $otherOffice = $this->makeOffice('Office 32', 'Second Street', '32');
        $batch = Batch::factory()->create();
        $batch->forceFill(['created_at' => '2026-11-10 12:00:00', 'updated_at' => '2026-11-10 12:00:00'])->save();
        $outsideRange = Batch::factory()->create();
        $outsideRange
            ->forceFill(['created_at' => '2026-11-12 12:00:00', 'updated_at' => '2026-11-12 12:00:00'])
            ->save();

        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $office->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $office->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
            'ledger_transaction_id' => null,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $otherOffice->id,
            'amount' => 50,
            'status' => TopUpCardStatus::Pending,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $outsideRange->id,
            'office_id' => $office->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
        ]);
        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-import?import_from=2026-11-10&import_to=2026-11-10')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.import_from', '2026-11-10')
                    ->where('filters.import_to', '2026-11-10')
                    ->has('batchPage.data', 1)
                    ->where('batchPage.data.0.imported_at', '2026-11-10'),
            );
    }

    public function test_office_page_shows_denomination_statistics_grouped_by_office(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $office = $this->makeOffice('Office 31', 'Main Street', '31');
        $otherOffice = $this->makeOffice('Office 32', 'Second Street', '32');
        $firstBatch = Batch::factory()->create();
        $secondBatch = Batch::factory()->create();
        $thirdBatch = Batch::factory()->create();
        $fourthBatch = Batch::factory()->create();
        $fifthBatch = Batch::factory()->create();

        TopUpCard::factory()->create([
            'office_id' => $office->id,
            'batch_id' => $firstBatch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
        ]);
        TopUpCard::factory()->create([
            'office_id' => $office->id,
            'batch_id' => $secondBatch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
        ]);
        TopUpCard::factory()->create([
            'office_id' => $office->id,
            'batch_id' => $fourthBatch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Blocked,
        ]);
        TopUpCard::factory()->create([
            'office_id' => $office->id,
            'batch_id' => $fifthBatch->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Expired,
        ]);
        TopUpCard::factory()->create([
            'office_id' => $otherOffice->id,
            'batch_id' => $thirdBatch->id,
            'amount' => 50,
            'status' => TopUpCardStatus::Pending,
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/offices')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/Office')
                    ->where('offices.0.top_up_cards_count', 4)
                    ->where('offices.0.top_up_cards_sum_amount', 400)
                    ->where('offices.1.top_up_cards_count', 1)
                    ->where('offices.1.top_up_cards_sum_amount', 50)
                    ->has('denominationStats', 2)
                    ->where('denominationStats.0.office', 'Office 31')
                    ->where('denominationStats.0.office_code', '31')
                    ->where('denominationStats.0.assigned_count', 4)
                    ->where('denominationStats.0.assigned_value', 400)
                    ->where('denominationStats.0.used_count', 1)
                    ->where('denominationStats.0.used_value', 100)
                    ->where('denominationStats.0.blocked_count', 1)
                    ->where('denominationStats.0.blocked_value', 100)
                    ->where('denominationStats.0.expired_count', 1)
                    ->where('denominationStats.0.expired_value', 100)
                    ->where('denominationStats.0.remaining_count', 1)
                    ->where('denominationStats.0.remaining_value', 100)
                    ->where('denominationStats.1.office', 'Office 32')
                    ->where('denominationStats.1.office_code', '32'),
            );
    }

    public function test_batch_activation_can_be_reversed_only_before_any_card_is_used(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create(['status' => 'active', 'expires_at' => '2028-11-10']);
        $card = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'status' => TopUpCardStatus::Active,
            'activated_at' => '2026-11-10',
            'expires_at' => '2028-11-10',
        ]);

        $this->actingAs($actor, 'web')
            ->patch("/top-up-cards/batches/{$batch->id}/reverse-activation")
            ->assertRedirect();

        $this->assertDatabaseHas('batches', ['id' => $batch->id, 'status' => 'pending', 'expires_at' => null]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $card->id,
            'status' => 'pending',
            'activated_at' => null,
            'expires_at' => null,
        ]);

        $usedBatch = Batch::factory()->create(['status' => 'active']);
        TopUpCard::factory()->create([
            'batch_id' => $usedBatch->id,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
        ]);

        $this->patch("/top-up-cards/batches/{$usedBatch->id}/reverse-activation")
            ->assertRedirect()
            ->assertSessionHas('import_error', [
                'title' => 'top_up_cards.reverse_batch_failed',
                'key' => 'top_up_cards.batch_has_used_cards',
                'replace' => [],
            ]);
        $this->assertDatabaseHas('batches', ['id' => $usedBatch->id, 'status' => 'active']);

        $pendingBatch = Batch::factory()->create(['status' => 'pending']);
        $this->patch("/top-up-cards/batches/{$pendingBatch->id}/reverse-activation")
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'top_up_cards.batch_not_active');

        $emptyBatch = Batch::factory()->create(['status' => 'active']);
        $this->patch("/top-up-cards/batches/{$emptyBatch->id}/reverse-activation")
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'top_up_cards.batch_has_no_cards');

        $pendingCardBatch = Batch::factory()->create(['status' => 'active']);
        TopUpCard::factory()->create([
            'batch_id' => $pendingCardBatch->id,
            'status' => TopUpCardStatus::Pending,
        ]);
        $this->patch("/top-up-cards/batches/{$pendingCardBatch->id}/reverse-activation")
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'top_up_cards.batch_cards_not_active');
    }

    public function test_batch_can_be_deleted_only_before_any_card_is_used(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create();
        $card = TopUpCard::factory()->create(['batch_id' => $batch->id]);

        $this->actingAs($actor, 'web')
            ->delete("/top-up-cards/batches/{$batch->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('batches', ['id' => $batch->id]);
        $this->assertDatabaseMissing('top_up_card', ['id' => $card->id]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'top_up_cards_batch_deleted',
            'subject_id' => $batch->id,
            'causer_id' => $actor->id,
        ]);

        $usedBatch = Batch::factory()->create();
        TopUpCard::factory()->create([
            'batch_id' => $usedBatch->id,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
        ]);

        $this->delete("/top-up-cards/batches/{$usedBatch->id}")
            ->assertRedirect()
            ->assertSessionHas('import_error', [
                'title' => 'top_up_cards.delete_batch_failed',
                'key' => 'top_up_cards.batch_has_used_cards_cannot_delete',
                'replace' => [],
            ]);
        $this->assertDatabaseHas('batches', ['id' => $usedBatch->id]);
    }

    public function test_card_history_export_streams_rows_across_query_chunks(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $batch = Batch::factory()->create();
        $office = Office::factory()->create();
        $now = now();

        $cards = [];

        for ($index = 1; $index <= 1001; $index++) {
            $cards[] = [
                'serial_no' => str_pad((string) $index, 16, '0', STR_PAD_LEFT),
                'pin' => str_pad((string) $index, 64, '0', STR_PAD_LEFT),
                'pin_encrypted' => null,
                'amount' => 100,
                'status' => TopUpCardStatus::Active->value,
                'generate_date' => $now->toDateString(),
                'activated_at' => $now->toDateString(),
                'expires_at' => $now->copy()->addYear()->toDateString(),
                'redeemed_at' => null,
                'redeemed_by' => null,
                'office_id' => $office->id,
                'batch_id' => $batch->id,
                'ledger_transaction_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($cards, 50) as $chunk) {
            DB::table('top_up_card')->insert($chunk);
        }

        $response = $this->actingAs($actor, 'web')
            ->postJson('/top-up-cards/card-history/export', ['batch' => 'all'])
            ->assertAccepted();
        $rows = $this->parseCsv($this->runCardHistoryExport($response->json('id')));
        $this->assertCount(1002, $rows);
        $this->assertContains('0000000000001001', array_column(array_slice($rows, 1), 0));
    }

    public function test_card_history_export_escapes_spreadsheet_formulas_in_text_fields(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        Storage::fake('local');
        Queue::fake();
        $redeemedBy = User::factory()->create(['name' => '=1+1']);
        TopUpCard::factory()->redeemed($redeemedBy)->create();

        $response = $this->actingAs($actor, 'web')
            ->postJson('/top-up-cards/card-history/export', ['batch' => 'all'])
            ->assertAccepted();

        $rows = $this->parseCsv($this->runCardHistoryExport($response->json('id')));
        $this->assertSame("'=1+1", $rows[1][8]);
    }

    public function test_card_history_defaults_to_latest_imported_batch_but_all_can_be_selected(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $olderImport = Batch::factory()->create([
            'batch_no' => '202611110001',
            'metadata' => ['import_status' => 'completed'],
        ]);
        $latestImport = Batch::factory()->create([
            'batch_no' => '202611120001',
            'metadata' => ['import_status' => 'completed'],
        ]);
        $generatedBatch = Batch::factory()->create(['batch_no' => '202611120002']);
        $office = Office::factory()->create();
        TopUpCard::factory()->create(['batch_id' => $olderImport->id, 'office_id' => $office->id]);
        TopUpCard::factory()->create(['batch_id' => $latestImport->id, 'office_id' => $office->id]);
        TopUpCard::factory()->create(['batch_id' => $generatedBatch->id, 'office_id' => $office->id]);
        TopUpCard::factory()
            ->count(101)
            ->create([
                'batch_id' => $latestImport->id,
                'office_id' => $office->id,
            ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('filters.batch', (string) $latestImport->id)
                    ->has('cards.data', 15)
                    ->where('cards.total', 102)
                    ->where('cards.data.0.batch_no', '202611120001')
                    ->where(
                        'cards.links',
                        fn ($links) => collect($links)->contains(
                            fn ($link) => str_contains((string) ($link['url'] ?? ''), 'batch='.$latestImport->id) &&
                                str_contains((string) ($link['url'] ?? ''), 'page=2'),
                        ),
                    ),
            );

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('filters.batch', '')
                    ->has('cards.data', 15)
                    ->where(
                        'cards.links',
                        fn ($links) => collect($links)->contains(
                            fn ($link) => str_contains((string) ($link['url'] ?? ''), 'batch=all') &&
                                str_contains((string) ($link['url'] ?? ''), 'page=2'),
                        ),
                    ),
            );

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&page=2')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('filters.batch', '')
                    ->where('cards.current_page', 2)
                    ->where('cards.total', 104)
                    ->has('cards.data', 15),
            );
    }

    public function test_card_history_stats_follow_status_amount_batch_office_and_date_filters(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $batch = Batch::factory()->create(['batch_no' => '202611120003']);
        $office = $this->makeOffice('Central Office', 'Main Street', '31');
        $otherOffice = $this->makeOffice('North Office', 'North Street', '11');
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $office->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Pending,
        ]);
        $activeCard = TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $office->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $otherOffice->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Pending,
        ]);
        TopUpCard::factory()->create([
            'batch_id' => $batch->id,
            'office_id' => $office->id,
            'amount' => 500,
            'status' => TopUpCardStatus::Pending,
        ]);

        $this->actingAs($actor, 'web')
            ->get(
                '/top-up-cards/card-history?amount=100&batch='.
                    $batch->id.
                    '&office='.
                    $office->id.
                    '&status=active&from=2050-01-01',
            )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->has('cards.data', 0)
                    ->where('stats', [
                        'total' => 0,
                        'total_value' => 0,
                        'pending' => 0,
                        'active' => 0,
                        'used' => 0,
                        'expired' => 0,
                        'blocked' => 0,
                        'pending_value' => 0,
                        'active_value' => 0,
                        'used_value' => 0,
                        'expired_value' => 0,
                        'blocked_value' => 0,
                    ]),
            );
    }

    public function test_card_history_remaining_filter_only_shows_unexpired_active_cards(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $remaining = TopUpCard::factory()->create([
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-17',
        ]);
        TopUpCard::factory()->create([
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-16',
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&status=active&remaining=1')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('filters.remaining', true)
                    ->has('cards.data', 1)
                    ->where('cards.data.0.id', $remaining->id)
                    ->where('stats.total', 1)
                    ->where('stats.active', 1),
            );
    }

    public function test_card_history_status_filter_and_stats_treat_overdue_active_cards_as_expired(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $overdue = TopUpCard::factory()->create([
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-16',
        ]);
        $notExpired = TopUpCard::factory()->create([
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-17',
        ]);

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&status=expired')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->has('cards.data', 1)
                    ->where('cards.data.0.id', $overdue->id)
                    ->where('cards.data.0.status', TopUpCardStatus::Expired->value)
                    ->where('stats.expired', 1)
                    ->where('stats.active', 0),
            );

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&status=active')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->has('cards.data', 1)
                    ->where('cards.data.0.id', $notExpired->id)
                    ->where('stats.active', 1)
                    ->where('stats.expired', 0),
            );
    }

    public function test_card_history_only_exposes_a_safe_top_up_report_return_path(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $reportPath = '/reports/top-ups?mode=yearly&year=2026';

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&return_to='.urlencode($reportPath))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('return_to', $reportPath)
                    ->where('filters.return_to', $reportPath),
            );

        $this->actingAs($actor, 'web')
            ->get('/top-up-cards/card-history?batch=all&return_to='.urlencode('https://example.com'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('TopUpCards/CardHistory')
                    ->where('return_to', null)
                    ->where('filters.return_to', ''),
            );
    }

    public function test_card_history_can_filter_and_count_pending_cards(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        TopUpCard::factory()->create(['status' => TopUpCardStatus::Active, 'amount' => 50]);
        $pending = TopUpCard::factory()->create(['status' => TopUpCardStatus::Pending, 'amount' => 100]);

        $this->actingAs($actor, 'web')->get('/top-up-cards/card-history?status=pending')->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->component('TopUpCards/CardHistory')
                ->where('filters.status', 'pending')
                ->has('cards.data', 1)
                ->where('cards.data.0.id', $pending->id)
                ->where('stats', [
                    'total' => 1,
                    'total_value' => 100,
                    'pending' => 1,
                    'active' => 0,
                    'used' => 0,
                    'expired' => 0,
                    'blocked' => 0,
                    'pending_value' => 100,
                    'active_value' => 0,
                    'used_value' => 0,
                    'expired_value' => 0,
                    'blocked_value' => 0,
                ]),
        );
    }

    /**
     * @return list<list<string|null>>
     */
    private function parseCsv(string $contents): array
    {
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new \RuntimeException('Unable to open the CSV test stream.');
        }

        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    private function runCardHistoryExport(string $exportId): string
    {
        $job = Queue::pushedJobs()[ExportTopUpCardHistoryJob::class][0]['job'];
        $job->handle(app(TopUpCardHistoryQuery::class));

        $state = Cache::get(ExportTopUpCardHistoryJob::cacheKey($exportId));
        $this->assertSame('completed', $state['status']);

        return Storage::disk('local')->get($state['path']);
    }
}
