import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { CalendarDays, CircleDollarSign, EyeIcon, FileCheck2, SearchIcon, Wallet, XIcon } from 'lucide-react';
import { ArrowDownToLine, ArrowUpFromLine, BookOpen, CircleCheck, CircleX, Clock3, Scale } from 'lucide-react';

import { BackButton } from '@/components/BackButton';
import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { FormDialog } from '@/components/FormDialog';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import type { Paginated } from '@/components/Pagination';
import { TableActionButton } from '@/components/TableActionButton';
import { DatePicker } from '@/components/ui/date-picker';
import { Card, CardContent } from '@/components/ui/card';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useReturnTo } from '@/hooks/useReturnTo';
import { useTranslation } from '@/hooks/useTranslation';
import { toolbarInputClass } from '@/components/data-table/styles';
import { TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import type { SupportedLocale } from '@/types';
import { formatDateTime } from '@/lib/utils';

type EntryBreakdown = {
    type: string;
    entries: number;
    credits: number;
    debits: number;
};

type LedgerEntryRow = {
    id: number;
    transaction_no: string;
    customer_id: number | null;
    customer: string | null;
    transaction_type: string;
    direction: 'credit' | 'debit';
    amount: number;
    balance_after: number;
    created_at: string;
    ledger_entries: LedgerLine[];
};

type LedgerLine = {
    id: number;
    line_no: number;
    created_at: string;
    account_code: string | null;
    account_name: string | null;
    customer: string | null;
    debit: string;
    credit: string;
    balance_after: string | null;
};

type EntryFilters = {
    search: string;
    type: string;
    direction: string;
};

type Props = {
    date: string;
    summary: {
        entries: number;
        credits: number;
        debits: number;
        net: number;
        completed_transactions: number;
        processing_transactions: number;
        review_transactions: number;
        failed_transactions: number;
    };
    breakdown: EntryBreakdown[];
    entries: Paginated<LedgerEntryRow>;
    filters: EntryFilters;
    filterOptions: {
        types: string[];
    };
};

const localeTags: Record<SupportedLocale, string> = {
    en: 'en-US',
    my: 'my-MM',
    zh: 'zh-CN',
};

function amount(value: number | string, locale: SupportedLocale): string {
    return `${new Intl.NumberFormat(localeTags[locale], { maximumFractionDigits: 2 }).format(Number(value))} ${TOP_UP_CARD_CURRENCY}`;
}

function transactionStatusHref(status: string, date: string): string {
    const query = new URLSearchParams({ status, from: date, to: date });

    return `/billing/transactions?${query.toString()}`;
}

function transactionHref(transactionNo: string): string {
    const query = new URLSearchParams({ search: transactionNo, open_transaction: transactionNo });

    return `/billing/transactions?${query.toString()}`;
}

export default function EodReportIndex({ date, summary, breakdown, entries, filters, filterOptions }: Props) {
    const { t, locale } = useTranslation();
    const returnTo = useReturnTo('/reports');
    const numberFormat = new Intl.NumberFormat(localeTags[locale]);
    const [selectedEntry, setSelectedEntry] = useState<LedgerEntryRow | null>(null);
    const [search, setSearch] = useState(filters.search);
    const searchDebounce = useRef<number | null>(null);
    const visitEntries = (nextFilters: EntryFilters, nextDate = date) => {
        router.get(
            '/reports/eod',
            {
                date: nextDate,
                search: nextFilters.search || undefined,
                type: nextFilters.type || undefined,
                direction: nextFilters.direction || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(searchDebounce.current ?? undefined);
        searchDebounce.current = window.setTimeout(() => visitEntries({ ...filters, search: value }), 300);
    };
    const updateFilter = (field: 'type' | 'direction', value: string) => {
        window.clearTimeout(searchDebounce.current ?? undefined);
        visitEntries({
            ...filters,
            search,
            [field]: value === 'all' ? '' : value,
        });
    };

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(
        () => () => {
            window.clearTimeout(searchDebounce.current ?? undefined);
        },
        [],
    );

    const metrics = [
        {
            label: t('eod_report.ledger_entries'),
            value: numberFormat.format(summary.entries),
            icon: BookOpen,
        },
        { label: t('eod_report.wallet_inflow'), value: amount(summary.credits, locale), icon: ArrowDownToLine },
        { label: t('eod_report.wallet_outflow'), value: amount(summary.debits, locale), icon: ArrowUpFromLine },
        { label: t('eod_report.net_movement'), value: amount(summary.net, locale), icon: Scale },
        {
            label: t('eod_report.completed_transactions'),
            value: numberFormat.format(summary.completed_transactions),
            icon: CircleCheck,
            statusColor: 'text-success',
            href: transactionStatusHref('completed', date),
        },
        {
            label: t('eod_report.failed_transactions'),
            value: numberFormat.format(summary.failed_transactions),
            icon: CircleX,
            statusColor: 'text-danger',
            href: transactionStatusHref('failed', date),
        },
        {
            label: t('eod_report.processing_transactions'),
            value: numberFormat.format(summary.processing_transactions),
            icon: Clock3,
            statusColor: 'text-blue-500',
            href: transactionStatusHref('processing', date),
        },
        {
            label: t('eod_report.review_transactions'),
            value: numberFormat.format(summary.review_transactions),
            icon: EyeIcon,
            statusColor: 'text-amber-400',
            href: transactionStatusHref('review', date),
        },
    ];

    const transactionTypeLabel = (type: string) => {
        const key = `transactions.types.${type}`;
        const translated = t(key);

        return translated === key ? type.replaceAll('_', ' ') : translated;
    };
    const entryColumns: DataTableColumn<LedgerEntryRow>[] = [
        {
            id: 'transaction_no',
            header: t('eod_report.transaction_no'),
            mobile: 'title',
            cell: (entry) => (
                <Link
                    href={transactionHref(entry.transaction_no)}
                    className="font-mono text-primary underline-offset-4 hover:underline"
                >
                    {entry.transaction_no}
                </Link>
            ),
        },
        {
            id: 'customer',
            header: t('eod_report.customer'),
            mobile: 'subtitle',
            cell: (entry) =>
                entry.customer && entry.customer_id ? (
                    <Link
                        href={`/customers/${entry.customer_id}`}
                        className="text-primary underline-offset-4 hover:underline"
                    >
                        {entry.customer}
                    </Link>
                ) : (
                    (entry.customer ?? '—')
                ),
            className: 'min-w-[200px] font-medium whitespace-normal break-words [overflow-wrap:anywhere]',
            headerClassName: 'min-w-[200px]',
        },
        {
            id: 'transaction_type',
            header: t('eod_report.transaction_type'),
            cell: (entry) => transactionTypeLabel(entry.transaction_type),
        },
        {
            id: 'direction',
            header: t('eod_report.direction'),
            cell: (entry) => t(`eod_report.${entry.direction}`),
        },
        {
            id: 'amount',
            header: t('eod_report.amount'),
            mobile: 'badge',
            className: 'tabular-nums',
            cell: (entry) => amount(entry.amount, locale),
        },
        {
            id: 'balance_after',
            header: t('eod_report.balance_after'),
            className: 'tabular-nums',
            cell: (entry) => amount(entry.balance_after, locale),
        },
        {
            id: 'created_at',
            header: t('eod_report.created_at'),
            mobile: 'meta',
            className: 'whitespace-nowrap text-xs text-muted-foreground',
            cell: (entry) => formatDateTime(entry.created_at),
        },
    ];
    const breakdownColumns: DataTableColumn<EntryBreakdown>[] = [
        {
            id: 'type',
            header: t('eod_report.transaction_type'),
            cell: (item) => transactionTypeLabel(item.type),
        },
        {
            id: 'entries',
            header: t('eod_report.entries'),
            className: 'tabular-nums',
            cell: (item) => numberFormat.format(item.entries),
        },
        {
            id: 'credits',
            header: t('eod_report.credits'),
            className: 'tabular-nums',
            cell: (item) => amount(item.credits, locale),
        },
        {
            id: 'debits',
            header: t('eod_report.debits'),
            className: 'tabular-nums',
            cell: (item) => amount(item.debits, locale),
        },
    ];
    const ledgerLineColumns: DataTableColumn<LedgerLine>[] = [
        {
            id: 'line_no',
            header: t('eod_report.line_no'),
            mobile: 'title',
            className: 'tabular-nums',
            cell: (line) => line.line_no,
        },
        {
            id: 'created_at',
            header: t('eod_report.entry_date'),
            mobile: 'meta',
            className: 'text-xs text-muted-foreground sm:whitespace-nowrap',
            cell: (line) => (
                <>
                    <span className="hidden sm:inline">{formatDateTime(line.created_at)}</span>
                    <span className="sm:hidden">
                        {formatDateTime(line.created_at)} · {t('eod_report.balance_after')}:{' '}
                        {line.balance_after === null ? '—' : amount(line.balance_after, locale)}
                    </span>
                </>
            ),
        },
        {
            id: 'account',
            header: t('eod_report.account'),
            cell: (line) => (
                <>
                    <span className="font-medium">{line.account_name ?? '—'}</span>
                    {line.account_code ? (
                        <span className="ml-1 text-muted-foreground">({line.account_code})</span>
                    ) : null}
                </>
            ),
        },
        {
            id: 'customer',
            header: t('eod_report.customer'),
            mobile: 'subtitle',
            cell: (line) => (
                <>
                    <span className="sm:hidden">
                        {line.account_name ?? '—'}
                        {line.account_code ? ` (${line.account_code})` : ''}
                        {' · '}
                    </span>
                    {line.customer ?? '—'}
                </>
            ),
            className: 'min-w-[200px] font-medium whitespace-normal break-words [overflow-wrap:anywhere]',
            headerClassName: 'min-w-[200px]',
        },
        {
            id: 'debit',
            header: t('eod_report.debit'),
            mobile: 'badge',
            className: 'tabular-nums',
            cell: (line) => (
                <>
                    <span className="hidden sm:inline">
                        {Number(line.debit) > 0 ? amount(line.debit, locale) : '—'}
                    </span>
                    <span className="sm:hidden">
                        {t('eod_report.debit')}: {Number(line.debit) > 0 ? amount(line.debit, locale) : '—'} ·{' '}
                        {t('eod_report.credit')}: {Number(line.credit) > 0 ? amount(line.credit, locale) : '—'}
                    </span>
                </>
            ),
        },
        {
            id: 'credit',
            header: t('eod_report.credit'),
            className: 'tabular-nums',
            cell: (line) => (Number(line.credit) > 0 ? amount(line.credit, locale) : '—'),
        },
        {
            id: 'balance_after',
            header: t('eod_report.balance_after'),
            className: 'tabular-nums',
            cell: (line) => (line.balance_after === null ? '—' : amount(line.balance_after, locale)),
        },
    ];

    return (
        <>
            <Head title={t('menu.eod_reports')} />
            <PageContent className="gap-3 lg:gap-3.5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageHeader title={t('menu.eod_reports')} description={t('menu.eod_reports_description')} />
                    <BackButton href={returnTo} />
                </div>

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <FormField
                        label={t('eod_report.date')}
                        htmlFor="eod-date"
                        icon={CalendarDays}
                        className="w-full sm:w-64 [&>div:last-child]:hidden"
                        labelClassName="text-[13px]"
                    >
                        <DatePicker
                            id="eod-date"
                            value={date}
                            onChange={(value) => {
                                window.clearTimeout(searchDebounce.current ?? undefined);
                                visitEntries({ ...filters, search }, value);
                            }}
                        />
                    </FormField>
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {metrics.map(({ label, value, icon: Icon, href, statusColor }) => {
                        const card = (
                            <Card className="gap-2 py-4">
                                <CardContent className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">{label}</p>
                                        <p
                                            className={`mt-2 break-words font-heading text-xl font-semibold tabular-nums ${statusColor ?? ''}`}
                                        >
                                            {value}
                                        </p>
                                    </div>
                                    <Icon className={`size-4 shrink-0 ${statusColor ?? 'text-primary'}`} />
                                </CardContent>
                            </Card>
                        );

                        return href ? (
                            <Link
                                key={label}
                                href={href}
                                className="block w-full cursor-pointer rounded-xl text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                {card}
                            </Link>
                        ) : (
                            <div key={label}>{card}</div>
                        );
                    })}
                </div>

                <DataTable
                    title={t('eod_report.breakdown')}
                    data={breakdown}
                    columns={breakdownColumns}
                    getRowId={(item) => item.type}
                    emptyLabel={t('eod_report.no_breakdown')}
                    showSearch={false}
                />

                <DataTable
                    title={t('eod_report.day_entries')}
                    data={entries.data}
                    columns={entryColumns}
                    getRowId={(entry) => String(entry.id)}
                    search={search}
                    onSearchChange={updateSearch}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('transactions.search')}
                                htmlFor="eod-transaction-search"
                                icon={SearchIcon}
                                rightSlot={
                                    search ? (
                                        <button
                                            type="button"
                                            aria-label={t('common.clear')}
                                            className="inline-flex size-6 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                                            onClick={() => updateSearch('')}
                                        >
                                            <XIcon className="size-3.5" strokeWidth={2} />
                                        </button>
                                    ) : undefined
                                }
                                className="w-full shrink-0 sm:w-60"
                                labelClassName="text-[13px]"
                            >
                                <Input
                                    id="eod-transaction-search"
                                    type="text"
                                    inputMode="search"
                                    autoComplete="off"
                                    value={search}
                                    onChange={(event) => updateSearch(event.target.value)}
                                    placeholder={t('eod_report.search_placeholder')}
                                    aria-label={t('eod_report.search_placeholder')}
                                    className={toolbarInputClass}
                                />
                            </FormField>
                            <FormField
                                label={t('transactions.type')}
                                htmlFor="eod-transaction-type"
                                className="w-full shrink-0 sm:w-45"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.type || 'all'}
                                    onValueChange={(value) => updateFilter('type', value)}
                                >
                                    <SelectTrigger id="eod-transaction-type">
                                        <SelectValue placeholder={t('transactions.type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        {filterOptions.types.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {transactionTypeLabel(type)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('transactions.direction')}
                                htmlFor="eod-transaction-direction"
                                className="w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.direction || 'all'}
                                    onValueChange={(value) => updateFilter('direction', value)}
                                >
                                    <SelectTrigger id="eod-transaction-direction">
                                        <SelectValue placeholder={t('transactions.direction')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        <SelectItem value="credit">{t('transactions.credit')}</SelectItem>
                                        <SelectItem value="debit">{t('transactions.debit')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                        </div>
                    }
                    pagination={entries}
                    paginationSummary={t('common.showing')
                        .replace(':from', String(entries.from ?? 0))
                        .replace(':to', String(entries.to ?? 0))
                        .replace(':total', String(entries.total))}
                    emptyLabel={t('eod_report.no_entries')}
                    showSearch={false}
                    directActions
                    actions={(entry) => (
                        <TableActionButton
                            label={t('eod_report.view_double_entries')}
                            icon={EyeIcon}
                            onClick={() => setSelectedEntry(entry)}
                            size="sm"
                        />
                    )}
                />

                <FormDialog
                    open={selectedEntry !== null}
                    onOpenChange={(open) => {
                        if (!open) setSelectedEntry(null);
                    }}
                    title={t('eod_report.double_entry_details')}
                    description={selectedEntry?.transaction_no}
                    icon={BookOpen}
                    size="2xl"
                >
                    {selectedEntry ? (
                        <div className="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5">
                            <div className="mb-3 grid gap-3 sm:grid-cols-2">
                                <div className="rounded-xl border border-border/60 bg-muted/20 p-3.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t('eod_report.debit_total')}
                                    </p>
                                    <p className="mt-1 text-sm font-semibold tabular-nums text-foreground">
                                        {amount(
                                            selectedEntry.ledger_entries
                                                .reduce((total, line) => total + Number(line.debit), 0)
                                                .toFixed(2),
                                            locale,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-xl border border-border/60 bg-muted/20 p-3.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t('eod_report.credit_total')}
                                    </p>
                                    <p className="mt-1 text-sm font-semibold tabular-nums text-foreground">
                                        {amount(
                                            selectedEntry.ledger_entries
                                                .reduce((total, line) => total + Number(line.credit), 0)
                                                .toFixed(2),
                                            locale,
                                        )}
                                    </p>
                                </div>
                            </div>
                            <DataTable
                                data={selectedEntry.ledger_entries}
                                columns={ledgerLineColumns}
                                getRowId={(line) => String(line.id)}
                                emptyLabel={t('eod_report.no_entries')}
                                showSearch={false}
                                className="h-auto min-h-0 shadow-none"
                            />
                        </div>
                    ) : null}
                </FormDialog>
            </PageContent>
        </>
    );
}
