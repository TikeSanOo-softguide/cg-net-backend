<?php

namespace Database\Seeders;

use App\Models\FailureType;
use Illuminate\Database\Seeder;

class FailureTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code' => 'no_internet',
                'name_en' => 'No Internet',
                'name_my' => 'အင်တာနက် လုံးဝမရပါ',
                'name_zh' => '无法上网',
                'sort_order' => 1,
            ],
            [
                'code' => 'slow_internet',
                'name_en' => 'Slow Internet',
                'name_my' => 'အင်တာနက် နှေးကွေးနေပါသည်',
                'name_zh' => '网速慢',
                'sort_order' => 2,
            ],
            [
                'code' => 'unstable_connection',
                'name_en' => 'Unstable Connection',
                'name_my' => 'လိုင်းမငြိမ်ပါ',
                'name_zh' => '网络不稳定',
                'sort_order' => 3,
            ],
            [
                'code' => 'password_issue',
                'name_en' => 'Password Issue',
                'name_my' => 'Wi-Fi စကားဝှက် ပြဿနာ',
                'name_zh' => '密码问题',
                'sort_order' => 4,
            ],
            [
                'code' => 'equipment_failure',
                'name_en' => 'Equipment Failure',
                'name_my' => 'စက်ပစ္စည်း ချို့ယွင်းမှု',
                'name_zh' => '设备故障',
                'sort_order' => 5,
            ],
            [
                'code' => 'other',
                'name_en' => 'Other',
                'name_my' => 'အခြားအကြောင်းအရာ',
                'name_zh' => '其他问题',
                'sort_order' => 6,
            ],
        ];

        foreach ($types as $attributes) {
            $failureType = FailureType::withTrashed()->updateOrCreate(['code' => $attributes['code']], $attributes);

            if ($failureType->trashed()) {
                $failureType->restore();
            }
        }
    }
}
