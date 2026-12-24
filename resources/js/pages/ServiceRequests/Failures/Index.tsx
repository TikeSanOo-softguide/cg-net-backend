import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { BookX, Calendar, CircleCheckBig, ClipboardList, ScanEye, WifiOffIcon } from 'lucide-react';

import type { Paginated } from '@/components/Pagination';
import { Pagination } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { SearchInput } from '@/components/SearchInput';
import { StatusBadge } from '@/components/StatusBadge';
import { FormField } from '@/components/ui/form-field';
import { DatePicker } from '@/components/ui/date-picker';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { formatPhoneInternational } from '@/lib/phone';
import { cn, formatDate, truncateText } from '@/lib/utils';
import { REQUEST_STATUS } from '@/lib/CommonNameConst';

import { StatCard } from '@/components/StatCard';
import { DataTable } from '@/components/DataTable';
import { StaffListAvatar } from '@/components/staff/StaffListAvatar';
import { FailureReportDetailDialog } from '@/components/service-requests/failure-report/FailureReportDetailDialog';
import { useOpenRequestFromQuery } from '@/hooks/useOpenRequestFromQuery';

type FailureReportPhoto = {
    id: number;
    image_url: string;
    label: string | null;
};

type FailureReportRow = {
    id: number;
    notification_unread: boolean;
    ticket_number: string | null;
    customer_name: string;
    customer_phone: string;
    service_type: string;
    broadband_account_number: string;
    account_customer: string;
    failure_type: string;
    failure_type_names?: { en?: string | null; my?: string | null; zh?: string | null };
    contact_name: string;
    contact_phone: string;
    description: string;
    status: string;
    created_at: string;
    admin_name: string;
    photos: FailureReportPhoto[];
};

type Filters = {
    search: string;
    status: string;
    from: string;
    to: string;
};

type FailureReportsIndexProps = {
    reports: Paginated<FailureReportRow>;
    filters: Filters;
    statuses: string[];
    stats: {
        total_requests: number;
        under_reviews_requests: number;
        approved_requests: number;
        cancelled_requests: number;
    };
};

export default function FailureReportsIndex({ reports, filters, statuses, stats }: FailureReportsIndexProps) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [dateError, setDateError] = useState<string>();
    const debounce = useRef<number>(0);
    const [selectedRequest, setSelectedRequest] = useState<FailureReportRow | null>(null);

    const closeRequestDetails = useOpenRequestFromQuery(
        reports.data,
        selectedRequest,
        setSelectedRequest,
        'failure_report',
    );

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);
    useEffect(() => setFrom(filters.from), [filters.from]);
    useEffect(() => setTo(filters.to), [filters.to]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<Filters>) => {
        const status = next.status ?? filters.status;

        router.get(
            '/service-requests/failures',
            {
                search: (next.search ?? filters.search) || undefined,
                status: status || 'all',
                from: (next.from ?? from) || undefined,
                to: (next.to ?? to) || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const onSearchChange = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => {
            visit({ search: value });
        }, 300);
    };

    const updateDate = (field: 'from' | 'to', value: string) => {
        const nextFrom = field === 'from' ? value : from;
        const nextTo = field === 'to' ? value : to;

        if (nextFrom && nextTo && nextTo < nextFrom) {
            setDateError(t('transactions.invalid_date_range'));
            return;
        }

        setDateError(undefined);
        field === 'from' ? setFrom(value) : setTo(value);
        visit({ from: nextFrom, to: nextTo });
    };

    const cards = [
        {
            key: 'failure_reports.total_requests',
            title: t('requests.total_requests'),
            value: stats.total_requests.toLocaleString(),
            icon: ClipboardList,
        },
        {
            key: 'failure_reports.under_review_requests',
            title: t('requests.under_review_requests'),
            value: stats.under_reviews_requests.toLocaleString(),
            icon: ScanEye,
        },
        {
            key: 'failure_reports.approved_requests',
            title: t('requests.approved_requests'),
            value: stats.approved_requests.toLocaleString(),
            icon: CircleCheckBig,
        },
        {
            key: 'failure_reports.cancelled_requests',
            title: t('requests.cancelled_requests'),
            value: stats.cancelled_requests.toLocaleString(),
            icon: BookX,
        },
    ];

    return (
        <>
            <Head title={t('menu.failure_reports')} />

            <PageContent>
                <PageHeader />
                <StatCard items={cards} className="xl:grid-cols-4" />

                <DataTable
                    data={reports.data}
                    getRowId={(request) => String(request.id)}
                    search={search}
                    onSearchChange={onSearchChange}
                    showSearch={false}
                    pagination={reports}
                    onView={(request) => setSelectedRequest(request)}
                    directActions
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="failure-search"
                                className="w-full shrink-0 sm:w-60 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchInput
                                    id="failure-search"
                                    value={search}
                                    onChange={onSearchChange}
                                    placeholder={t('failure_report.search_placeholder')}
                                    size="sm"
                                />
                            </FormField>
                            <FormField
                                label={t('common.status')}
                                htmlFor="failure-status"
                                className="w-full shrink-0 sm:w-48 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.status || 'all'}
                                    onValueChange={(status) =>
                                        visit({
                                            status,
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        id="failure-status"
                                        className="w-full rounded-xl border-border/60 bg-background"
                                    >
                                        <SelectValue placeholder={t('common.status')} />
                                    </SelectTrigger>

                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        {statuses.map((status) => (
                                            <SelectItem key={status} value={status}>
                                                {t(`status.${status}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="failure-from"
                                error={dateError}
                                icon={Calendar}
                                className="w-full shrink-0 sm:w-40  mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="failure-from"
                                    value={from}
                                    max={to || undefined}
                                    onChange={(value) => updateDate('from', value)}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="failure-to"
                                error={dateError}
                                icon={Calendar}
                                className="w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="failure-to"
                                    value={to}
                                    min={from || undefined}
                                    onChange={(value) => updateDate('to', value)}
                                />
                            </FormField>
                        </div>
                    }
                    columns={[
                        {
                            id: 'customer',
                            header: t('menu.customer_management'),
                            className: 'min-w-[200px]',
                            headerClassName: 'min-w-[200px]',
                            mobile: 'title' as const,
                            cell: (request) => (
                                <div className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] gap-x-2.5">
                                    <div className="row-span-2">
                                        <StaffListAvatar
                                            username={request.customer_name || '-'}
                                            unreadLabel={
                                                request.notification_unread
                                                    ? t('admin_notifications.unread')
                                                    : undefined
                                            }
                                        />
                                    </div>
                                    <span className="min-w-0 whitespace-normal break-words font-medium leading-6 text-foreground">
                                        {request.customer_name || '-'}
                                    </span>

                                    <p className="truncate font-mono mt-1 text-xs text-muted-foreground">
                                        {request.broadband_account_number}
                                    </p>
                                </div>
                            ),
                            searchValue: (request) => `${request.customer_name} ${request.broadband_account_number}`,
                        },
                        {
                            id: 'ticket_number',
                            header: t('broadband_application.ticket_number'),
                            mobile: 'subtitle' as const,
                            cell: (request) => {
                                const ticket = request.ticket_number?.trim();

                                return ticket ? (
                                    <span className="inline-flex max-w-full items-center rounded-md bg-primary/10 px-2 py-0.5 font-mono text-[11px] font-medium text-primary">
                                        {ticket}
                                    </span>
                                ) : (
                                    <span>—</span>
                                );
                            },
                            searchValue: (request) => request.ticket_number ?? '',
                        },
                        {
                            id: 'contact',
                            header: t('requests.contact_information'),
                            className: 'min-w-[170px]',
                            headerClassName: 'min-w-[170px]',
                            mobile: 'meta' as const,
                            cell: (request) => (
                                <div className="min-w-0">
                                    <span className="block min-w-0 whitespace-normal break-words font-medium leading-6 text-foreground">
                                        {request.contact_name}
                                    </span>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {formatPhoneInternational(request.contact_phone)}
                                    </p>
                                </div>
                            ),
                            searchValue: (request) => `${request.contact_name} ${request.contact_phone}`,
                        },
                        {
                            id: 'failure_type',
                            header: t('failure_report.failure_type'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) => (
                                <span className="inline-flex max-w-[260px] items-center gap-1.5">
                                    <WifiOffIcon className="size-3.5" />
                                    <span>
                                        {truncateText(
                                            request.failure_type_names?.[locale] ||
                                                t(`failure_report.${request.failure_type}`),
                                            50,
                                        )}
                                    </span>
                                </span>
                            ),
                            searchValue: (request) => request.failure_type,
                        },
                        {
                            id: 'description',
                            header: t('cms.description'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) => (
                                <span className="inline-flex max-w-[260px] items-center gap-1.5">
                                    <span>{truncateText(request.description, 30)}</span>
                                </span>
                            ),
                            searchValue: (request) => request.description,
                        },
                        {
                            id: 'created_at',
                            header: t('requests.requested_date'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) => (
                                <span className="inline-flex items-center gap-1.5">
                                    <Calendar className="size-3.5" />
                                    {formatDate(request.created_at)}
                                </span>
                            ),
                            searchValue: (request) => formatDate(request.created_at),
                        },
                        {
                            id: 'status',
                            header: t('common.status'),
                            mobile: 'badge' as const,
                            cell: (request) => (
                                <div className="flex flex-col items-start gap-1">
                                    <StatusBadge status={request.status} />
                                    {request.status === REQUEST_STATUS.APPROVED && request.admin_name && (
                                        <span className="text-[11px] text-muted-foreground">
                                            {t('requests.approved_by')}: {request.admin_name}
                                        </span>
                                    )}
                                </div>
                            ),
                            searchValue: (request) => request.status,
                        },
                    ]}
                />
            </PageContent>

            <FailureReportDetailDialog
                open={selectedRequest !== null}
                onOpenChange={(open) => !open && closeRequestDetails()}
                request={selectedRequest}
                statuses={statuses}
                canUpdate={can('service-requests.update')}
            />
        </>
    );
}
