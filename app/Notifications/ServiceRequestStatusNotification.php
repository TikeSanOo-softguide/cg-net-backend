<?php

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\NotificationTemplateType;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Support\FcmPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class ServiceRequestStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $type,
        public readonly int $requestId,
        public readonly string $ticketNumber,
        public readonly string $status,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->deviceTokens()->exists() ? [FcmChannel::class] : [];
    }

    public function toFcm(User $notifiable): FcmMessage
    {
        $content = $this->content($notifiable->lang ?? 'en');
        $unreadCount = $notifiable->unreadAppNotificationCount();
        $data = [
            'type' => $this->type,
            'category' => NotificationCategory::ServiceUpdate->value,
            'action_type' => $this->type,
            'action_id' => (string) $this->requestId,
            'status' => $this->status,
            'ticket_number' => $this->ticketNumber,
            'unread_count' => (string) $unreadCount,
        ];

        return (new FcmMessage(
            notification: new FcmNotification(title: $content['title'], body: $content['description']),
        ))
            ->data($data)
            ->android(FcmPush::android())
            ->ios(FcmPush::ios($unreadCount));
    }

    /**
     * @return array{title: string, description: string}
     */
    public function content(string $lang): array
    {
        $templateType = $this->templateType();
        $template = $templateType ? NotificationTemplate::query()->where('type', $templateType->value)->first() : null;

        if ($template) {
            return $template->render($lang, ['ticket_number' => $this->ticketNumber]);
        }

        return [
            'title' => $this->title($lang),
            'description' => $this->body($lang),
        ];
    }

    private function templateType(): ?NotificationTemplateType
    {
        return match ($this->type) {
            'failure_report' => match ($this->status) {
                'approved' => NotificationTemplateType::FailureReportApproved,
                default => null,
            },
            'relocation' => match ($this->status) {
                'approved' => NotificationTemplateType::RelocationApproved,
                default => null,
            },
            'change_password' => match ($this->status) {
                'approved' => NotificationTemplateType::ChangePasswordApproved,
                default => null,
            },
            'change_plan' => match ($this->status) {
                'approved' => NotificationTemplateType::ChangePlanApproved,
                default => null,
            },
            default => null,
        };
    }

    private function title(string $lang): string
    {
        $approved = $this->status === 'approved';
        $cancelled = $this->status === 'cancelled';

        return match ($this->type) {
            'relocation' => match (true) {
                $approved => match ($lang) {
                    'my' => 'ပြောင်းရွှေ့ရန် တောင်းဆိုမှု အတည်ပြုပြီး',
                    'zh' => '移机申请已批准',
                    default => 'Relocation request approved',
                },
                $cancelled => match ($lang) {
                    'my' => 'ပြောင်းရွှေ့ရန် တောင်းဆိုမှု ပယ်ဖျက်ပြီး',
                    'zh' => '移机申请已取消',
                    default => 'Relocation request cancelled',
                },
                default => match ($lang) {
                    'my' => 'ပြောင်းရွှေ့ရန် တောင်းဆိုမှု စိစစ်နေသည်',
                    'zh' => '移机申请审核中',
                    default => 'Relocation request under review',
                },
            },
            'change_password' => match (true) {
                $approved => match ($lang) {
                    'my' => 'ဝိုင်ဖိုင်လျှို့ဝှက်နံပါတ် ပြောင်းရန် အတည်ပြုပြီး',
                    'zh' => 'WiFi 密码申请已批准',
                    default => 'WiFi password request approved',
                },
                $cancelled => match ($lang) {
                    'my' => 'ဝိုင်ဖိုင်လျှို့ဝှက်နံပါတ် ပြောင်းရန် ပယ်ဖျက်ပြီး',
                    'zh' => 'WiFi 密码申请已取消',
                    default => 'WiFi password request cancelled',
                },
                default => match ($lang) {
                    'my' => 'ဝိုင်ဖိုင်လျှို့ဝှက်နံပါတ်ပြောင်းရန် စိစစ်နေသည်',
                    'zh' => 'WiFi 密码申请审核中',
                    default => 'WiFi password request under review',
                },
            },
            'change_plan' => match (true) {
                $approved => match ($lang) {
                    'my' => 'ပက်ကေ့ချ်ပြောင်းရန် အတည်ပြုပြီး',
                    'zh' => '套餐变更已批准',
                    default => 'Change package request approved',
                },
                $cancelled => match ($lang) {
                    'my' => 'ပက်ကေ့ချ်ပြောင်းရန် ပယ်ဖျက်ပြီး',
                    'zh' => '套餐变更已取消',
                    default => 'Change package request cancelled',
                },
                default => match ($lang) {
                    'my' => 'ပက်ကေ့ချ်ပြောင်းရန် စိစစ်နေသည်',
                    'zh' => '套餐变更审核中',
                    default => 'Change package request under review',
                },
            },
            default => match (true) {
                $approved => match ($lang) {
                    'my' => 'တိုင်ကြားမှု အတည်ပြုပြီး',
                    'zh' => '故障申告已批准',
                    default => 'Complaint approved',
                },
                $cancelled => match ($lang) {
                    'my' => 'တိုင်ကြားမှု ပယ်ဖျက်ပြီး',
                    'zh' => '故障申告已取消',
                    default => 'Complaint cancelled',
                },
                default => match ($lang) {
                    'my' => 'တိုင်ကြားမှု စိစစ်နေသည်',
                    'zh' => '故障申告审核中',
                    default => 'Complaint under review',
                },
            },
        };
    }

    private function body(string $lang): string
    {
        $ticket = $this->ticketNumber;
        $status = $this->status;

        return match ($status) {
            'approved' => match ($lang) {
                'my' => "တောင်းဆိုမှု {$ticket} ကို အတည်ပြုပြီးပါပြီ။",
                'zh' => "申请 {$ticket} 已获批准。",
                default => "Request {$ticket} has been approved.",
            },
            'cancelled' => match ($lang) {
                'my' => "တောင်းဆိုမှု {$ticket} ကို ပယ်ဖျက်ပြီးပါပြီ။",
                'zh' => "申请 {$ticket} 已取消。",
                default => "Request {$ticket} has been cancelled.",
            },
            default => match ($lang) {
                'my' => "တောင်းဆိုမှု {$ticket} ၏ အခြေအနေ ပြောင်းသွားပါသည်။",
                'zh' => "申请 {$ticket} 的状态已更新。",
                default => "Request {$ticket} status has been updated.",
            },
        };
    }
}
