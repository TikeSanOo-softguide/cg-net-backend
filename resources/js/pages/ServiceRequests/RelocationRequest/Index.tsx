import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { CalendarIcon, BookX, CircleCheckBig, ClipboardList, ScanEye, MapPinIcon } from 'lucide-react';

import { DataTable } from '@/components/DataTable';
import { FormDialog } from '@/components/FormDialog';
import { formActionBarClass, formActionButtonClass, formActionSubmitClass } from '@/components/FormActionBar';
import { SearchInput } from '@/components/SearchInput';
import type { Paginated } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { formatPhoneInternational } from '@/lib/phone';
import { cn, formatDate, truncateText } from '@/lib/utils';
import { StatCard } from '@/components/StatCard';
import { StaffListAvatar } from '@/components/staff/StaffListAvatar';
import { REQUEST_STATUS } from '@/lib/CommonNameConst';
import { RelocationRequestDetailDialog } from '@/components/service-requests/relocation-request/RelocationRequestDetailDialog';
import { useOpenRequestFromQuery } from '@/hooks/useOpenRequestFromQuery';

type RelocationRequest = {
    id: number;
    notification_unread: boolean;
    ticket_number: string | null;
    image_url: string | null;
    created_at: string;
    contact_name: string;
    current_address: string;
    new_address: string;
    longitude?: string | number | null;
    latitude?: string | number | null;
    location_description?: string | null;
    preferred_date: string | null;
    contact_phone: string;
    details: string | null;
    status: string;
    service_type: string | null;
    broadband_account_number: string | null;
    user: {
        id: number;
        name: string;
        phone: string;
    };
    admin: {
        id: number;
        username: string;
    } | null;
};

type Filters = {
    search: string;
    status: string;
    from: string;
    to: string;
};

type Props = {
    requests: Paginated<RelocationRequest>;
    filters: Filters;
    statuses: string[];
    stats: {
        total_requests: number;
        under_reviews_requests: number;
        approved_requests: number;
        cancelled_requests: number;
    };
};

export default function RelocationRequestIndex({ requests, filters, statuses, stats }: Props) {
    const { t } = useTranslation();
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [dateRangeError, setDateRangeError] = useState<string>();
    const [selectedRequest, setSelectedRequest] = useState<RelocationRequest | null>(null);
    const debounce = useRef<number>(0);

    const closeRequestDetails = useOpenRequestFromQuery(
        requests.data,
        selectedRequest,
        setSelectedRequest,
        'relocation_request',
    );

    const cards = [
        {
            key: 'relocations.total_requests',
            title: t('requests.total_requests'),
            value: stats.total_requests.toLocaleString(),
            icon: ClipboardList,
        },
        {
            key: 'relocations.under_review_requests',
            title: t('requests.under_review_requests'),
            value: stats.under_reviews_requests.toLocaleString(),
            icon: ScanEye,
        },
        {
            key: 'relocations.approved_requests',
            title: t('requests.approved_requests'),
            value: stats.approved_requests.toLocaleString(),
            icon: CircleCheckBig,
        },
        {
            key: 'relocations.cancelled_requests',
            title: t('requests.cancelled_requests'),
            value: stats.cancelled_requests.toLocaleString(),
            icon: BookX,
        },
    ];

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);
    useEffect(() => setFrom(filters.from), [filters.from]);
    useEffect(() => setTo(filters.to), [filters.to]);
    useEffect(() => {
        return () => {
            window.clearTimeout(debounce.current);
        };
    }, []);

    const visit = (next: Partial<Filters>) => {
        const status = next.status ?? filters.status;

        router.get(
            '/service-requests/relocations',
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

    const onDateChange = (field: 'from' | 'to', value: string) => {
        const nextFrom = field === 'from' ? value : from;
        const nextTo = field === 'to' ? value : to;

        if (nextFrom && nextTo && nextTo < nextFrom) {
            setDateRangeError(t('transactions.invalid_date_range'));
            return;
        }

        setDateRangeError(undefined);
        field === 'from' ? setFrom(value) : setTo(value);
        visit({ from: nextFrom, to: nextTo });
    };

    return (
        <>
            <Head title={t('menu.relocation_requests')} />

            <PageContent>
                <PageHeader />
                <StatCard items={cards} className="xl:grid-cols-4" />

                <DataTable
                    data={requests.data}
                    getRowId={(request) => String(request.id)}
                    search={search}
                    onSearchChange={onSearchChange}
                    showSearch={false}
                    pagination={requests}
                    onView={(request) => setSelectedRequest(request)}
                    directActions
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="relocation-search"
                                className="w-full shrink-0 sm:w-60 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchInput
                                    id="relocation-search"
                                    value={search}
                                    onChange={onSearchChange}
                                    placeholder={t('relocation_requests.search')}
                                    size="sm"
                                />
                            </FormField>
                            <FormField
                                label={t('common.status')}
                                htmlFor="relocation-status"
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
                                        id="relocation-status"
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
                                htmlFor="relocation-from"
                                error={dateRangeError}
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="relocation-from"
                                    value={from}
                                    max={to || undefined}
                                    aria-invalid={Boolean(dateRangeError)}
                                    className={formControlStateClass(dateRangeError ? 'error' : 'idle')}
                                    onChange={(value) => onDateChange('from', value)}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="relocation-to"
                                error={dateRangeError}
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="relocation-to"
                                    value={to}
                                    min={from || undefined}
                                    aria-invalid={Boolean(dateRangeError)}
                                    className={formControlStateClass(dateRangeError ? 'error' : 'idle')}
                                    onChange={(value) => onDateChange('to', value)}
                                />
                            </FormField>
                        </div>
                    }
                    columns={[
                        {
                            id: 'customer',
                            header: t('menu.customer_management'),
                            mobile: 'title',
                            className: 'min-w-[200px]',
                            headerClassName: 'min-w-[200px]',
                            cell: (request) => (
                                <span className="flex min-w-0 items-center gap-2.5">
                                    <div className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] gap-x-2.5">
                                        <div className="row-span-2">
                                            <StaffListAvatar
                                                username={request.user?.name || ''}
                                                unreadLabel={
                                                    request.notification_unread
                                                        ? t('admin_notifications.unread')
                                                        : undefined
                                                }
                                            />
                                        </div>
                                        <span className="min-w-0 whitespace-normal break-words font-medium leading-6 text-foreground">
                                            {request.user?.name || ''}
                                        </span>
                                        <p className="truncate font-mono text-xs text-muted-foreground">
                                            {request.broadband_account_number ?? '—'}
                                        </p>
                                    </div>
                                </span>
                            ),
                            searchValue: (request) =>
                                `${request.user.name} ${request.broadband_account_number ?? ''} ${request.contact_phone}`,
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
                            mobile: 'meta',
                            className: 'min-w-[170px]',
                            headerClassName: 'min-w-[170px]',
                            cell: (request) => (
                                <div className="min-w-0 text-xs text-muted-foreground">
                                    <p className="min-w-0 whitespace-normal break-words font-medium leading-6 text-foreground">
                                        {request.contact_name}
                                    </p>
                                    <p className="min-w-0 whitespace-normal break-words">
                                        {formatPhoneInternational(request.contact_phone)}
                                    </p>
                                </div>
                            ),
                            searchValue: (request) => `${request.contact_name} ${request.contact_phone}`,
                        },
                        {
                            id: 'current_address',
                            header: t('relocation_requests.current_address'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) => (
                                <span className="inline-flex max-w-[260px] items-center gap-1.5 text-muted-foreground mb-1">
                                    <MapPinIcon className="size-3.5 shrink-0 text-muted-foreground/60" />
                                    <span>{truncateText(request.current_address, 30)}</span>
                                </span>
                            ),
                            searchValue: (request) => request.current_address,
                        },
                        {
                            id: 'new_address',
                            header: t('relocation_requests.new_address'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) => (
                                <span className="inline-flex max-w-[260px] items-center gap-1.5">
                                    <MapPinIcon className="size-3.5 shrink-0 text-muted-foreground/60 text-success/70" />
                                    <span>{truncateText(request.new_address, 30)}</span>
                                </span>
                            ),
                            searchValue: (request) => request.new_address,
                        },
                        {
                            id: 'preferred_date',
                            header: t('relocation_requests.preferred_date'),
                            mobile: 'meta' as const,
                            sortable: true,
                            cell: (request) =>
                                request.preferred_date !== null && (
                                    <span className="inline-flex items-center gap-1.5 text-xs">
                                        <CalendarIcon className="size-3.5" />
                                        {formatDate(request.preferred_date)}
                                    </span>
                                ),
                            searchValue: (request) =>
                                request.preferred_date ? formatDate(request.preferred_date) : '',
                        },
                        {
                            id: 'status',
                            header: t('common.status'),
                            mobile: 'badge' as const,
                            cell: (request) => (
                                <div className="flex flex-col items-start gap-1">
                                    <StatusBadge status={request.status} />
                                    {request.status === REQUEST_STATUS.APPROVED && request.admin && (
                                        <span className="text-[11px] text-muted-foreground">
                                            {t('requests.approved_by')}: {request.admin.username}
                                        </span>
                                    )}
                                </div>
                            ),
                            searchValue: (request) => request.status,
                        },
                    ]}
                />
            </PageContent>

            <RelocationRequestDetailDialog
                open={selectedRequest !== null}
                onOpenChange={(open) => !open && closeRequestDetails()}
                request={selectedRequest}
                statuses={statuses}
                canUpdate={can('service-requests.update')}
            />
        </>
    );
}
