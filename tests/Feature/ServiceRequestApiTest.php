<?php

namespace Tests\Feature;

use App\Enums\FailureType;
use App\Models\CgNetProduct;
use App\Models\ChangePasswordRequest;
use App\Models\ChangePlanRequest;
use App\Models\FailureReport;
use App\Models\InstallationApplication;
use App\Models\FailureType as FailureTypeModel;
use App\Models\Package;
use App\Models\RelocationRequest;
use App\Models\User;
use App\Support\StoresPublicImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceRequestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'no_internet',
            'slow_internet',
            'unstable_connection',
            'password_issue',
            'equipment_failure',
            'other',
        ] as $index => $code) {
            FailureTypeModel::query()->create([
                'code' => $code,
                'name_en' => $code,
                'name_my' => $code,
                'name_zh' => $code,
                'sort_order' => $index,
            ]);
        }
    }

    public function test_service_request_apis_require_authentication(): void
    {
        foreach (
            [
                '/api/failure-reports',
                '/api/failure-reports/types',
                '/api/change-plan-requests',
                '/api/change-password-requests',
                '/api/relocation-requests',
                '/api/installation-application',
            ]
            as $endpoint
        ) {
            $this->getJson($endpoint)->assertUnauthorized();
        }

        foreach (
            [
                '/api/failure-reports/create',
                '/api/change-plan-requests/create',
                '/api/change-password-requests/create',
                '/api/relocation-requests/create',
                '/api/installation-application/create',
            ]
            as $endpoint
        ) {
            $this->postJson($endpoint)->assertUnauthorized();
        }
    }

    public function test_customer_can_create_update_cancel_and_delete_a_broadband_application(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '249',
            'product_name' => '100M office',
            'product_name_en' => 'Customized 100M office',
            'product_name_my' => 'စိတ်ကြိုက် 100M office',
            'product_name_zh' => '自定义 100M office',
            'product_price' => 2000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => '移动网_办公',
            'product_line_en' => 'Customized line',
            'product_line_my' => 'စိတ်ကြိုက်လိုင်း',
            'product_line_zh' => '自定义线路',
            'product_speed' => '100M',
            'display_color' => '#123456',
            'is_active' => false,
            'is_special' => true,
            'is_available' => true,
            'sort_order' => 1,
        ]);
        $applicationData = [
            'contact_name' => 'Test Customer',
            'service_type' => 'FTTH',
            'package_detail' => [
                'product_id' => '249',
                'product_name' => '100M office',
                'product_line' => 'FTTH',
                'product_speed' => '100M',
                'product_price' => 2000,
                'installation_fee' => 500,
                'month_cycle' => 1,
                'month_cycle_unit' => '月',
                'location_source' => 'custom',
                'location_description' => 'Pyay Road, Kamayut, Yangon',
            ],
            'quantity' => 2,
            'longitude' => 96.1234567,
            'latitude' => 16.9876543,
            'address' => 'Customer address',
            'contact_phone' => '09922345678',
            'note' => 'Please install soon.',
            'id_type' => 'NRC',
            'id_name' => 'Test Customer',
            'id_number' => '12/ABC(N)123456',
            'photos' => [UploadedFile::fake()->image('id-front.jpg'), UploadedFile::fake()->image('id-back.jpg')],
            'image' => UploadedFile::fake()->image('installation.jpg'),
        ];

        $response = $this->withToken($token)
            ->post('/api/installation-application/create', $applicationData, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('code', 'MSG-REQ-002')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.contact_name', 'Test Customer')
            ->assertJsonPath('data.service_type', 'FTTH')
            ->assertJsonPath('data.ticket_number', 'INT' . now()->format('md') . '0001')
            ->assertJsonPath('data.package_detail.product_id', '249')
            ->assertJsonPath('data.package_detail.product_name_en', 'Customized 100M office')
            ->assertJsonPath('data.package_detail.product_line_en', 'Customized line')
            ->assertJsonMissingPath('data.package_detail.display_color')
            ->assertJsonMissingPath('data.package_detail.is_special')
            ->assertJsonMissingPath('data.package_detail.sort_order')
            ->assertJsonPath('data.package_detail.location_source', 'custom')
            ->assertJsonPath('data.package_detail.location_description', 'Pyay Road, Kamayut, Yangon')
            ->assertJsonPath('data.quantity', 2)
            ->assertJsonPath('data.contact_phone', '959922345678')
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonMissingPath('data.photos');
        $this->assertEqualsWithDelta(96.1234567, (float) $response->json('data.longitude'), 0.0000001);
        $this->assertEqualsWithDelta(16.9876543, (float) $response->json('data.latitude'), 0.0000001);
        Http::assertSentCount(1);
        Http::assertSent(fn($request) => str_contains($request['text'], '📡 NEW BROADBAND INSTALLATION'));
        $application = InstallationApplication::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($application->image_url);
        $this->assertTrue(Storage::disk('public')->exists($application->image_url));
        $this->assertSame(StoresPublicImage::url($application->image_url), $response->json('data.image_url'));
        $this->assertArrayNotHasKey('product_name_en', $application->package_detail);

        $this->withToken($token)
            ->getJson('/api/installation-application')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.package_detail.product_name_en', 'Customized 100M office')
            ->assertJsonPath('data.0.package_detail.product_line_en', 'Customized line')
            ->assertJsonMissingPath('data.0.package_detail.display_color')
            ->assertJsonMissingPath('data.0.package_detail.is_special')
            ->assertJsonMissingPath('data.0.package_detail.sort_order');
        $this->withToken($token)
            ->getJson('/api/installation-application/' . $application->id)
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.package_detail.product_name_en', 'Customized 100M office')
            ->assertJsonPath('data.package_detail.product_line_en', 'Customized line')
            ->assertJsonMissingPath('data.package_detail.display_color')
            ->assertJsonMissingPath('data.package_detail.is_special')
            ->assertJsonMissingPath('data.package_detail.sort_order');

        $updateResponse = $this->withToken($token)
            ->put(
                '/api/installation-application/' . $application->id,
                [
                    ...$applicationData,
                    'contact_name' => 'Updated Customer',
                    'address' => 'Updated customer address',
                    'quantity' => 3,
                    'longitude' => 96.2,
                    'latitude' => 16.9,
                    'photos' => [
                        UploadedFile::fake()->image('updated-front.jpg'),
                        UploadedFile::fake()->image('updated-back.jpg'),
                    ],
                    'image' => UploadedFile::fake()->image('installation-updated.jpg'),
                ],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-003')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.contact_name', 'Updated Customer')
            ->assertJsonPath('data.address', 'Updated customer address')
            ->assertJsonPath('data.package_detail.product_name_en', 'Customized 100M office')
            ->assertJsonPath('data.package_detail.product_line_en', 'Customized line')
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonMissingPath('data.photos');
        $this->assertEqualsWithDelta(96.2, (float) $updateResponse->json('data.longitude'), 0.0000001);
        $this->assertEqualsWithDelta(16.9, (float) $updateResponse->json('data.latitude'), 0.0000001);
        $application->refresh();
        $this->assertNotSame($response->json('data.image_url'), $updateResponse->json('data.image_url'));
        $this->assertTrue(Storage::disk('public')->exists($application->image_url));
        Http::assertSentCount(2);
        Http::assertSent(fn($request) => str_contains($request['text'], '🔄 BROADBAND INSTALLATION UPDATED'));

        $this->withToken($token)
            ->patchJson('/api/installation-application/' . $application->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-001')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.package_detail.product_name_en', 'Customized 100M office')
            ->assertJsonPath('data.package_detail.product_line_en', 'Customized line')
            ->assertJsonPath('data.status', 'cancelled');
        Http::assertSentCount(3);
        Http::assertSent(fn($request) => str_contains($request['text'], '🚫 BROADBAND INSTALLATION CANCELLED'));

        $this->withToken($token)
            ->deleteJson('/api/installation-application/' . $application->id)
            ->assertNoContent();

        $this->assertSoftDeleted('installation_applications', ['id' => $application->id]);
    }

    public function test_customer_can_create_broadband_application_while_another_is_under_review(): void
    {
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        InstallationApplication::factory()->create([
            'user_id' => $user->id,
            'status' => 'under_review',
        ]);

        $this->withToken($token)
            ->postJson('/api/installation-application/create', [
                'contact_name' => 'Test Customer',
                'service_type' => 'FTTH',
                'package_detail' => [
                    'product_id' => '249',
                    'product_name' => '100M office',
                    'product_price' => 2000,
                    'installation_fee' => 500,
                    'month_cycle' => 1,
                ],
                'address' => 'Customer address',
                'contact_phone' => '95922345678',
                'latitude' => 16.8661,
                'longitude' => 96.1951,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'under_review');

        $this->assertDatabaseCount('installation_applications', 2);
    }

    public function test_broadband_application_stores_cg_router_as_the_service_type(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $applicationData = [
            'contact_name' => 'Test Customer',
            'service_type' => 'CG',
            'package_detail' => [
                'product_id' => 246,
                'product_name' => 'CG-NET_20M_3个月',
                'product_line' => 'CG-无线网',
                'product_speed' => '20M',
                'product_price' => 588.0,
                'installation_fee' => 350.0,
                'month_cycle' => 3,
                'month_cycle_unit' => '月',
            ],
            'address' => 'Customer address',
            'contact_phone' => '09922345678',
            'latitude' => 16.8661,
            'longitude' => 96.1951,
            'note' => 'Please install soon.',
            'id_type' => 'NRC',
            'id_name' => 'Test Customer',
            'id_number' => '12/ABC(N)123456',
            'photos' => [UploadedFile::fake()->image('id-front.jpg'), UploadedFile::fake()->image('id-back.jpg')],
        ];

        $response = $this->withToken($token)
            ->post('/api/installation-application/create', $applicationData, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.service_type', 'CG Router')
            ->assertJsonPath('data.package_detail.product_id', '246');

        $applicationId = $response->json('data.id');
        $this->assertDatabaseHas('installation_applications', [
            'id' => $applicationId,
            'service_type' => 'CG Router',
        ]);

        $this->withToken($token)
            ->put(
                '/api/installation-application/' . $applicationId,
                [...$applicationData, 'service_type' => 'CG Router'],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->assertJsonPath('data.service_type', 'CG Router');
    }

    public function test_installation_products_use_customized_product_response_shape(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '249',
            'product_name' => 'Provider product',
            'product_name_en' => 'Customized product',
            'product_name_my' => 'စိတ်ကြိုက်ပစ္စည်း',
            'product_name_zh' => '自定义产品',
            'product_price' => 2000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH',
            'product_line_en' => 'Customized line',
            'product_line_my' => 'စိတ်ကြိုက်လိုင်း',
            'product_line_zh' => '自定义线路',
            'product_speed' => '100M',
            'display_color' => '#123456',
            'is_active' => true,
            'is_special' => true,
            'sort_order' => 3,
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/FTTHProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [
                    [
                        'productID' => '249',
                        'productName' => '办公移动网_100M_月',
                        'productPrice' => 2000.0,
                        'monthCycle' => 1,
                        'monthCycleUnit' => '月',
                        'productLine' => '移动网_办公',
                        'productSpeed' => '100M',
                        'installationFee' => '500',
                    ],
                ],
            ]),
            'provider.test/WalletApp/ServerCommand/CGRouterProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [
                    [
                        'productID' => '310',
                        'productName' => 'CG Router 50M',
                        'productPrice' => 1500.0,
                        'monthCycle' => 1,
                        'monthCycleUnit' => '月',
                        'productLine' => 'CG-Router',
                        'productSpeed' => '50M',
                        'installationFee' => 0,
                    ],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/products?service_type=FTTH')
            ->assertOk()
            ->assertJsonPath('data.0.productID', '249')
            ->assertJsonPath('data.0.productLine', '移动网_办公')
            ->assertJsonPath('data.0.productNameEn', 'Customized product')
            ->assertJsonPath('data.0.productNameMy', 'စိတ်ကြိုက်ပစ္စည်း')
            ->assertJsonPath('data.0.productNameZh', '自定义产品')
            ->assertJsonPath('data.0.productLineEn', 'Customized line')
            ->assertJsonPath('data.0.productLineMy', 'စိတ်ကြိုက်လိုင်း')
            ->assertJsonPath('data.0.productLineZh', '自定义线路')
            ->assertJsonPath('data.0.displayColor', '#123456')
            ->assertJsonPath('data.0.isSpecial', true)
            ->assertJsonPath('data.0.sortOrder', 3)
            ->assertJsonPath('data.0.installationFee', 500)
            ->assertJsonMissingPath('result');

        $this->withToken($token)
            ->getJson('/api/installation-application/products?service_type=CG')
            ->assertOk()
            ->assertJsonPath('data.0.productID', '310');
    }

    public function test_installation_products_endpoint_returns_message_code_when_catalog_unavailable(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/FTTHProductInfoListAPI' => Http::response([
                'ErrCode' => 100,
                'Message' => 'provider boom',
                'result' => [],
            ]),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/products?service_type=FTTH')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MSG-PKG-003')
            ->assertJsonMissing(['message' => 'provider boom']);
    }

    public function test_broadband_application_stores_accuracy_and_rejects_extra_coordinate_decimals(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $capturedAt = '2026-12-14T05:30:00Z';
        $applicationData = [
            'contact_name' => 'Test Customer',
            'service_type' => 'FTTH',
            'package_detail' => [
                'product_id' => '249',
                'product_name' => '100M office',
                'product_price' => 2000,
                'installation_fee' => 500,
                'month_cycle' => 1,
                'location_source' => 'current',
            ],
            'quantity' => 1,
            'longitude' => '96.1234567',
            'latitude' => '16.9876543',
            'accuracy' => '12.34',
            'captured_at' => $capturedAt,
            'address' => 'Customer address',
            'contact_phone' => '09922345678',
        ];

        $response = $this->withToken($token)
            ->postJson('/api/installation-application/create', $applicationData)
            ->assertCreated()
            ->assertJsonPath('data.accuracy', '12.34');

        $application = InstallationApplication::query()->findOrFail($response->json('data.id'));
        $this->assertEquals('12.34', $application->accuracy);
        $this->assertNotNull($application->captured_at);
        $this->assertTrue($application->captured_at->equalTo(\Illuminate\Support\Carbon::parse($capturedAt)));

        $this->withToken($token)
            ->postJson('/api/installation-application/create', [...$applicationData, 'longitude' => '96.12345678'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);
    }

    public function test_customer_can_create_update_cancel_and_delete_a_relocation_request(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create([
            'broadband_account_number' => 'CG62345678',
            'service_type' => 'CG Router',
        ]);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'broadband_account_number' => $user->broadband_account_number,
            'contact_name' => 'Test Customer',
            'current_address' => 'Current address',
            'new_address' => 'New address',
            'latitude' => 16.8661123,
            'longitude' => 96.1951123,
            'accuracy' => 12.5,
            'location_source' => 'custom',
            'location_description' => 'Near the market gate',
            'preferred_date' => now()->addDays(5)->toDateString(),
            'contact_phone' => '95922345678',
            'details' => 'Please call before the relocation.',
            'image' => UploadedFile::fake()->image('relocation.jpg'),
        ];

        $response = $this->withToken($token)
            ->post('/api/relocation-requests/create', $requestData, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.service_type', 'CG Router')
            ->assertJsonPath('data.broadband_account_number', $user->broadband_account_number)
            ->assertJsonPath('data.contact_name', 'Test Customer')
            ->assertJsonPath('data.contact_phone', '95922345678')
            ->assertJsonPath('data.location_source', 'custom')
            ->assertJsonPath('data.location_description', 'Near the market gate')
            ->assertJsonPath('data.status', 'under_review');
        $this->assertEqualsWithDelta(16.8661123, (float) $response->json('data.latitude'), 0.0000001);
        $this->assertEqualsWithDelta(96.1951123, (float) $response->json('data.longitude'), 0.0000001);
        Http::assertSentCount(1);
        $relocationRequest = RelocationRequest::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($relocationRequest->image_url);
        $this->assertTrue(Storage::disk('public')->exists($relocationRequest->image_url));
        $this->assertSame(
            StoresPublicImage::url($relocationRequest->image_url),
            $response->json('data.image_url'),
        );
        $this->assertDatabaseHas('relocation_requests', [
            'id' => $relocationRequest->id,
            'service_type' => 'CG Router',
        ]);

        $this->withToken($token)->getJson('/api/relocation-requests')->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->put(
                '/api/relocation-requests/' . $relocationRequest->id,
                [
                    ...$requestData,
                    'new_address' => 'Updated new address',
                    'details' => 'Updated relocation details.',
                    'image' => UploadedFile::fake()->image('relocation-updated.jpg'),
                ],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->assertJsonPath('data.new_address', 'Updated new address')
            ->assertJsonPath('data.details', 'Updated relocation details.');
        $relocationRequest->refresh();
        $this->assertTrue(Storage::disk('public')->exists($relocationRequest->image_url));
        Http::assertSentCount(2);
        Http::assertSent(fn($request) => str_contains($request['text'], '🔄 RELOCATION REQUEST UPDATED'));

        $this->withToken($token)
            ->patchJson('/api/relocation-requests/' . $relocationRequest->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        Http::assertSentCount(3);
        Http::assertSent(fn($request) => str_contains($request['text'], '🚫 RELOCATION REQUEST CANCELLED'));

        $this->withToken($token)
            ->deleteJson('/api/relocation-requests/' . $relocationRequest->id)
            ->assertNoContent();

        $this->assertSoftDeleted('relocation_requests', ['id' => $relocationRequest->id]);
    }

    public function test_customer_can_create_update_cancel_and_delete_a_failure_report(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create([
            'broadband_account_number' => 'CG12345678',
            'service_type' => 'CG Router',
        ]);
        $token = $user->createToken('service-requests')->plainTextToken;
        $createData = [
            'broadband_account_number' => $user->broadband_account_number,
            'failure_type' => FailureType::NoInternet->value,
            'description' => 'The connection has been unavailable since this morning.',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
            'photos' => [
                UploadedFile::fake()->image('router-1.jpg'),
                UploadedFile::fake()->image('router-2.jpg'),
                UploadedFile::fake()->image('router-3.jpg'),
            ],
        ];

        $response = $this->withToken($token)
            ->post('/api/failure-reports/create', $createData, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('code', 'MSG-REQ-002')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.service_type', 'CG Router')
            ->assertJsonPath('data.broadband_account_number', $user->broadband_account_number)
            ->assertJsonPath('data.ticket_number', 'FLR' . now()->format('md') . '0001')
            ->assertJsonPath('data.failure_type', FailureType::NoInternet->value)
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonCount(3, 'data.photos');

        Http::assertSentCount(1);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '🛠️ NEW FAILURE REPORT') &&
                str_contains($request['text'], $user->name) &&
                str_contains($request['text'], 'The connection has been unavailable since this morning.'),
        );

        $failureReport = FailureReport::query()->findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('failure_reports', [
            'id' => $failureReport->id,
            'service_type' => 'CG Router',
        ]);
        $this->assertDatabaseCount('failure_photos', 3);

        $this->withToken($token)->getJson('/api/failure-reports')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)
            ->getJson('/api/failure-reports/' . $failureReport->id)
            ->assertOk()
            ->assertJsonPath('data.id', $failureReport->id);

        $this->withToken($token)
            ->putJson('/api/failure-reports/' . $failureReport->id, [
                ...$createData,
                'photos' => null,
                'failure_type' => 'slow_internet',
                'description' => 'The connection is slow.',
            ])
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-003')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.failure_type', 'slow_internet')
            ->assertJsonPath('data.description', 'The connection is slow.');

        Http::assertSentCount(2);
        Http::assertSent(fn($request) => str_contains($request['text'], '🔄 FAILURE REPORT UPDATED'));

        $photos = $failureReport->photos()->get();
        $photoPaths = $photos->pluck('image_url')->all();

        $this->withToken($token)
            ->patchJson('/api/failure-reports/' . $failureReport->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-001')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonCount(3, 'data.photos');

        Http::assertSentCount(3);
        Http::assertSent(fn($request) => str_contains($request['text'], '🚫 FAILURE REPORT CANCELLED'));

        $this->withToken($token)
            ->patchJson('/api/failure-reports/' . $failureReport->id . '/cancel')
            ->assertConflict();
        Http::assertSentCount(3);

        foreach ($photoPaths as $photoPath) {
            $this->assertTrue(Storage::disk('public')->exists($photoPath));
        }
        foreach ($photos as $photo) {
            $this->assertDatabaseHas('failure_photos', [
                'id' => $photo->id,
                'image_url' => $photo->image_url,
            ]);
        }

        $this->withToken($token)
            ->deleteJson('/api/failure-reports/' . $failureReport->id)
            ->assertNoContent();

        $this->assertSoftDeleted('failure_reports', ['id' => $failureReport->id]);
    }

    public function test_customer_can_create_a_failure_report_without_photos(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/failure-reports/create', [
                'broadband_account_number' => $user->broadband_account_number,
                'failure_type' => FailureType::NoInternet->value,
                'description' => 'The connection has been unavailable since this morning.',
                'contact_name' => 'Test Customer',
                'contact_phone' => '95922345678',
                'photos' => null,
            ])
            ->assertCreated()
            ->assertJsonCount(0, 'data.photos');

        $this->assertDatabaseCount('failure_photos', 0);
    }

    public function test_failure_report_type_must_match_an_active_failure_type_code(): void
    {
        Http::fake();

        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'broadband_account_number' => $user->broadband_account_number,
            'description' => 'The connection is slow.',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
            'photos' => null,
        ];

        $this->withToken($token)
            ->postJson('/api/failure-reports/create', [...$requestData, 'failure_type' => 'slow_speed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('failure_type');

        $response = $this->withToken($token)
            ->postJson('/api/failure-reports/create', [...$requestData, 'failure_type' => 'slow_internet'])
            ->assertCreated();

        $this->withToken($token)
            ->putJson('/api/failure-reports/' . $response->json('data.id'), [
                ...$requestData,
                'failure_type' => 'slow_speed',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('failure_type');
    }

    public function test_failure_report_contact_name_is_limited_to_30_characters(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'broadband_account_number' => $user->broadband_account_number,
            'failure_type' => FailureType::NoInternet->value,
            'description' => 'The connection has been unavailable since this morning.',
            'contact_name' => str_repeat('x', 31),
            'contact_phone' => '95922345678',
            'photos' => null,
        ];

        $this->withToken($token)
            ->postJson('/api/failure-reports/create', $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');

        $response = $this->withToken($token)
            ->postJson('/api/failure-reports/create', [...$requestData, 'contact_name' => 'Test Customer'])
            ->assertCreated();
        $failureReport = FailureReport::query()->findOrFail($response->json('data.id'));

        $this->withToken($token)
            ->putJson('/api/failure-reports/' . $failureReport->id, $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');
    }

    public function test_updating_failure_report_photos_removes_unsubmitted_photos(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $createData = [
            'broadband_account_number' => $user->broadband_account_number,
            'failure_type' => FailureType::NoInternet->value,
            'description' => 'The connection has been unavailable since this morning.',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
            'photos' => [
                UploadedFile::fake()->image('router-1.jpg'),
                UploadedFile::fake()->image('router-2.jpg'),
                UploadedFile::fake()->image('router-3.jpg'),
            ],
        ];

        $response = $this->withToken($token)
            ->post('/api/failure-reports/create', $createData, ['Accept' => 'application/json'])
            ->assertCreated();

        $failureReport = FailureReport::query()->findOrFail($response->json('data.id'));
        $photos = $failureReport->photos()->get();
        $photoPaths = $photos->pluck('image_url')->all();

        $this->withToken($token)
            ->post(
                '/api/failure-reports/' . $failureReport->id,
                [
                    '_method' => 'PUT',
                    ...$createData,
                    'photos' => [UploadedFile::fake()->image('replacement.jpg')],
                ],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->assertJsonCount(1, 'data.photos');

        foreach ($photos->slice(1) as $photo) {
            $this->assertSoftDeleted('failure_photos', ['id' => $photo->id]);
        }
        foreach ($photoPaths as $photoPath) {
            $this->assertFalse(Storage::disk('public')->exists($photoPath));
        }
        $this->assertDatabaseCount('failure_photos', 3);
        $this->assertCount(1, $failureReport->photos()->get());
    }

    public function test_customer_must_submit_at_least_one_photo_when_photos_are_provided(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'broadband_account_number' => $user->broadband_account_number,
            'failure_type' => FailureType::NoInternet->value,
            'description' => 'The connection has been unavailable since this morning.',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/failure-reports/create', [...$requestData, 'photos' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photos');

        $this->withToken($token)
            ->post(
                '/api/failure-reports/create',
                [...$requestData, 'photos' => [UploadedFile::fake()->image('router.jpg')]],
                ['Accept' => 'application/json'],
            )
            ->assertCreated()
            ->assertJsonCount(1, 'data.photos');

        $this->assertDatabaseCount('failure_photos', 1);
    }

    public function test_customer_can_create_update_and_delete_a_change_plan_request(): void
    {
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create(['broadband_account_number' => 'CG22345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $currentPackage = Package::factory()->create();
        $newPackage = Package::factory()->create();
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'service_type' => 'CG',
            'current_package_detail' => $currentPackage->changePlanDetail(),
            'new_package_detail' => $newPackage->changePlanDetail(),
            'preferred_date' => now()->addDays(3)->toDateString(),
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
            'note' => 'Please change my package.',
        ];

        $response = $this->withToken($token)
            ->postJson('/api/change-plan-requests/create', $requestData)
            ->assertCreated()
            ->assertJsonPath('code', 'MSG-REQ-002')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonPath('data.service_type', 'CG Router');
        $this->assertDatabaseHas('change_plan_requests', [
            'id' => $response->json('data.id'),
            'service_type' => 'CG Router',
        ]);
        Http::assertSentCount(1);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '📦 NEW CHANGE PLAN REQUEST') &&
                str_contains($request['text'], $user->name) &&
                str_contains($request['text'], '• Service Type: CG Router') &&
                str_contains(
                    $request['text'],
                    '• Current Package: ' . $requestData['current_package_detail']['network_name']['en'],
                ) &&
                str_contains(
                    $request['text'],
                    '• Current Speed: ' . $requestData['current_package_detail']['speed']['mbps'] . ' Mbps',
                ) &&
                str_contains($request['text'], '• Current Price: ' . $requestData['current_package_detail']['price']) &&
                str_contains(
                    $request['text'],
                    '• Current Billing Period: ' . $requestData['current_package_detail']['term']['months'] . ' months',
                ) &&
                str_contains(
                    $request['text'],
                    '• New Package: ' . $requestData['new_package_detail']['network_name']['en'],
                ) &&
                str_contains(
                    $request['text'],
                    '• New Speed: ' . $requestData['new_package_detail']['speed']['mbps'] . ' Mbps',
                ) &&
                str_contains($request['text'], '• New Price: ' . $requestData['new_package_detail']['price']) &&
                str_contains(
                    $request['text'],
                    '• New Billing Period: ' . $requestData['new_package_detail']['term']['months'] . ' months',
                ) &&
                str_contains($request['text'], 'Please change my package.'),
        );

        $this->assertNotEmpty($response->json('data.ticket_number'));
        $this->assertStringStartsWith('CPL', (string) $response->json('data.ticket_number'));
        $changePlanRequest = ChangePlanRequest::query()->findOrFail($response->json('data.id'));

        $this->withToken($token)->getJson('/api/change-plan-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)
            ->getJson('/api/change-plan-requests/' . $changePlanRequest->id)
            ->assertOk()
            ->assertJsonPath('data.id', $changePlanRequest->id);

        $this->withToken($token)
            ->putJson('/api/change-plan-requests/' . $changePlanRequest->id, [
                ...$requestData,
                'new_package_detail' => Package::factory()->create()->changePlanDetail(),
                'note' => 'Please apply the updated package.',
            ])
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-003')
            ->assertJsonPath('data.service_type', 'CG Router')
            ->assertJsonPath('data.note', 'Please apply the updated package.');

        Http::assertSentCount(2);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '🔄 CHANGE PLAN REQUEST UPDATED') &&
                str_contains($request['text'], 'Please apply the updated package.'),
        );

        $this->withToken($token)
            ->deleteJson('/api/change-plan-requests/' . $changePlanRequest->id)
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-001');

        $this->assertSoftDeleted('change_plan_requests', ['id' => $changePlanRequest->id]);
    }

    public function test_change_plan_request_contact_name_is_limited_to_30_characters(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG22345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $currentPackage = Package::factory()->create();
        $newPackage = Package::factory()->create();
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'service_type' => 'CG',
            'current_package_detail' => $currentPackage->changePlanDetail(),
            'new_package_detail' => $newPackage->changePlanDetail(),
            'preferred_date' => now()->addDays(3)->toDateString(),
            'contact_name' => str_repeat('x', 31),
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/change-plan-requests/create', $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');

        $response = $this->withToken($token)
            ->postJson('/api/change-plan-requests/create', [...$requestData, 'contact_name' => 'Test Customer'])
            ->assertCreated();
        $changePlanRequest = ChangePlanRequest::query()->findOrFail($response->json('data.id'));

        $this->withToken($token)
            ->putJson('/api/change-plan-requests/' . $changePlanRequest->id, $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');
    }

    public function test_cancelling_a_change_plan_request_sends_telegram_notification(): void
    {
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $changePlanRequest = ChangePlanRequest::factory()->create(['status' => 'under_review']);
        $token = $changePlanRequest->user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/change-plan-requests/' . $changePlanRequest->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        Http::assertSentCount(1);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '🚫 CHANGE PLAN REQUEST CANCELLED') &&
                str_contains($request['text'], $changePlanRequest->ticket_number),
        );
    }

    public function test_customer_can_create_update_and_delete_a_change_password_request(): void
    {
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create([
            'broadband_account_number' => 'CG32345678',
            'service_type' => 'CG Router',
        ]);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'new_wifi_name' => 'UpdatedWifi',
            'new_password' => 'updated-secret',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
        ];

        $response = $this->withToken($token)
            ->postJson('/api/change-password-requests/create', $requestData)
            ->assertCreated()
            ->assertJsonPath('code', 'MSG-REQ-002')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.service_type', 'CG Router')
            ->assertJsonPath('data.ticket_number', 'CWP' . now()->format('md') . '0001')
            ->assertJsonPath('data.status', 'under_review');

        Http::assertSentCount(1);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '🔐 NEW WI-FI PASSWORD REQUEST') &&
                str_contains($request['text'], $user->name) &&
                str_contains($request['text'], 'Requested (hidden)') &&
                !str_contains($request['text'], 'updated-secret'),
        );

        $changePasswordRequest = ChangePasswordRequest::query()->findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('change_password_requests', [
            'id' => $changePasswordRequest->id,
            'service_type' => 'CG Router',
        ]);

        $this->withToken($token)->getJson('/api/change-password-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)
            ->getJson('/api/change-password-requests/' . $changePasswordRequest->id)
            ->assertOk()
            ->assertJsonPath('data.id', $changePasswordRequest->id)
            ->assertJsonPath('data.ticket_number', $changePasswordRequest->ticket_number);

        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'new_wifi_name' => 'NewWifi',
                'new_password' => null,
                'status' => 'under_review',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);
        $this->assertSame('updated-secret', $changePasswordRequest->refresh()->new_password);

        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'new_wifi_name' => 'NewWifi',
                'new_password' => 'another-secret',
                'status' => 'approved',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->assertSame('under_review', $changePasswordRequest->refresh()->status->value);

        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'new_wifi_name' => 'NewWifi',
                'new_password' => 'another-secret',
                'status' => 'under_review',
            ])
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-003')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.new_wifi_name', 'NewWifi')
            ->assertJsonPath('data.status', 'under_review');

        Http::assertSentCount(2);
        Http::assertSent(
            fn($request) => str_contains($request['text'], '🔄 WI-FI PASSWORD REQUEST UPDATED') &&
                str_contains($request['text'], 'NewWifi') &&
                !str_contains($request['text'], 'another-secret'),
        );

        $this->withToken($token)
            ->patchJson('/api/change-password-requests/' . $changePasswordRequest->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('code', 'MSG-REQ-001')
            ->assertJsonPath('level', 'success')
            ->assertJsonPath('data.status', 'cancelled');

        Http::assertSentCount(3);
        Http::assertSent(fn($request) => str_contains($request['text'], '🚫 WI-FI PASSWORD REQUEST CANCELLED'));

        $this->withToken($token)
            ->patchJson('/api/change-password-requests/' . $changePasswordRequest->id . '/cancel')
            ->assertConflict();
        Http::assertSentCount(3);

        $this->withToken($token)
            ->deleteJson('/api/change-password-requests/' . $changePasswordRequest->id)
            ->assertNoContent();

        $this->assertSoftDeleted('change_password_requests', ['id' => $changePasswordRequest->id]);
    }

    public function test_change_password_requests_reject_passwords_over_30_characters(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG32345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'new_wifi_name' => 'UpdatedWifi',
            'new_password' => str_repeat('x', 31),
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/change-password-requests/create', $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('new_password');

        $response = $this->withToken($token)
            ->postJson('/api/change-password-requests/create', [...$requestData, 'new_password' => str_repeat('x', 30)])
            ->assertCreated();
        $changePasswordRequest = ChangePasswordRequest::query()->findOrFail($response->json('data.id'));

        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'new_password' => str_repeat('x', 31),
                'status' => 'under_review',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('new_password');

        $this->assertSame(str_repeat('x', 30), $changePasswordRequest->refresh()->new_password);
    }

    public function test_change_password_requests_reject_contact_names_over_30_characters(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG32345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'new_wifi_name' => 'UpdatedWifi',
            'new_password' => 'updated-secret',
            'contact_name' => str_repeat('x', 31),
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/change-password-requests/create', $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');

        $response = $this->withToken($token)
            ->postJson('/api/change-password-requests/create', [...$requestData, 'contact_name' => 'Test Customer'])
            ->assertCreated();
        $changePasswordRequest = ChangePasswordRequest::query()->findOrFail($response->json('data.id'));

        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'status' => 'under_review',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_name');
    }

    public function test_change_password_requests_reject_unsupported_contact_phone_numbers(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG32345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'new_wifi_name' => 'UpdatedWifi',
            'new_password' => 'updated-secret',
            'contact_name' => 'Test Customer',
            'contact_phone' => '12345',
        ];

        $this->withToken($token)
            ->postJson('/api/change-password-requests/create', $requestData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_phone');

        $changePasswordRequest = ChangePasswordRequest::factory()->create([
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
        ]);
        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'contact_phone' => '12345',
                'status' => 'under_review',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_phone');
    }

    public function test_ftth_customers_can_create_and_update_change_password_requests(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'FTTH12345678']);
        $token = $user->createToken('service-requests')->plainTextToken;
        $requestData = [
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
            'new_wifi_name' => 'UpdatedWifi',
            'new_password' => 'updated-secret',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/change-password-requests/create', $requestData)
            ->assertCreated()
            ->assertJsonPath('data.broadband_account_number', $user->broadband_account_number);
        $this->assertDatabaseCount('change_password_requests', 1);

        $changePasswordRequest = ChangePasswordRequest::factory()->create([
            'user_id' => $user->id,
            'broadband_account_number' => $user->broadband_account_number,
        ]);
        $this->withToken($token)
            ->putJson('/api/change-password-requests/' . $changePasswordRequest->id, [
                ...$requestData,
                'status' => 'under_review',
            ])
            ->assertOk()
            ->assertJsonPath('data.broadband_account_number', $user->broadband_account_number)
            ->assertJsonPath('data.status', 'under_review');
        $this->assertSame('under_review', $changePasswordRequest->refresh()->status->value);
    }

    public function test_customers_cannot_view_another_users_service_requests(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG42345678']);
        $otherUser = User::factory()->create(['broadband_account_number' => 'CG52345678']);
        $token = $user->createToken('service-requests')->plainTextToken;

        $failureReport = FailureReport::factory()->create([
            'user_id' => $otherUser->id,
            'broadband_account_number' => $otherUser->broadband_account_number,
            'admin_id' => null,
        ]);
        $changePlanRequest = ChangePlanRequest::factory()->create([
            'user_id' => $otherUser->id,
            'broadband_account_number' => $otherUser->broadband_account_number,
            'admin_id' => null,
        ]);
        $changePasswordRequest = ChangePasswordRequest::factory()->create([
            'user_id' => $otherUser->id,
            'broadband_account_number' => $otherUser->broadband_account_number,
            'admin_id' => null,
        ]);
        $relocationRequest = RelocationRequest::factory()->create([
            'user_id' => $otherUser->id,
            'broadband_account_number' => $otherUser->broadband_account_number,
            'admin_id' => null,
        ]);
        $broadbandApplication = InstallationApplication::factory()->create([
            'user_id' => $otherUser->id,
            'admin_id' => null,
        ]);

        $this->withToken($token)
            ->getJson('/api/failure-reports/' . $failureReport->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'MSG-SYS-003')
            ->assertJsonPath('level', 'error');
        $this->withToken($token)
            ->getJson('/api/change-plan-requests/' . $changePlanRequest->id)
            ->assertForbidden();
        $this->withToken($token)
            ->getJson('/api/change-password-requests/' . $changePasswordRequest->id)
            ->assertForbidden();
        $this->withToken($token)
            ->putJson('/api/relocation-requests/' . $relocationRequest->id, [
                'broadband_account_number' => $user->broadband_account_number,
                'contact_name' => 'Test Customer',
                'current_address' => 'Current address',
                'new_address' => 'Updated address',
                'preferred_date' => now()->addDays(5)->toDateString(),
                'contact_phone' => '95922345678',
            ])
            ->assertForbidden();
        $this->withToken($token)
            ->getJson('/api/installation-application/' . $broadbandApplication->id)
            ->assertForbidden();
    }

    public function test_installation_update_ignores_photo_metadata_and_keeps_the_stored_photos(): void
    {
        Storage::fake('public');
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $packageDetail = [
            'product_id' => '249',
            'product_name' => '100M office',
            'product_line' => 'FTTH',
            'product_speed' => '100M',
            'product_price' => 2000,
            'installation_fee' => 500,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
        ];
        $created = $this->withToken($token)
            ->post(
                '/api/installation-application/create',
                [
                    'contact_name' => 'Test Customer',
                    'service_type' => 'FTTH',
                    'package_detail' => $packageDetail,
                    'address' => 'Customer address',
                    'contact_phone' => '95922345678',
                    'latitude' => 16.8661,
                    'longitude' => 96.1951,
                    'note' => 'Please install soon.',
                ],
                ['Accept' => 'application/json'],
            )
            ->assertCreated();

        $this->withToken($token)
            ->putJson('/api/installation-application/' . $created->json('data.id'), [
                'contact_name' => 'Edited Without New Photos',
                'service_type' => 'FTTH',
                'package_detail' => $packageDetail,
                'address' => 'Customer address',
                'contact_phone' => '95922345678',
                'latitude' => 16.8661,
                'longitude' => 96.1951,
                'note' => 'Please install soon.',
                'status' => 'under_review',
                'photos' => [
                    ['image_url' => 'https://example.test/front.jpg'],
                    ['image_url' => 'https://example.test/back.jpg'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.contact_name', 'Edited Without New Photos')
            ->assertJsonMissingPath('data.photos');
    }

    public function test_installation_application_rejects_an_unsupported_phone(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $this->withToken($token)
            ->postJson('/api/installation-application/create', [
                'contact_name' => 'Test Customer',
                'service_type' => 'FTTH',
                'package_detail' => [
                    'product_id' => '249',
                    'product_name' => '100M office',
                    'product_price' => 2000,
                    'installation_fee' => 500,
                    'month_cycle' => 1,
                ],
                'address' => 'Customer address',
                'contact_phone' => 'abc',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_phone');

        $this->assertDatabaseCount('installation_applications', 0);
    }

    public function test_installation_application_allows_missing_latitude_and_longitude(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $payload = [
            'contact_name' => 'Test Customer',
            'service_type' => 'FTTH',
            'package_detail' => [
                'product_id' => '249',
                'product_name' => '100M office',
                'product_price' => 2000,
                'installation_fee' => 500,
                'month_cycle' => 1,
            ],
            'address' => 'Customer address',
            'contact_phone' => '95922345678',
        ];

        $this->withToken($token)
            ->postJson('/api/installation-application/create', $payload)
            ->assertCreated()
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);

        $this->assertDatabaseCount('installation_applications', 1);
    }

    public function test_installation_application_requires_longitude_when_latitude_is_present(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('service-requests')->plainTextToken;
        $payload = [
            'contact_name' => 'Test Customer',
            'service_type' => 'FTTH',
            'package_detail' => [
                'product_id' => '249',
                'product_name' => '100M office',
                'product_price' => 2000,
                'installation_fee' => 500,
                'month_cycle' => 1,
            ],
            'address' => 'Customer address',
            'contact_phone' => '95922345678',
            'latitude' => 16.8661,
        ];

        $this->withToken($token)
            ->postJson('/api/installation-application/create', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->assertDatabaseCount('installation_applications', 0);
    }

    public function test_failure_report_create_rejects_an_approved_status(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['broadband_account_number' => 'CG62345679']);
        $token = $user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->post(
                '/api/failure-reports/create',
                [
                    'broadband_account_number' => $user->broadband_account_number,
                    'failure_type' => FailureType::NoInternet->value,
                    'description' => 'The connection has been unavailable since this morning.',
                    'contact_name' => 'Test Customer',
                    'contact_phone' => '95922345678',
                    'status' => 'approved',
                    'photos' => [
                        UploadedFile::fake()->image('router-1.jpg'),
                        UploadedFile::fake()->image('router-2.jpg'),
                        UploadedFile::fake()->image('router-3.jpg'),
                    ],
                ],
                ['Accept' => 'application/json'],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseCount('failure_reports', 0);
    }

    public function test_change_password_rejects_a_wifi_name_longer_than_the_column(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG72345678']);
        $token = $user->createToken('service-requests')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/change-password-requests/create', [
                'user_id' => $user->id,
                'broadband_account_number' => $user->broadband_account_number,
                'new_wifi_name' => str_repeat('a', 256),
                'contact_name' => 'Test Customer',
                'contact_phone' => '95922345678',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('new_wifi_name');

        $this->assertDatabaseCount('change_password_requests', 0);
    }
}
