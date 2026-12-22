import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { CheckIcon, CircleAlert, MailPlusIcon, SendIcon, type LucideIcon } from 'lucide-react';

import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import type { Paginated } from '@/components/Pagination';
import { SearchInput } from '@/components/SearchInput';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useCan } from '@/hooks/useCan';
import { toast } from '@/hooks/use-toast';
import { useTranslation } from '@/hooks/useTranslation';
import { formatDate } from '@/lib/utils';

type Alert = {
    user_id: number;
    customer_name: string;
    account_number: string;
    endtime: string;
    action_id: string;
    notification_id: number | null;
    state: 'not_recorded' | 'unsent' | 'sent';
    has_device: boolean;
};

type Props = {
    alerts: Paginated<Alert>;
    errorKey: string | null;
    filters: { search: string };
};

type AlertAction = {
    label: string;
    icon: LucideIcon;
    isSent: boolean;
    disabled: boolean;
    showTooltip: boolean;
};

function getAlertAction(row: Pick<Alert, 'state' | 'has_device'>, queued: boolean, working: boolean): AlertAction {
    const isSent = row.state === 'sent';
    const shouldSave = row.state === 'not_recorded' && !row.has_device;

    return {
        label: isSent
            ? 'notification.bill_due_alerts.states.sent'
            : queued
              ? 'notification.bill_due_alerts.states.queued'
              : shouldSave
                ? 'notification.bill_due_alerts.save'
                : 'notification.bill_due_alerts.send',
        icon: isSent ? CheckIcon : shouldSave ? MailPlusIcon : SendIcon,
        isSent,
        disabled: !isSent && (working || queued || (row.state === 'unsent' && !row.has_device)),
        showTooltip: !isSent && (row.has_device || shouldSave),
    };
}

export default function BillDueAlertsIndex({ alerts, errorKey, filters }: Props) {
    const { t } = useTranslation();
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [workingIds, setWorkingIds] = useState<Set<string>>(() => new Set());
    const [queuedIds, setQueuedIds] = useState<Set<string>>(() => new Set());
    const debounce = useRef<number>(0);
    const maySend = can('notifications.create');

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);
    useEffect(() => {
        const recordedIds = new Set(
            alerts.data
                .filter((row) => row.state === 'sent' || (row.state === 'unsent' && !row.has_device))
                .map((row) => `${row.user_id}-${row.action_id}`),
        );
        if (recordedIds.size === 0) {
            return;
        }

        setQueuedIds((current) => new Set([...current].filter((id) => !recordedIds.has(id))));
    }, [alerts.data]);

    const visit = (nextSearch: string) => {
        window.clearTimeout(debounce.current);
        router.get(
            '/notifications/bill-due-alerts',
            {
                search: nextSearch || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit(value), 300);
    };

    const queueAlert = async (row: Alert) => {
        const id = `${row.user_id}-${row.action_id}`;
        setWorkingIds((current) => new Set(current).add(id));

        try {
            const xsrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
            const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length)) : '';
            const response = await fetch('/notifications/bill-due-alerts/send', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
                body: JSON.stringify({
                    user_id: row.user_id,
                    account_number: row.account_number,
                    endtime: row.endtime,
                    action_id: row.action_id,
                }),
            });
            const payload = await response.json().catch(() => null);

            if (!response.ok) {
                throw new Error(payload?.message ?? t('toast.error'));
            }

            setQueuedIds((current) => new Set(current).add(id));
            const successMessageKey = !row.has_device
                ? 'notification.bill_due_alerts.alert_recorded_no_device'
                : 'notification.bill_due_alerts.send_queued';
            toast({
                variant: 'success',
                title: t('toast.success'),
                description: t(successMessageKey),
            });
            router.reload({ only: ['alerts'] });
        } catch (error) {
            toast({
                variant: 'error',
                title: t('toast.error'),
                description: error instanceof Error ? error.message : t('toast.error'),
            });
        } finally {
            setWorkingIds((current) => new Set([...current].filter((workingId) => workingId !== id)));
        }
    };

    const columns: DataTableColumn<Alert>[] = [
        {
            id: 'customer_name',
            header: t('notification.bill_due_alerts.customer'),
            className: 'min-w-[200px] font-medium',
            headerClassName: 'min-w-[200px]',
            mobile: 'title',
            cell: (row) => (
                <span className="flex min-w-0 items-start">
                    <span className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere] text-[13px] leading-[1.7]">
                        {row.customer_name}
                    </span>
                </span>
            ),
        },
        {
            id: 'account_number',
            header: t('notification.bill_due_alerts.account_number'),
            mobile: 'subtitle',
            cell: (row) => row.account_number,
        },
        {
            id: 'endtime',
            header: t('notification.bill_due_alerts.end_time'),
            mobile: 'meta',
            cell: (row) => `${formatDate(row.endtime)} ${row.endtime.slice(11)}`,
        },
        {
            id: 'record_status',
            header: t('notification.bill_due_alerts.record_status'),
            mobile: 'badge',
            cell: (row) =>
                t(
                    `notification.bill_due_alerts.states.${queuedIds.has(`${row.user_id}-${row.action_id}`) ? 'queued' : row.state}`,
                ),
        },
        {
            id: 'device',
            header: t('notification.bill_due_alerts.device'),
            mobile: false,
            cell: (row) =>
                t(
                    row.has_device
                        ? 'notification.bill_due_alerts.device_available'
                        : 'notification.bill_due_alerts.no_device',
                ),
        },
    ];

    if (maySend) {
        columns.push({
            id: 'actions',
            header: t('common.actions'),
            headerClassName: 'w-20 text-center',
            headerLabelClassName: 'w-full justify-center',
            className: 'w-20 whitespace-nowrap text-center',
            mobile: false,
            cell: (row) => {
                const id = `${row.user_id}-${row.action_id}`;
                const action = getAlertAction(row, queuedIds.has(id), workingIds.has(id));
                const ActionIcon = action.icon;
                const actionContent = action.isSent ? (
                    <span
                        className="inline-flex size-8 items-center justify-center rounded-[6px] text-emerald-600"
                        aria-label={t(action.label)}
                    >
                        <ActionIcon className="size-5" strokeWidth={2.5} />
                        <span className="sr-only">{t(action.label)}</span>
                    </span>
                ) : (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-primary/12 px-0 text-primary transition-all duration-200 ease-out hover:scale-105 hover:bg-primary hover:text-primary-foreground hover:shadow-sm active:scale-95"
                        aria-label={t(action.label)}
                        disabled={action.disabled}
                        onClick={() => queueAlert(row)}
                    >
                        <ActionIcon className="size-4" strokeWidth={1.85} />
                        <span className="sr-only">{t(action.label)}</span>
                    </Button>
                );

                return action.showTooltip ? (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <span className="inline-flex">{actionContent}</span>
                        </TooltipTrigger>
                        <TooltipContent side="top" sideOffset={6} className="rounded-[4px] px-1.5 py-0.5 text-[10px]">
                            {t(action.label)}
                        </TooltipContent>
                    </Tooltip>
                ) : (
                    actionContent
                );
            },
        });
    }

    return (
        <>
            <Head title={t('menu.bill_due_alerts')} />
            <PageContent>
                <PageHeader title={t('menu.bill_due_alerts')} />
                {errorKey ? (
                    <div
                        role="alert"
                        className="flex w-full items-center gap-2 rounded-md ring-1 ring-inset px-3 py-2.5 text-sm font-semibold ring-danger bg-danger/10 text-danger"
                    >
                        <CircleAlert className="size-4 shrink-0" />
                        <span>{t(errorKey)}</span>
                    </div>
                ) : null}
                <DataTable
                    data={alerts.data}
                    columns={columns}
                    getRowId={(row) => `${row.user_id}-${row.action_id}`}
                    emptyLabel={errorKey ? t('common.no_results') : t('notification.bill_due_alerts.no_due_bills')}
                    pagination={alerts}
                    showSearch={false}
                    filters={
                        <FormField
                            label={t('common.search')}
                            htmlFor="bill-due-alert-search"
                            className="mr-3 w-full shrink-0 sm:w-60"
                            labelClassName="text-[13px]"
                        >
                            <SearchInput
                                id="bill-due-alert-search"
                                value={search}
                                onChange={updateSearch}
                                placeholder={t('notification.bill_due_alerts.search_placeholder')}
                                ariaLabel={t('common.search')}
                                size="sm"
                            />
                        </FormField>
                    }
                />
            </PageContent>
        </>
    );
}
