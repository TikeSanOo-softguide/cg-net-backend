<?php

namespace Database\Seeders;

use App\Enums\NotificationTemplateType;
use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        echo "Notification template seeder started\n";

        foreach (
            [
                [
                    'type' => NotificationTemplateType::BillAlert,
                    'title_en' => 'Internet account expiring soon',
                    'title_my' => 'Internet အကောင့် သက်တမ်းကုန်ဆုံးပါတော့မည်',
                    'title_zh' => '互联网账户即将到期',
                    'description_en' => "Account {account_number} expires at {endtime}.\nRecharge to stay connected.",
                    'description_my' =>
                        "အကောင့် {account_number} သည် {endtime} တွင် သက်တမ်းကုန်ဆုံးပါတော့မည်။\nဆက်လက်အသုံးပြုရန် သက်တမ်းတိုးပါ။",
                    'description_zh' => "账户 {account_number} 将于 {endtime} 到期。\n请及时充值以保持连接。",
                ],
                [
                    'type' => NotificationTemplateType::FtthBillPaymentProcessing,
                    'title_en' => 'Recharge order processing',
                    'title_my' => 'ငွေဖြည့်အော်ဒါကို လုပ်ဆောင်နေပါသည်',
                    'title_zh' => '续费订单处理中',
                    'description_en' => 'Your {amount} recharge order for account {account_number} is being processed.',
                    'description_my' => 'အကောင့် {account_number} အတွက် {amount} ငွေဖြည့်အော်ဒါကို လုပ်ဆောင်နေပါသည်။',
                    'description_zh' => '账户 {account_number} 的 {amount} 续费订单正在处理中。',
                ],
                [
                    'type' => NotificationTemplateType::FtthBillPaymentCompleted,
                    'title_en' => 'Recharge order successful',
                    'title_my' => 'ငွေဖြည့်အော်ဒါ အောင်မြင်ပါသည်',
                    'title_zh' => '续费订单成功',
                    'description_en' => 'Your {amount} recharge order for account {account_number} was successful.',
                    'description_my' => 'အကောင့် {account_number} အတွက် {amount} ငွေဖြည့်အော်ဒါ အောင်မြင်ပါသည်။',
                    'description_zh' => '账户 {account_number} 的 {amount} 续费订单已成功。',
                ],
                [
                    'type' => NotificationTemplateType::FtthBillPaymentRefunded,
                    'title_en' => 'Recharge order failed',
                    'title_my' => 'ငွေဖြည့်အော်ဒါ မအောင်မြင်ပါ',
                    'title_zh' => '续费订单失败',
                    'description_en' => 'Your {amount} recharge order for account {account_number} could not be completed.',
                    'description_my' => 'အကောင့် {account_number} အတွက် {amount} ငွေဖြည့်အော်ဒါ မအောင်မြင်ပါ။',
                    'description_zh' => '账户 {account_number} 的 {amount} 续费订单未能完成。',
                ],
                [
                    'type' => NotificationTemplateType::PackageOrderProcessing,
                    'title_en' => 'Package purchase processing',
                    'title_my' => 'ပက်ကေ့ချ်ဝယ်ယူမှုကို လုပ်ဆောင်နေပါသည်',
                    'title_zh' => '套餐购买处理中',
                    'description_en' => 'Your purchase of {product_name} ({amount}) is being processed.',
                    'description_my' => '{product_name} ကို ({amount}) ဖြင့်ဝယ်ယူမှုကို လုပ်ဆောင်နေပါသည်။',
                    'description_zh' => '您购买的 {product_name}（{amount}）正在处理中。',
                ],
                [
                    'type' => NotificationTemplateType::PackageOrderCompleted,
                    'title_en' => 'Package purchase successful',
                    'title_my' => 'ပက်ကေ့ချ်ဝယ်ယူမှု အောင်မြင်ပါသည်',
                    'title_zh' => '套餐购买成功',
                    'description_en' => 'Your purchase of {product_name} ({amount}) was successful.',
                    'description_my' => '{product_name} ကို ({amount}) ဖြင့်ဝယ်ယူမှု အောင်မြင်ပါသည်။',
                    'description_zh' => '您购买的 {product_name}（{amount}）已成功。',
                ],
                [
                    'type' => NotificationTemplateType::PackageOrderRefunded,
                    'title_en' => 'Package purchase failed',
                    'title_my' => 'ပက်ကေ့ချ်ဝယ်ယူမှု မအောင်မြင်ပါ',
                    'title_zh' => '套餐购买失败',
                    'description_en' => 'Your purchase of {product_name} ({amount}) could not be completed.',
                    'description_my' => '{product_name} ကို ({amount}) ဖြင့်ဝယ်ယူမှု မအောင်မြင်ပါ။',
                    'description_zh' => '您购买的 {product_name}（{amount}）未能完成。',
                ],
                [
                    'type' => NotificationTemplateType::InstallationApplicationApproved,
                    'title_en' => 'Wifi installation request approved',
                    'title_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ အတည်ပြုပြီးပါပြီ',
                    'title_zh' => '宽带安装申请已批准',
                    'description_en' => 'Wifi installation request {ticket_number} has been approved.',
                    'description_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                    'description_zh' => '您的宽带安装申请 {ticket_number} 已批准。',
                ],
                [
                    'type' => NotificationTemplateType::InstallationApplicationCancelled,
                    'title_en' => 'Wifi installation request cancelled',
                    'title_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ ပယ်ဖျက်ပြီးပါပြီ',
                    'title_zh' => '宽带安装申请已取消',
                    'description_en' => 'Wifi installation request {ticket_number} has been cancelled.',
                    'description_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ {ticket_number} ကို ပယ်ဖျက်ပြီးပါပြီ။',
                    'description_zh' => '您的宽带安装申请 {ticket_number} 已取消。',
                ],
                [
                    'type' => NotificationTemplateType::FailureReportApproved,
                    'title_en' => 'Failure report approved',
                    'title_my' => 'တိုင်ကြားမှု အတည်ပြုပြီး',
                    'title_zh' => '故障申告已批准',
                    'description_en' => 'Failure report {ticket_number} has been approved.',
                    'description_my' => 'တိုင်ကြားမှု {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                    'description_zh' => '故障申告 {ticket_number} 已获批准。',
                ],
                [
                    'type' => NotificationTemplateType::RelocationApproved,
                    'title_en' => 'Relocation request approved',
                    'title_my' => 'ပြောင်းရွှေ့ရန် တောင်းဆိုမှု အတည်ပြုပြီး',
                    'title_zh' => '移机申请已批准',
                    'description_en' => 'Relocation request {ticket_number} has been approved.',
                    'description_my' => 'ပြောင်းရွှေ့ရန် တောင်းဆိုမှု {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                    'description_zh' => '移机申请 {ticket_number} 已获批准。',
                ],
                [
                    'type' => NotificationTemplateType::ChangePlanApproved,
                    'title_en' => 'Package change request approved',
                    'title_my' => 'ပက်ကေ့ချ်ပြောင်းရန် အတည်ပြုပြီး',
                    'title_zh' => '套餐变更已批准',
                    'description_en' => 'Change package request {ticket_number} has been approved.',
                    'description_my' => 'ပက်ကေ့ချ်ပြောင်းရန် တောင်းဆိုမှု {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                    'description_zh' => '套餐变更申请 {ticket_number} 已获批准。',
                ],
                [
                    'type' => NotificationTemplateType::ChangePasswordApproved,
                    'title_en' => 'Change WiFi password request approved',
                    'title_my' => 'ဝိုင်ဖိုင်လျှို့ဝှက်နံပါတ် ပြောင်းရန် အတည်ပြုပြီး',
                    'title_zh' => 'WiFi 密码申请已批准',
                    'description_en' => 'Change WiFi password request {ticket_number} has been approved.',
                    'description_my' =>
                        'ဝိုင်ဖိုင်လျှို့ဝှက်နံပါတ် ပြောင်းရန် တောင်းဆိုမှု {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                    'description_zh' => 'WiFi 密码申请 {ticket_number} 已获批准。',
                ],
            ]
            as $template
        ) {
            $type = $template['type'];
            unset($template['type']);

            NotificationTemplate::query()->firstOrCreate(['type' => $type->value], $template);
        }
    }
}
