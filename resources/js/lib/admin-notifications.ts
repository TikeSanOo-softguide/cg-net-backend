import type { AdminNotification } from '@/types';

type AdminNotificationLink = Pick<AdminNotification, 'href' | 'reference_id' | 'reference_type'>;

export function adminNotificationHref(notification: AdminNotificationLink): string | null {
    if (!notification.href) {
        return null;
    }

    if (!notification.href.startsWith('/') || notification.href.startsWith('//')) {
        return null;
    }

    const url = new URL(notification.href, window.location.origin);
    if (url.origin !== window.location.origin) {
        return null;
    }

    if (notification.reference_id !== null) {
        const referenceId = String(notification.reference_id);

        switch (notification.reference_type) {
            case 'installation_application':
            case 'change_password_request':
            case 'change_plan_request':
            case 'failure_report':
            case 'relocation_request':
                url.searchParams.set('status', 'all');
                url.searchParams.set('open_request', referenceId);
                break;
            case 'bill_payment':
                url.searchParams.set('status', 'all');
                url.searchParams.set('payment_id', referenceId);
                break;
            case 'package_order':
                url.searchParams.set('status', 'all');
                url.searchParams.set('open_package_order', referenceId);
                break;
        }
    }

    return `${url.pathname}${url.search}${url.hash}`;
}
