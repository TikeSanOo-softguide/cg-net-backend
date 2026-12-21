import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { CalendarIcon, CheckIcon, EyeIcon, UserRoundIcon } from 'lucide-react';

import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { BackButton } from '@/components/BackButton';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import type { Paginated } from '@/components/Pagination';
import { SearchInput } from '@/components/SearchInput';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/useTranslation';
import { useReturnTo } from '@/hooks/useReturnTo';
import { formatDateTime } from '@/lib/utils';
import type { AdminNotification } from '@/types';

type NotificationRow = AdminNotification & {
    customer_name: string | null;
    request_status: string | null;
};

type Filters = {
    search: string;
    type: string;
    request_type: string;
    status: string;
    from: string;
    to: string;
};

type Props = {
    notifications: Paginated<NotificationRow>;
    categories: string[];
    filters: Filters;
};

const requestTypes = [
    'installation_application',
    'change_password_request',
    'change_plan_request',
    'failure_report',
    'relocation_request',
] as const;

const reportReferenceTypes = new Set([
    'ledger_health_snapshot_full',
    'ledger_health_snapshot_daily',
    'ledger_health_snapshot_manual',
    'financial_summary_snapshot',
]);

export default function AdminNotificationsIndex({ notifications, categories, filters }: Props) {
    const { t } = useTranslation();
    const returnTo = useReturnTo('/');
    const [search, setSearch] = useState(filters.search);
    const debounce = useRef<number>(0);

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<Filters>) => {
        window.clearTimeout(debounce.current);
        router.get(
            '/dashboard/notifications',
            {
                search: (next.search ?? search) || undefined,
                type: (next.type ?? filters.type) || undefined,
                request_type: (next.request_type ?? filters.request_type) || undefined,
                status: (next.status ?? filters.status) || undefined,
                from: (next.from ?? filters.from) || undefined,
                to: (next.to ?? filters.to) || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit({ search: value }), 300);
    };

    const notificationHref = (notification: NotificationRow): string | undefined => {
        if (!notification.href) {
            return undefined;
        }

        if (notification.reference_id === null) {
            return notification.href;
        }

        if (notification.reference_type === 'bill_payment') {
            return `${notification.href}?status=all&payment_id=${notification.reference_id}`;
        }

        if (notification.reference_type === 'package_order') {
            return `${notification.href}?status=all&open_package_order=${notification.reference_id}`;
        }

        return `${notification.href}?status=all&open_request=${notification.reference_id}`;
    };

    const categoryLabel = (category: string): string => {
        const translationKey = `admin_notifications.categories.${category}`;
        const translated = t(translationKey);

        return translated === translationKey
            ? category.replace(/[_-]+/g, ' ').replace(/\b[a-z]/g, (letter) => letter.toUpperCase())
            : translated;
    };

    const referenceTypeLabel = (referenceType: string | null): string => {
        if (!referenceType) {
            return '—';
        }

        const translationKey = reportReferenceTypes.has(referenceType)
            ? `admin_notifications.${referenceType}`
            : `admin_notifications.request_types.${referenceType}`;

        return t(translationKey);
    };

    const columns: DataTableColumn<NotificationRow>[] = [
        {
            id: 'customer_name',
            header: t('admin_notifications.customer_name'),
            cell: (row) => row.customer_name || '—',
        },
        {
            id: 'title',
            header: t('common.notifications'),
            className: 'max-w-[250px] font-medium',
            headerClassName: 'max-w-[250px]',
            cell: (row) => (
                <div className="w-full max-w-[250px]">
                    <p className="truncate">{row.title}</p>
                    <p className="truncate text-xs font-normal text-muted-foreground">{row.message}</p>
                </div>
            ),
        },
        {
            id: 'type',
            header: t('admin_notifications.category'),
            cell: (row) => categoryLabel(row.type),
        },
        {
            id: 'request_type',
            header: t('admin_notifications.reference_type'),
            cell: (row) => referenceTypeLabel(row.reference_type),
        },
        {
            id: 'request_status',
            header: t('admin_notifications.request_status'),
            cell: (row) => (row.request_status ? <StatusBadge status={row.request_status} /> : '—'),
        },
        {
            id: 'status',
            header: t('common.status'),
            cell: (row) => <StatusBadge status={row.read_at === null ? 'unread' : 'read'} />,
        },
        {
            id: 'created_at',
            header: t('dashboard.date'),
            className: 'text-muted-foreground',
            cell: (row) => formatDateTime(row.created_at),
        },
    ];

    return (
        <>
            <Head title={t('common.notifications')} />
            <PageContent>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageHeader title={t('common.notifications')} description={t('admin_notifications.description')} />
                    <BackButton href={returnTo} />
                </div>
                <DataTable
                    data={notifications.data}
                    columns={columns}
                    getRowId={(row) => String(row.id)}
                    search={search}
                    onSearchChange={updateSearch}
                    showSearch={false}
                    pagination={notifications}
                    emptyLabel={t('admin_notifications.empty')}
                    directActions
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="admin-notification-search"
                                className="w-full shrink-0 sm:w-60 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchInput
                                    id="admin-notification-search"
                                    value={search}
                                    onChange={updateSearch}
                                    placeholder={t('admin_notifications.search_placeholder')}
                                    ariaLabel={t('common.search')}
                                    size="sm"
                                />
                            </FormField>
                            <FormField
                                label={t('admin_notifications.category')}
                                htmlFor="admin-notification-type"
                                className="w-full shrink-0 sm:w-48 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.type || 'all'}
                                    onValueChange={(value) => visit({ type: value === 'all' ? '' : value })}
                                >
                                    <SelectTrigger id="admin-notification-type">
                                        <SelectValue placeholder={t('admin_notifications.category')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        {categories.map((category) => (
                                            <SelectItem key={category} value={category}>
                                                {categoryLabel(category)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('admin_notifications.request_type')}
                                htmlFor="admin-notification-request-type"
                                className="w-full shrink-0 sm:w-48 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.request_type || 'all'}
                                    onValueChange={(value) => visit({ request_type: value === 'all' ? '' : value })}
                                >
                                    <SelectTrigger id="admin-notification-request-type">
                                        <SelectValue placeholder={t('admin_notifications.request_type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        {requestTypes.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {t(`admin_notifications.request_types.${type}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('admin_notifications.read_status')}
                                htmlFor="admin-notification-status"
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.status || 'all'}
                                    onValueChange={(value) => visit({ status: value === 'all' ? '' : value })}
                                >
                                    <SelectTrigger id="admin-notification-status">
                                        <SelectValue placeholder={t('admin_notifications.read_status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        <SelectItem value="unread">{t('admin_notifications.unread')}</SelectItem>
                                        <SelectItem value="read">{t('admin_notifications.read')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="admin-notification-from"
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="admin-notification-from"
                                    value={filters.from}
                                    max={filters.to || undefined}
                                    onChange={(value) => visit({ from: value })}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="admin-notification-to"
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="admin-notification-to"
                                    value={filters.to}
                                    min={filters.from || undefined}
                                    onChange={(value) => visit({ to: value })}
                                />
                            </FormField>
                        </div>
                    }
                    actions={(row) => (
                        <div className="flex items-center gap-1">
                            {row.href ? (
                                <TableActionButton
                                    label={t('common.view')}
                                    icon={EyeIcon}
                                    href={notificationHref(row)}
                                />
                            ) : null}
                            {row.read_at === null ? (
                                <TableActionButton
                                    label={t('admin_notifications.mark_read')}
                                    icon={CheckIcon}
                                    tone="success"
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        router.put(
                                            `/dashboard/notifications/${row.id}/read`,
                                            {},
                                            { preserveScroll: true },
                                        );
                                    }}
                                />
                            ) : null}
                        </div>
                    )}
                />
            </PageContent>
        </>
    );
}
