<?php

namespace App\Enums;

enum NotificationTemplateType: string
{
    case BillAlert = 'bill_alert';
    case FtthBillPaymentProcessing = 'ftth_bill_payment_processing';
    case FtthBillPaymentCompleted = 'ftth_bill_payment_completed';
    case FtthBillPaymentRefunded = 'ftth_bill_payment_refunded';
    case PackageOrderProcessing = 'package_order_processing';
    case PackageOrderCompleted = 'package_order_completed';
    case PackageOrderRefunded = 'package_order_refunded';
    case InstallationApplicationApproved = 'installation_application_approved';
    case InstallationApplicationCancelled = 'installation_application_cancelled';
    case InstallationApplicationRejected = 'installation_application_rejected';
    case FailureReportApproved = 'failure_report_approved';
    case RelocationApproved = 'relocation_approved';
    case ChangePasswordApproved = 'change_password_approved';
    case ChangePlanApproved = 'change_plan_approved';

    public static function forBillPaymentEvent(BillPaymentNotificationEvent $event): self
    {
        return match ($event) {
            BillPaymentNotificationEvent::Processing => self::FtthBillPaymentProcessing,
            BillPaymentNotificationEvent::Completed => self::FtthBillPaymentCompleted,
            BillPaymentNotificationEvent::Refunded => self::FtthBillPaymentRefunded,
        };
    }

    public static function forPackageOrderEvent(PackageOrderNotificationEvent $event): self
    {
        return match ($event) {
            PackageOrderNotificationEvent::Processing => self::PackageOrderProcessing,
            PackageOrderNotificationEvent::Completed => self::PackageOrderCompleted,
            PackageOrderNotificationEvent::Refunded => self::PackageOrderRefunded,
        };
    }
}
