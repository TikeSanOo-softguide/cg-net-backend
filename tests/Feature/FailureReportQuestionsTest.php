<?php

namespace Tests\Feature;

use App\Enums\FailureType;
use App\Models\Admin;
use App\Models\FailureReport;
use App\Models\FailureReportQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FailureReportQuestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_questions_and_reorder_only_within_their_group(): void
    {
        $admin = Admin::factory()->create();
        $admin->givePermissionTo([
            Permission::findOrCreate('service-requests.menu', 'web'),
            Permission::findOrCreate('service-requests.create', 'web'),
            Permission::findOrCreate('service-requests.update', 'web'),
            Permission::findOrCreate('service-requests.delete', 'web'),
        ]);
        $this->actingAs($admin, 'web');

        $first = $this->postJson('/service-requests/failure-questions', [
            'failure_type' => null,
            'question_en' => 'Router lights?',
            'question_my' => 'Router မီးများလင်းပါသလား?',
            'question_zh' => '路由器指示灯亮吗？',
            'field_type' => 'text',
            'is_required' => true,
            'is_active' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.sort_order', 0)
            ->json('data.id');

        $second = $this->postJson('/service-requests/failure-questions', [
            'failure_type' => null,
            'question_en' => 'Power connected?',
            'question_my' => 'ပါဝါချိတ်ထားပါသလား?',
            'question_zh' => '已连接电源吗？',
            'field_type' => 'select',
            'options' => [['en' => 'Yes', 'my' => 'ရှိ', 'zh' => '是'], ['en' => 'No', 'my' => 'မရှိ', 'zh' => '否']],
        ])
            ->assertCreated()
            ->assertJsonPath('data.sort_order', 1)
            ->json('data.id');

        $this->postJson('/service-requests/failure-questions', [
            'failure_type' => null,
            'question_en' => 'Unsupported answer',
            'question_my' => 'မပံ့ပိုးထားသော အဖြေ',
            'question_zh' => '不支持的答案',
            'field_type' => 'radio',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('field_type');

        $this->postJson('/service-requests/failure-questions', [
            'failure_type' => null,
            'question_en' => 'Unsupported long text',
            'question_my' => 'မပံ့ပိုးထားသော စာရှည်',
            'question_zh' => '不支持的长文本',
            'field_type' => 'textarea',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('field_type');

        $this->postJson('/service-requests/failure-questions', [
            'failure_type' => null,
            'question_en' => 'Invalid sort order',
            'question_my' => 'အစီအစဉ်နံပါတ် မှားနေသည်',
            'question_zh' => '排序无效',
            'field_type' => 'text',
            'sort_order' => -1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_order');

        $specific = FailureReportQuestion::query()->create([
            'failure_type' => FailureType::NoInternet->value,
            'question_en' => 'Specific question',
            'question_my' => 'သီးခြားမေးခွန်း',
            'question_zh' => '特定问题',
        ]);

        $this->getJson('/service-requests/failure-questions?failure_type=global')
            ->assertOk()
            ->assertJsonPath('filters.failure_type', 'global')
            ->assertJsonPath('total_count', 3)
            ->assertJsonPath('global_count', 2)
            ->assertJsonCount(2, 'questions.data');

        $this->getJson('/service-requests/failure-questions?failure_type=global&sort=question&direction=asc')
            ->assertOk()
            ->assertJsonPath('filters.sort', 'question')
            ->assertJsonPath('filters.direction', 'asc')
            ->assertJsonPath('questions.data.0.id', $second);

        $this->getJson('/service-requests/failure-questions?sort=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort');

        $this->patchJson("/service-requests/failure-questions/{$first}/toggle-active")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->postJson('/service-requests/failure-questions/reorder', [
            'failure_type' => 'global',
            'orders' => [['id' => $first, 'sort_order' => 1], ['id' => $second, 'sort_order' => 0]],
        ])->assertOk();
        $this->assertSame(1, FailureReportQuestion::query()->findOrFail($first)->sort_order);
        $this->assertSame(0, FailureReportQuestion::query()->findOrFail($second)->sort_order);

        $this->postJson('/service-requests/failure-questions/reorder', [
            'failure_type' => 'global',
            'orders' => [['id' => $first, 'sort_order' => 0], ['id' => $specific->id, 'sort_order' => 1]],
        ])->assertUnprocessable();
        $this->assertSame(1, FailureReportQuestion::query()->findOrFail($first)->sort_order);

        $this->deleteJson("/service-requests/failure-questions/{$first}")->assertOk();
        $this->assertSoftDeleted('failure_report_questions', ['id' => $first]);
    }

    public function test_admin_can_filter_questions_by_creation_date_range(): void
    {
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('service-requests.menu', 'web'));
        $this->actingAs($admin, 'web');

        foreach (
            ['2024-12-31 23:59:59', '2025-01-01 00:00:00', '2025-01-31 23:59:59', '2025-02-01 00:00:00']
            as $createdAt
        ) {
            $question = $this->question();
            $question->created_at = $createdAt;
            $question->save();
        }

        $this->getJson('/service-requests/failure-questions?from=2025-01-01&to=2025-01-31')
            ->assertOk()
            ->assertJsonPath('filters.from', '2025-01-01')
            ->assertJsonPath('filters.to', '2025-01-31')
            ->assertJsonCount(2, 'questions.data');

        $this->getJson('/service-requests/failure-questions?from=2025-02-01&to=2025-01-31')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_mobile_receives_active_global_and_matching_questions_only(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $global = $this->question(['sort_order' => 1]);
        $matching = $this->question([
            'failure_type' => FailureType::NoInternet->value,
            'sort_order' => 0,
        ]);
        $this->question([
            'failure_type' => FailureType::Slow->value,
            'sort_order' => 0,
        ]);
        $this->question(['is_active' => false]);
        $deleted = $this->question();
        $deleted->delete();

        $this->withToken($token)
            ->getJson('/api/failure-reports/questions?failure_type=' . FailureType::NoInternet->value)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.1.id', $global->id)
            ->assertJsonPath('data.1.failure_type', null)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'failure_type',
                        'question_en',
                        'question_my',
                        'question_zh',
                        'field_type',
                        'options',
                        'is_required',
                        'sort_order',
                    ],
                ],
            ]);

        $this->withToken($token)
            ->getJson('/api/failure-reports/questions?failure_type=slow_speed')
            ->assertUnprocessable();
    }

    public function test_customer_dropdown_answers_are_saved_in_all_supported_languages(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('test')->plainTextToken;
        $option = [
            'en' => 'Yes, already restarted',
            'my' => 'စက်ပိတ်ပြီး ပြန်ဖွင့်ပြီးပါပြီ',
            'zh' => '是，已经重启',
        ];
        $question = $this->question([
            'question_en' => 'Have you tried restarting your Wi-Fi router?',
            'question_my' => 'Wi-Fi Router ကို ပြန်စဖွင့်ကြည့်ပြီးပါပြီလား။',
            'question_zh' => '您是否尝试重新启动 Wi-Fi 路由器？',
            'field_type' => 'select',
            'options' => [$option],
            'is_required' => true,
        ]);

        $this->withToken($token)
            ->postJson('/api/failure-reports/create', [
                'broadband_account_number' => $user->broadband_account_number,
                'failure_type' => FailureType::NoInternet->value,
                'description' => 'Wi-Fi is unavailable',
                'contact_name' => 'Test Customer',
                'contact_phone' => '95922345678',
                'custom_answers' => [['question_id' => $question->id, 'answer' => [$option['en']]]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.custom_answers.0.answer', [$option['en']])
            ->assertJsonPath('data.custom_answers.0.answer_en', [$option['en']])
            ->assertJsonPath('data.custom_answers.0.answer_my', [$option['my']])
            ->assertJsonPath('data.custom_answers.0.answer_zh', [$option['zh']]);
    }

    public function test_customer_can_submit_and_retrieve_historical_text_and_image_answers(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $token = $user->createToken('test')->plainTextToken;
        $textQuestion = $this->question([
            'question_en' => 'Describe the issue',
            'field_type' => 'textarea',
            'is_required' => true,
        ]);
        $imageQuestion = $this->question([
            'question_en' => 'Upload the router lights',
            'field_type' => 'image',
            'is_required' => true,
        ]);
        $radioQuestion = $this->question([
            'question_en' => 'Is the router powered?',
            'field_type' => 'radio',
            'options' => [['en' => 'Yes', 'my' => 'ရှိ', 'zh' => '是'], ['en' => 'No', 'my' => 'မရှိ', 'zh' => '否']],
            'is_required' => true,
        ]);
        $checkboxQuestion = $this->question([
            'question_en' => 'Which lights are off?',
            'field_type' => 'checkbox',
            'options' => [
                ['en' => 'Power', 'my' => 'ပါဝါ', 'zh' => '电源'],
                ['en' => 'Internet', 'my' => 'အင်တာနက်', 'zh' => '网络'],
            ],
        ]);

        $requestData = [
            'broadband_account_number' => $user->broadband_account_number,
            'failure_type' => FailureType::NoInternet->value,
            'description' => 'No internet connection',
            'contact_name' => 'Test Customer',
            'contact_phone' => '95922345678',
        ];
        $this->withToken($token)
            ->postJson('/api/failure-reports/create', [...$requestData, 'custom_answers' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('custom_answers');

        $response = $this->withToken($token)
            ->post(
                '/api/failure-reports/create',
                [
                    ...$requestData,
                    'custom_answers' => [
                        ['question_id' => $textQuestion->id, 'answer' => 'Router is not receiving power.'],
                        ['question_id' => $imageQuestion->id, 'answer' => UploadedFile::fake()->image('router.jpg')],
                        ['question_id' => $radioQuestion->id, 'answer' => 'No'],
                        ['question_id' => $checkboxQuestion->id, 'answer' => ['Power', 'Internet']],
                    ],
                ],
                ['Accept' => 'application/json'],
            )
            ->assertCreated()
            ->assertJsonPath('data.custom_answers.0.question_en', 'Describe the issue')
            ->assertJsonPath('data.custom_answers.0.answer', 'Router is not receiving power.')
            ->assertJsonPath('data.custom_answers.1.question_en', 'Upload the router lights')
            ->assertJsonPath('data.custom_answers.2.answer', 'No')
            ->assertJsonPath('data.custom_answers.3.answer.1', 'Internet');

        $failureReport = FailureReport::query()->findOrFail($response->json('data.id'));
        $storedImagePath = $failureReport->custom_answers[1]['answer'];
        $this->assertTrue(Storage::disk('public')->exists($storedImagePath));

        $this->withToken($token)
            ->putJson('/api/failure-reports/' . $failureReport->id, [
                ...$requestData,
                'custom_answers' => [
                    ['question_id' => $textQuestion->id, 'answer' => 'Power cable checked.'],
                    ['question_id' => $imageQuestion->id, 'answer' => $storedImagePath],
                    ['question_id' => $radioQuestion->id, 'answer' => 'No'],
                    ['question_id' => $checkboxQuestion->id, 'answer' => ['Power', 'Internet']],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.custom_answers.0.answer', 'Power cable checked.')
            ->assertJsonPath('data.custom_answers.1.answer', Storage::disk('public')->url($storedImagePath));

        $this->withToken($token)
            ->getJson('/api/failure-reports/' . $failureReport->id)
            ->assertOk()
            ->assertJsonPath('data.custom_answers.0.answer', 'Power cable checked.')
            ->assertJsonPath('data.custom_answers.1.answer', Storage::disk('public')->url($storedImagePath));
    }

    private function question(array $attributes = []): FailureReportQuestion
    {
        return FailureReportQuestion::query()->create(
            array_merge(
                [
                    'failure_type' => null,
                    'question_en' => 'Question',
                    'question_my' => 'မေးခွန်း',
                    'question_zh' => '问题',
                    'field_type' => 'text',
                    'options' => null,
                    'is_required' => false,
                    'sort_order' => 0,
                    'is_active' => true,
                ],
                $attributes,
            ),
        );
    }
}
