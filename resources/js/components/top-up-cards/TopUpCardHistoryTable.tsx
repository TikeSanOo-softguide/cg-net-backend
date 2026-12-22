import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BanIcon, CalendarIcon, CircleDotIcon, EyeIcon } from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { DataTable } from '@/components/DataTable';
import { FormDialog } from '@/components/FormDialog';
import type { Paginated } from '@/components/Pagination';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { FormControl } from '@/components/ui/form-control';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { SearchInput } from '@/components/SearchInput';
import { toast } from '@/hooks/use-toast';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import {
    CardHistoryFilters,
    formatTopUpAmount,
    formatTopUpDateTime,
    type TopUpCardRow,
} from '@/lib/top-up-cards';
import { TopUpCardPinCell } from '@/components/top-up-cards/TopUpCardPinCell';
import { formatDate } from '@/lib/utils';
import { DatePicker } from '../ui/date-picker';
import { SearchableSelect } from '../SearchableSelect';
import { CopyValueButton } from '../CopyValueButton';
import { FormField } from '../ui/form-field';

type TopUpCardHistoryProps = {
    cards: Paginated<TopUpCardRow>;
    canViewPins: boolean;
    amounts: string[];
    batches: {
        id: number;
        batch_no: string;
    }[];
    offices: {
        id: number;
        name: string;
        code: string;
    }[];
    filters: CardHistoryFilters;
    search: string;
    loading?: boolean;
    onSearchChange: (value: string) => void;
    onFilter: (next: CardHistoryFilters) => void;
    onExportStatusChange: (status: CardHistoryExportStatus | null) => void;
};

type CardHistoryExportJob = {
    id: string;
    status: 'queued' | 'processing' | 'completed' | 'failed';
    processed: number;
    total: number | null;
};

export type CardHistoryExportStatus = {
    processing: boolean;
    processed: number;
    total: number | null;
};

function isCardHistoryExportJob(payload: unknown): payload is CardHistoryExportJob {
    if (typeof payload !== 'object' || payload === null) {
        return false;
    }

    return (
        'id' in payload &&
        typeof payload.id === 'string' &&
        'status' in payload &&
        ['queued', 'processing', 'completed', 'failed'].includes(String(payload.status)) &&
        'processed' in payload &&
        typeof payload.processed === 'number' &&
        'total' in payload &&
        (typeof payload.total === 'number' || payload.total === null)
    );
}

const exportStorageKey = 'top-up-card-history-export';

export function TopUpCardHistoryTable({
    cards,
    canViewPins,
    amounts,
    batches,
    offices,
    filters,
    search,
    loading = false,
    onSearchChange,
    onFilter,
    onExportStatusChange,
}: TopUpCardHistoryProps) {
    const { t } = useTranslation();
    const can = useCan();
    const canExport = can('system.export');
    const [blocking, setBlocking] = useState<TopUpCardRow | null>(null);
    const [viewing, setViewing] = useState<TopUpCardRow | null>(null);
    const [exportJob, setExportJob] = useState<CardHistoryExportJob | null>(null);
    const [exportStarting, setExportStarting] = useState(false);
    const exportPollInFlight = useRef(false);
    const exportPollErrorShown = useRef(false);
    const exportDownloadStarted = useRef(false);

    useEffect(() => {
        const id = window.sessionStorage.getItem(exportStorageKey);

        if (id) {
            setExportJob({ id, status: 'queued', processed: 0, total: null });
        }
    }, []);

    useEffect(() => {
        if (!exportJob || !['queued', 'processing'].includes(exportJob.status)) {
            return;
        }

        let active = true;
        const pollExport = async () => {
            if (exportPollInFlight.current || document.hidden) {
                return;
            }

            exportPollInFlight.current = true;

            try {
                const response = await fetch(`/top-up-cards/card-history/export/${exportJob.id}/status`, {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const payload = await response.json().catch(() => null);

                if (response.status === 404) {
                    window.sessionStorage.removeItem(exportStorageKey);
                    if (active) {
                        setExportJob({ ...exportJob, status: 'failed' });
                    }

                    return;
                }

                if (!response.ok || !isCardHistoryExportJob(payload)) {
                    throw new Error(payload?.message ?? t('top_up_cards.history_export_failed'));
                }

                exportPollErrorShown.current = false;
                if (active) {
                    setExportJob(payload);
                }
            } catch {
                if (active && !exportPollErrorShown.current) {
                    toast({
                        title: t('toast.error'),
                        description: t('top_up_cards.history_export_status_error'),
                    });
                    exportPollErrorShown.current = true;
                }
            } finally {
                exportPollInFlight.current = false;
            }
        };

        void pollExport();
        const interval = window.setInterval(pollExport, 2000);

        return () => {
            active = false;
            window.clearInterval(interval);
        };
    }, [exportJob?.id, exportJob?.status, t]);

    useEffect(() => {
        if (!exportJob) {
            return;
        }

        if (exportJob.status === 'completed' && !exportDownloadStarted.current) {
            exportDownloadStarted.current = true;
            window.sessionStorage.removeItem(exportStorageKey);
            window.location.assign(`/top-up-cards/card-history/export/${exportJob.id}/download`);
        } else if (exportJob.status === 'failed') {
            window.sessionStorage.removeItem(exportStorageKey);
            toast({
                title: t('toast.error'),
                description: t('top_up_cards.history_export_failed'),
            });
        }
    }, [exportJob?.id, exportJob?.status, t]);

    const startExport = async () => {
        if (exportStarting || exportJob?.status === 'queued' || exportJob?.status === 'processing') {
            return;
        }

        setExportStarting(true);

        try {
            const xsrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
            const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length)) : '';
            const response = await fetch('/top-up-cards/card-history/export', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
                body: JSON.stringify({
                    ...filters,
                    batch: filters.batch || 'all',
                }),
            });
            const payload = await response.json().catch(() => null);

            if (!response.ok || typeof payload?.id !== 'string') {
                throw new Error(payload?.message ?? t('top_up_cards.history_export_failed'));
            }

            exportDownloadStarted.current = false;
            exportPollErrorShown.current = false;
            window.sessionStorage.setItem(exportStorageKey, payload.id);
            setExportJob({
                id: payload.id,
                status: 'queued',
                processed: 0,
                total: null,
            });
            toast({
                variant: 'success',
                title: t('toast.success'),
                description: t('top_up_cards.history_export_started'),
            });
        } catch (error) {
            toast({
                title: t('toast.error'),
                description: error instanceof Error ? error.message : t('top_up_cards.history_export_failed'),
            });
        } finally {
            setExportStarting(false);
        }
    };

    const exportInProgress = exportStarting || exportJob?.status === 'queued' || exportJob?.status === 'processing';

    useEffect(() => {
        onExportStatusChange(
            exportInProgress
                ? {
                      processing: exportJob?.status === 'processing',
                      processed: exportJob?.processed ?? 0,
                      total: exportJob?.total ?? null,
                  }
                : null,
        );
    }, [exportInProgress, exportJob?.processed, exportJob?.status, exportJob?.total, onExportStatusChange]);

    useEffect(() => () => onExportStatusChange(null), [onExportStatusChange]);

    const batchOptions = React.useMemo(
        () => [
            {
                value: '',
                label: t('top_up_cards.office.all_batches'),
            },
            ...batches.map((batch) => ({
                value: String(batch.id),
                label: batch.batch_no,
            })),
        ],
        [batches],
    );

    const sortedOffices = React.useMemo(
        () =>
            [...offices].sort(
                (left, right) => Number(left.code) - Number(right.code) || left.name.localeCompare(right.name),
            ),
        [offices],
    );

    const handleSelect = (value: string) => {
        router.get(
            '/top-up-cards/card-history',
            {
                ...filters,
                batch: value,
            },
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    return (
        <>
            <DataTable
                data={cards.data}
                getRowId={(row) => String(row.id)}
                loading={loading}
                search={search}
                onSearchChange={onSearchChange}
                searchPlaceholder={t('top_up_cards.search_placeholder')}
                showSearch={false}
                emptyLabel={t('top_up_cards.empty_table')}
                sort={filters.sort}
                direction={filters.direction}
                pagination={cards}
                showExport={canExport && !exportInProgress}
                onExport={canExport && !exportInProgress ? startExport : undefined}
                onSort={(column) => {
                    const nextDirection = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
                    onFilter({ ...filters, sort: column, direction: nextDirection });
                }}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <FormField
                            label={t('top_up_cards.search_placeholder')}
                            htmlFor="serial-search"
                            className="w-full shrink-0 sm:w-50 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <SearchInput
                                id="serial-search"
                                value={search}
                                onChange={onSearchChange}
                                placeholder={t('top_up_cards.search_placeholder')}
                                size="sm"
                            />
                        </FormField>
                        <FormField
                            label={t('top_up_cards.batch_no')}
                            htmlFor="batch"
                            className="w-full shrink-0 sm:w-50 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <SearchableSelect
                                value={String(filters.batch ?? '')}
                                onValueChange={handleSelect}
                                options={batchOptions}
                                placeholder={t('top_up_cards.office.all_batches')}
                                searchPlaceholder={t('top_up_cards.batch_no') as string}
                                className="w-full"
                            />
                        </FormField>
                        <FormField
                            label={t('top_up_cards.point_value')}
                            htmlFor="amount"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.amount || 'all'}
                                onValueChange={(value) =>
                                    onFilter({ ...filters, amount: value === 'all' ? '' : value })
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder={t('top_up_cards.point_value')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('top_up_cards.office.all_points')}</SelectItem>
                                    {amounts.map((amount) => (
                                        <SelectItem key={amount} value={String(amount)}>
                                            {formatTopUpAmount(amount)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('top_up_cards.office.title')}
                            htmlFor="office"
                            className="w-full shrink-0 sm:w-50 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.office || 'all'}
                                onValueChange={(value) =>
                                    onFilter({
                                        ...filters,
                                        office: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder={t('top_up_cards.office.all_offices')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('top_up_cards.office.all_offices')}</SelectItem>

                                    {sortedOffices.map((office) => (
                                        <SelectItem key={office.id} value={String(office.id)}>
                                            {office.code} : {office.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('common.status')}
                            htmlFor="status"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.status || 'all'}
                                onValueChange={(value) =>
                                    onFilter({ ...filters, status: value === 'all' ? '' : value })
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder={t('top_up_cards.office.all_status')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('top_up_cards.office.all_status')}</SelectItem>
                                    <SelectItem value="pending">{t('top_up_cards.statuses.pending')}</SelectItem>
                                    <SelectItem value="active">{t('top_up_cards.statuses.active')}</SelectItem>
                                    <SelectItem value="used">{t('top_up_cards.statuses.used')}</SelectItem>
                                    <SelectItem value="blocked">{t('top_up_cards.statuses.blocked')}</SelectItem>
                                    <SelectItem value="expired">{t('top_up_cards.statuses.expired')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('top_up_cards.from_date')}
                            htmlFor="from"
                            icon={CalendarIcon}
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                value={filters.from}
                                onChange={(value) => onFilter({ ...filters, from: value })}
                            />
                        </FormField>
                        <FormField
                            label={t('top_up_cards.to_date')}
                            htmlFor="to"
                            icon={CalendarIcon}
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                value={filters.to}
                                min={filters.from || undefined}
                                onChange={(value) => onFilter({ ...filters, to: value })}
                            />
                        </FormField>
                    </div>
                }
                columns={[
                    {
                        id: 'serial_no',
                        header: t('top_up_cards.serial_no'),
                        mobile: 'title',
                        className: 'font-mono text-[12px]',
                        cell: (row) => row.serial_no,
                    },
                    ...(canViewPins
                        ? [
                              {
                                  id: 'pin',
                                  header: t('top_up_cards.pin'),
                                  className: 'font-mono text-[12px] whitespace-nowrap',
                                  cell: (row: TopUpCardRow) => (
                                      <TopUpCardPinCell key={row.id} id={row.id} pin={row.pin ?? null} />
                                  ),
                              },
                          ]
                        : []),
                    {
                        id: 'amount',
                        header: t('top_up_cards.point_value'),
                        mobile: 'meta',
                        cell: (row) => formatTopUpAmount(row.amount),
                    },
                    {
                        id: 'batch_no',
                        header: t('top_up_cards.batch_no'),
                        cell: (row) => row.batch_no ?? '—',
                    },
                    {
                        id: 'office',
                        header: t('top_up_cards.office.title'),
                        cell: (row) => `${row.office?.name || '—'}`,
                    },
                    {
                        id: 'status',
                        header: t('common.status'),
                        mobile: 'badge',
                        cell: (row) => (
                            <StatusBadge status={row.status} translationPrefix="top_up_cards.statuses" />
                        ),
                    },
                    {
                        id: 'activated_at',
                        header: t('top_up_cards.activated_at'),
                        className: 'text-muted-foreground',
                        cell: (row) => formatDate(row.activated_at) ?? '—',
                    },
                    {
                        id: 'expires_at',
                        header: t('top_up_cards.expires_at'),
                        className: 'text-muted-foreground',
                        cell: (row) => formatDate(row.expires_at) ?? '—',
                    },
                ]}
                actions={(row) => (
                    <>
                        <TableActionButton
                            label={t('top_up_cards.redemption')}
                            icon={EyeIcon}
                            onClick={(event) => {
                                event.stopPropagation();
                                setViewing(row);
                            }}
                        />
                        {can('top-up-cards.update') && row.status === 'active' ? (
                            <TableActionButton
                                label={t('top_up_cards.block')}
                                icon={BanIcon}
                                tone="danger"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    setBlocking(row);
                                }}
                            />
                        ) : null}
                    </>
                )}
            />
            <ConfirmDialog
                open={blocking !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setBlocking(null);
                    }
                }}
                title={t('top_up_cards.block_title')}
                description={t('top_up_cards.block_description')}
                destructive
                confirmLabel={t('top_up_cards.block')}
                onConfirm={() => {
                    if (!blocking) {
                        return;
                    }

                    router.patch(
                        `/top-up-cards/${blocking.id}/block`,
                        {},
                        {
                            preserveScroll: true,
                            onFinish: () => setBlocking(null),
                        },
                    );
                }}
            />

            <FormDialog
                open={viewing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setViewing(null);
                    }
                }}
                title={t('top_up_cards.detail')}
                description={t('top_up_cards.description')}
                icon={EyeIcon}
                size="xl"
            >
                {viewing ? (
                    <div className="px-6 py-5 space-y-6">
                        <div className="flex items-center justify-between rounded-lg bg-muted/50 p-4 border border-border/50">
                            <div>
                                <span className="text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                    {t('top_up_cards.amount')}
                                </span>
                                <div className="text-2xl font-bold tracking-tight text-foreground mt-0.5">
                                    {formatTopUpAmount(viewing.amount)}
                                </div>
                            </div>
                            <div>
                                <span className="text-xs font-medium text-muted-foreground uppercase tracking-wider block mb-1">
                                    {t('common.status')}
                                </span>
                                <StatusBadge status={viewing.status} translationPrefix="top_up_cards.statuses" />
                            </div>
                        </div>

                        <div className="space-y-4">
                            <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-[13px]">
                                <div className="space-y-1">
                                    <dt className="text-muted-foreground">{t('top_up_cards.transaction_no')}</dt>
                                    <dd className="font-medium text-foreground">
                                        {viewing.transaction_no && can('billing.menu') ? (
                                            <Link
                                                href={transactionHref(viewing.transaction_no)}
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                {viewing.transaction_no}
                                            </Link>
                                        ) : (
                                            (viewing.transaction_no ?? '—')
                                        )}
                                        {viewing.transaction_no && (
                                            <CopyValueButton
                                                value={viewing.transaction_no}
                                                label={t('top_up_cards.transaction_no')}
                                            />
                                        )}
                                    </dd>
                                </div>
                                <div className="space-y-1">
                                    <dt className="text-muted-foreground">{t('top_up_cards.batch_no')}</dt>
                                    <dd className="font-medium text-foreground">{viewing.batch_no ?? '—'}</dd>
                                </div>
                                <div className="space-y-1">
                                    <dt className="text-muted-foreground">{t('top_up_cards.activated_at')}</dt>
                                    <dd className="font-medium text-foreground">
                                        {formatDate(viewing.activated_at) ?? '—'}
                                    </dd>
                                </div>
                                <div className="space-y-1">
                                    <dt className="text-muted-foreground">{t('top_up_cards.expires_at')}</dt>
                                    <dd className="font-medium text-foreground">
                                        {formatDate(viewing.expires_at) ?? '—'}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        {viewing.status === 'used' ? (
                            <>
                                <hr className="border-border/60" />

                                <div className="space-y-4">
                                    <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-[13px]">
                                        <div className="space-y-1">
                                            <dt className="text-muted-foreground">{t('top_up_cards.redeemed_by')}</dt>
                                            <dd className="font-medium text-foreground">
                                                {viewing.redeemed_by ?? '—'}
                                            </dd>
                                        </div>
                                        <div className="space-y-1">
                                            <dt className="text-muted-foreground">{t('top_up_cards.redeemed_at')}</dt>
                                            <dd className="font-medium text-foreground">
                                                {formatTopUpDateTime(viewing.redeemed_at)}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            </>
                        ) : null}
                    </div>
                ) : null}
            </FormDialog>
        </>
    );
}

function transactionHref(transactionNo: string): string {
    const query = new URLSearchParams({
        search: transactionNo,
        open_transaction: transactionNo,
        return_to: `${window.location.pathname}${window.location.search}`,
    });

    return `/billing/transactions?${query.toString()}`;
}
