<?php

namespace App\Services\ServiceRequest;

use App\Enums\NotificationActionType;
use App\Enums\NotificationCategory;
use App\Enums\NotificationTemplateType;
use App\Enums\RequestStatus;
use App\Events\InstallationApplicationStatusChanged;
use App\Models\InstallationApplication;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Notifications\InstallationApplicationStatusNotification;
use Illuminate\Support\Facades\Log;

class InstallationApplicationStatusNotificationService
{
    public function notify(InstallationApplication $application): void
    {
        InstallationApplicationStatusChanged::dispatch($application);
        app(ServiceRequestStatusPublisher::class)->publish(
            userId: (int) $application->user_id,
            type: 'installation_application',
            id: (int) $application->id,
            status: $application->status,
            ticketNumber: $application->ticket_number,
            sendPush: false,
        );

        if ($application->status === RequestStatus::UnderReview) {
            return;
        }

        $user = $application->user;
        if (!$user) {
            return;
        }

        $status = $application->status;
        $templateType = match ($status) {
            RequestStatus::Approved => NotificationTemplateType::InstallationApplicationApproved,
            RequestStatus::Cancelled => NotificationTemplateType::InstallationApplicationCancelled,
            RequestStatus::Rejected => NotificationTemplateType::InstallationApplicationRejected,
        };

        $templateData = match ($status) {
            RequestStatus::Approved => [
                'type' => NotificationTemplateType::InstallationApplicationApproved,
                'title_en' => 'Wifi installation request approved',
                'title_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ အတည်ပြုပြီးပါပြီ',
                'title_zh' => '宽带安装申请已批准',
                'description_en' => 'Wifi installation request {ticket_number} has been approved.',
                'description_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ {ticket_number} ကို အတည်ပြုပြီးပါပြီ။',
                'description_zh' => '您的宽带安装申请 {ticket_number} 已批准。',
            ],
            RequestStatus::Cancelled => [
                'type' => NotificationTemplateType::InstallationApplicationCancelled,
                'title_en' => 'Wifi installation request cancelled',
                'title_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ ပယ်ဖျက်ပြီးပါပြီ',
                'title_zh' => '宽带安装申请已取消',
                'description_en' => 'Wifi installation request {ticket_number} has been cancelled.',
                'description_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ {ticket_number} ကို ပယ်ဖျက်ပြီးပါပြီ။',
                'description_zh' => '您的宽带安装申请 {ticket_number} 已取消。',
            ],
            RequestStatus::Rejected => [
                'type' => NotificationTemplateType::InstallationApplicationRejected,
                'title_en' => 'Wifi installation request rejected',
                'title_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ ငြင်းပယ်ခံရပါသည်',
                'title_zh' => '宽带安装申请已拒绝',
                'description_en' => 'Wifi installation request {ticket_number} has been rejected.',
                'description_my' => 'အင်တာနက်တပ်ဆင်ခွင့်လျှောက်လွှာ {ticket_number} ကို ငြင်းပယ်ခဲ့ပါသည်။',
                'description_zh' => '您的宽带安装申请 {ticket_number} 已被拒绝。',
            ],
        };

        $template = NotificationTemplate::query()->firstOrCreate(['type' => $templateType->value], $templateData);

        $ticketNumber = $application->ticket_number ?? (string) $application->id;
        Notification::query()->upsert(
            [
                [
                    'user_id' => $user->id,
                    'category' => NotificationCategory::ServiceUpdate->value,
                    'is_read' => false,
                    'action_type' => NotificationActionType::InstallationApplication->value,
                    'action_id' => (string) $application->id,
                    'templateable_type' => NotificationTemplate::class,
                    'templateable_id' => $template->id,
                    'template_data' => json_encode(
                        [
                            'ticket_number' => $ticketNumber,
                            'status' => $status->value,
                        ],
                        JSON_THROW_ON_ERROR,
                    ),
                ],
            ],
            ['user_id', 'action_type', 'action_id'],
            ['category', 'is_read', 'templateable_type', 'templateable_id', 'template_data'],
        );

        try {
            $user->notify(
                new InstallationApplicationStatusNotification(
                    templateType: $templateType,
                    applicationId: $application->id,
                    ticketNumber: $ticketNumber,
                    status: $status->value,
                ),
            );
        } catch (\Throwable $exception) {
            Log::error('Unable to queue installation application status notification.', [
                'user_id' => $user->id,
                'installation_application_id' => $application->id,
                'status' => $status->value,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
