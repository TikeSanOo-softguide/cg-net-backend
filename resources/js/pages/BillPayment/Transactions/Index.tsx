import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Head, router, Link } from '@inertiajs/react';
import {
    ArrowLeftRightIcon,
    BanknoteArrowUpIcon,
    CalendarIcon,
    EyeIcon,
    ReceiptTextIcon,
    RotateCcwIcon,
    SearchIcon,
    SlidersHorizontalIcon,
    WifiIcon,
    XIcon,
} from 'lucide-react';

import { BackButton } from '@/components/BackButton';
import { DataTable } from '@/components/DataTable';
import { CopyValueButton } from '@/components/CopyValueButton';
import { FormDialog } from '@/components/FormDialog';
import { WalletAdjustDialog } from '@/components/customer/WalletAdjustDialog';
import type { Paginated } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { StatCard } from '@/components/StatCard';
import { TableActionButton } from '@/components/TableActionButton';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { FormControl } from '@/components/ui/form-control';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import { useReturnTo } from '@/hooks/useReturnTo';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { toolbarInputClass } from '@/components/data-table/styles';
import { formControlStateClass } from '@/lib/form-control';
import { formatTopUpAmount, formatTopUpNumber, TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import { cn, formatDateTime, formatNumberWithCommas } from '@/lib/utils';
import { formatPhoneInternational } from '@/lib/phone';
import { navigationPushHeaders } from '@/lib/navigation-stack';

type Customer = {
    id: number;
    name: string;
    phone: string;
};

export type TransactionRow = {
    id: number;
    transaction_no: string;
    order_no: string | null;
    type: string;
    status: string;
    direction: 'credit' | 'debit' | null;
    amount: string;
    created_at: string | null;
    wallet_id: number;
    customer: Customer | null;
    actor_type: string | null;
    actor_id: number | null;
    actor_name: string | null;
    ip_address: string | null;
    user_agent: string | null;
    idempotency_key: string | null;
    reversal_of: string | null;
    reversal_of_note: string | null;
    related_transaction: { id: number; transaction_no: string } | null;
    note: string | null;
    resolved_by: number | null;
    resolved_by_name: string | null;
    resolved_at: string | null;
    wallet_entry: {
        type: string;
        balance_before: number;
        balance_after: number;
    } | null;
    related: {
        bill_payment_id: number | null;
        bill_payment_account: { status: string } | null;
        package_order_id: number | null;
        package_order_detail: { status: string } | null;
        top_up_card_serial_no: string | null;
    };
};

export type Filters = {
    customer_id: number | null;
    search: string;
    actor_type: string;
    type: string;
    status: string;
    direction: string;
    from: string;
    to: string;
};

export type TransactionsProps = {
    transactions: Paginated<TransactionRow>;
    filters: Filters;
    type_totals?: { type: string; amount: string }[];
    filterOptions: {
        actor_types: string[];
        types: string[];
        statuses: string[];
    };
    scope: 'global' | 'customer';
    return_to?: string | null;
};

type TransactionsTableProps = TransactionsProps & {
    baseUrl?: string;
    embeddedCustomer?: boolean;
};

function visitIndex(filters: Filters, baseUrl: string, embeddedCustomer = false, returnTo?: string) {
    router.get(
        baseUrl,
        {
            customer_id: embeddedCustomer ? undefined : filters.customer_id || undefined,
            search: filters.search || undefined,
            actor_type: filters.actor_type || undefined,
            type: filters.type || undefined,
            status: filters.status || undefined,
            direction: filters.direction || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
            transactions: embeddedCustomer ? 'all' : undefined,
            return_to: embeddedCustomer ? undefined : returnTo || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function transactionLabel(type: string, t: (key: string) => string): string {
    const key = `transactions.types.${type}`;
    const translated = t(key);

    return translated === key
        ? type.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
        : translated;
}

function actorLabel(actorType: string, t: (key: string) => string): string {
    const key = `transactions.actors.${actorType}`;
    const translated = t(key);

    return translated === key ? actorType : translated;
}

function transactionTypeIcon(type: string) {
    switch (type) {
        case 'topup':
            return BanknoteArrowUpIcon;
        case 'ftth_bill':
        case 'cg_bill':
            return ReceiptTextIcon;
        case 'wifi_package':
            return WifiIcon;
        case 'refund':
            return RotateCcwIcon;
        case 'adjustment':
            return SlidersHorizontalIcon;
        default:
            return ArrowLeftRightIcon;
    }
}

function DetailItem({
    label,
    value,
    href,
    copyable = false,
    format,
    mono = false,
    bold = true,
    className,
    secondary,
    status,
    headers,
}: {
    label: string;
    value: string | number | null | undefined;
    href?: string;
    copyable?: boolean;
    format?: 'phone';
    mono?: boolean;
    bold?: boolean;
    className?: string;
    secondary?: ReactNode;
    status?: string;
    headers?: Record<string, string>;
}) {
    return (
        <div className={cn('rounded-xl border border-border/60 bg-muted/20 p-3.5', className)}>
            <dt className="text-xs font-medium text-muted-foreground">{label}</dt>
            <dd
                className={cn('mt-1 break-words text-sm text-foreground', mono && 'font-mono', bold && 'font-semibold')}
            >
                <span className="flex items-center gap-1.5">
                    {status ? (
                        <StatusBadge status={status} />
                    ) : href && value !== null && value !== undefined && value !== '' ? (
                        <Link
                            href={href}
                            headers={headers}
                            className={cn(
                                'min-w-0 text-primary underline-offset-4 hover:underline',
                                bold && 'font-semibold',
                            )}
                        >
                            {value}
                        </Link>
                    ) : (
                        <span className={cn('min-w-0 break-words', bold && 'font-semibold')}>
                            {format === 'phone' ? formatPhoneInternational(String(value ?? '')) : value || '—'}
                        </span>
                    )}
                    {copyable && value !== null && value !== undefined && value !== '' ? (
                        <CopyValueButton value={String(value)} label={label} format={format} />
                    ) : null}
                </span>
                {secondary ? <span className="mt-1 block">{secondary}</span> : null}
            </dd>
        </div>
    );
}

export function TransactionsTable({
    transactions,
    filters,
    type_totals,
    filterOptions,
    scope,
    baseUrl = '/billing/transactions',
    embeddedCustomer = false,
}: TransactionsTableProps) {
    const { t } = useTranslation();
    const can = useCan();
    const returnTo = useReturnTo('');
    const [search, setSearch] = useState(filters.search);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [selected, setSelected] = useState<TransactionRow | null>(null);
    const [adjustOpen, setAdjustOpen] = useState(false);
    const [dateError, setDateError] = useState<string>();
    const debounce = useRef<number>(0);
    const transactionToOpen = new URLSearchParams(window.location.search).get('open_transaction');
    const canExport = can('system.export') && can(embeddedCustomer ? 'customers.view' : 'billing.view');
    const canAdjust = can('billing.adjust_balance');
    const canAdjustSelectedTransaction = Boolean(
        canAdjust && (selected?.status === 'completed' || selected?.status === 'failed'),
    );
    const displayedNote = selected?.note ?? (selected?.type === 'refund' ? selected.reversal_of_note : null);

    const closeTransactionDetails = () => {
        setSelected(null);

        const currentUrl = new URL(window.location.href);
        const hadOpenTransaction = currentUrl.searchParams.has('open_transaction');

        if (!hadOpenTransaction) {
            return;
        }

        currentUrl.searchParams.delete('open_transaction');
        router.visit(`${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}`, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => setFrom(filters.from), [filters.from]);
    useEffect(() => setTo(filters.to), [filters.to]);
    useEffect(() => {
        const transaction = transactions.data.find(
            (row) => row.transaction_no === transactionToOpen,
        );
        if (transaction) setSelected(transaction);
    }, [transactionToOpen, transactions.data]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(
            () => visitIndex({ ...filters, search: value }, baseUrl, embeddedCustomer, returnTo),
            300,
        );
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
        visitIndex({ ...filters, from: nextFrom, to: nextTo }, baseUrl, embeddedCustomer, returnTo);
    };

    const updateFilter = (field: 'actor_type' | 'type' | 'status' | 'direction', value: string) => {
        visitIndex({ ...filters, [field]: value === 'all' ? '' : value }, baseUrl, embeddedCustomer, returnTo);
    };

    const exportTransactions = () => {
        const query = new URLSearchParams();
        const exportFilters = {
            ...filters,
            search,
            from,
            to,
        };

        Object.entries(exportFilters).forEach(([key, value]) => {
            if (value) query.set(key, String(value));
        });

        const exportUrl = embeddedCustomer ? `${baseUrl}/transactions/export` : '/billing/transactions/export';
        window.location.href = `${exportUrl}?${query.toString()}`;
    };

    function transactionHref(transactionNo: string): string {
        const query = new URLSearchParams({ open_transaction: transactionNo });

        return `/billing/transactions?${query.toString()}`;
    }

    return (
        <>
            <StatCard
                items={filterOptions.types.map((type) => ({
                    key: type,
                    title: transactionLabel(type, t),
                    value: formatTopUpAmount(
                        formatNumberWithCommas(type_totals?.find((item) => item.type === type)?.amount ?? '0'),
                    ),
                    icon: transactionTypeIcon(type),
                }))}
                className="xl:grid-cols-3"
            />
            <DataTable
                data={transactions.data}
                getRowId={(row) => String(row.id)}
                search={scope === 'global' || embeddedCustomer ? search : undefined}
                onSearchChange={scope === 'global' || embeddedCustomer ? updateSearch : undefined}
                searchPlaceholder={t('transactions.search_placeholder')}
                showSearch={false}
                showExport={canExport}
                onExport={canExport ? exportTransactions : undefined}
                pagination={transactions}
                emptyLabel={t('transactions.empty')}
                directActions
                actions={(row) => (
                    <TableActionButton
                        label={t('common.view')}
                        icon={EyeIcon}
                        onClick={(event) => {
                            event.stopPropagation();
                            setSelected(row);
                        }}
                    />
                )}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <FormField
                            label={t('transactions.search')}
                            htmlFor="transaction-search"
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
                            className="w-full shrink-0 sm:w-60 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Input
                                type="text"
                                inputMode="search"
                                autoComplete="off"
                                value={search}
                                onChange={(event) => updateSearch(event.target.value)}
                                placeholder={t('transactions.search_placeholder')}
                                placeholderTooltip={true}
                                aria-label={t('transactions.search_placeholder')}
                                className={toolbarInputClass}
                            />
                        </FormField>
                        {scope === 'global' ? (
                            <>
                                <FormField
                                    label={t('transactions.actor_type')}
                                    htmlFor="transaction-actor"
                                    className="w-full shrink-0 sm:w-40 mr-3"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={filters.actor_type || 'all'}
                                        onValueChange={(value) => updateFilter('actor_type', value)}
                                    >
                                        <SelectTrigger id="transaction-actor" className={formControlStateClass('idle')}>
                                            <SelectValue placeholder={t('common.all')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('common.all')}</SelectItem>
                                            {filterOptions.actor_types.map((value) => (
                                                <SelectItem key={value} value={value}>
                                                    {actorLabel(value, t)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                            </>
                        ) : null}
                        <FormField
                            label={t('transactions.type')}
                            htmlFor="transaction-type"
                            className="w-full shrink-0 sm:w-45 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.type || 'all'}
                                onValueChange={(value) => updateFilter('type', value)}
                            >
                                <SelectTrigger id="transaction-type">
                                    <SelectValue placeholder={t('transactions.type')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('common.all')}</SelectItem>
                                    {filterOptions.types.map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {transactionLabel(value, t)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('transactions.direction')}
                            htmlFor="transaction-direction"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.direction || 'all'}
                                onValueChange={(value) => updateFilter('direction', value)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('transactions.direction')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('common.all')}</SelectItem>
                                    <SelectItem value="credit">{t('transactions.credit')}</SelectItem>
                                    <SelectItem value="debit">{t('transactions.debit')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('common.status')}
                            htmlFor="transaction-status"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.status || 'all'}
                                onValueChange={(value) => updateFilter('status', value)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('common.status')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('common.all')}</SelectItem>
                                    {filterOptions.statuses.map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {t(`status.${value}`)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <div className="flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row sm:flex-nowrap">
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="transaction-from"
                                error={dateError}
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="transaction-from"
                                    value={from}
                                    max={to || undefined}
                                    onChange={(value) => updateDate('from', value)}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="transaction-to"
                                error={dateError}
                                icon={CalendarIcon}
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="transaction-to"
                                    value={to}
                                    min={from || undefined}
                                    onChange={(value) => updateDate('to', value)}
                                />
                            </FormField>
                        </div>
                    </div>
                }
                columns={[
                    {
                        id: 'transaction_no',
                        header: t('transactions.number'),
                        mobile: 'title',
                        className: 'font-mono text-[12px]',
                        cell: (row) => (
                            <span className="flex items-center gap-1.5">
                                <span>{row.transaction_no}</span>
                                <CopyValueButton value={row.transaction_no} label={t('transactions.number')} />
                            </span>
                        ),
                    },
                    {
                        id: 'order_no',
                        header: t('transactions.order_no'),
                        className: 'font-mono text-[12px]',
                        cell: (row) => (
                            <span className="flex items-center gap-1.5">
                                <span>{row.order_no ?? '—'}</span>
                                {row.order_no ? (
                                    <CopyValueButton value={row.order_no} label={t('transactions.order_no')} />
                                ) : null}
                            </span>
                        ),
                    },
                    ...(!embeddedCustomer
                        ? [
                              {
                                  id: 'customer',
                                  header: t('transactions.customer'),
                                  className: 'min-w-[150px]',
                                  headerClassName: 'min-w-[150px]',
                                  mobile: 'subtitle' as const,
                                  cell: (row: TransactionRow) => (
                                      <span className="flex min-w-0 items-start">
                                          {row.customer ? (
                                              <Link
                                                  href={`/customers/${row.customer.id}`}
                                                  className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere] font-medium text-primary underline-offset-4 hover:underline"
                                              >
                                                  <span className="tabular-nums">{row.customer.name}</span>
                                              </Link>
                                          ) : (
                                              <span className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere]">
                                                  {t('ledger_health_report.unknown_customer')}
                                              </span>
                                          )}
                                      </span>
                                  ),
                              },
                          ]
                        : []),
                    {
                        id: 'type',
                        header: t('transactions.type'),
                        mobile: 'meta',
                        cell: (row) => transactionLabel(row.type, t),
                    },
                    {
                        id: 'direction',
                        header: t('transactions.direction'),
                        mobile: 'badge',
                        cell: (row) =>
                            row.direction ? (
                                <span
                                    className={cn(
                                        row.direction === 'credit' ? 'text-emerald-600' : 'text-red-600',
                                        'font-semibold',
                                    )}
                                >
                                    {t(`transactions.${row.direction}`)}
                                </span>
                            ) : (
                                '—'
                            ),
                    },
                    {
                        id: 'amount',
                        header: t('transactions.amount'),
                        className: 'tabular-nums',
                        cell: (row) => (
                            <span className="font-heading">
                                <span
                                    className={cn(
                                        row.direction === 'credit' ? 'text-emerald-600' : 'text-red-600',
                                        'tabular-nums text-[14px]',
                                    )}
                                >
                                    {formatTopUpNumber(row.amount)}
                                </span>
                                <span className="ml-1 text-[12px]">{TOP_UP_CARD_CURRENCY}</span>
                            </span>
                        ),
                    },
                    {
                        id: 'status',
                        header: t('common.status'),
                        mobile: 'badge',
                        cell: (row) => <StatusBadge status={row.status} />,
                    },
                    {
                        id: 'created_at',
                        header: t('common.created_at'),
                        className: 'text-muted-foreground text-[12px]',
                        cell: (row) => formatDateTime(row.created_at),
                    },
                ]}
            />
            <FormDialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) closeTransactionDetails();
                }}
                title={t('transactions.detail')}
                description={t('transactions.detail_description')}
                icon={ArrowLeftRightIcon}
                size="xl"
            >
                {selected ? (
                    <div className="flex min-h-0 flex-1 flex-col">
                        <div className="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5">
                            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <DetailItem
                                    label={t('transactions.number')}
                                    value={selected.transaction_no}
                                    copyable
                                    mono
                                />
                                {selected.type === 'ftth_bill' ||
                                selected.type === 'cg_bill' ||
                                selected.type === 'wifi_package' ? (
                                    <DetailItem
                                        label={t('transactions.order_no')}
                                        value={selected.order_no}
                                        copyable
                                        mono
                                    />
                                ) : null}
                                {selected.type === 'topup' ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.top_up_card_serial_no')}
                                        value={selected.related.top_up_card_serial_no}
                                        copyable
                                        mono
                                    />
                                ) : null}
                                {selected.type === 'refund' ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.reversal_of')}
                                        value={selected.reversal_of}
                                        href={selected.reversal_of ? transactionHref(selected.reversal_of) : undefined}
                                        headers={navigationPushHeaders}
                                        copyable
                                        mono
                                    />
                                ) : null}
                                {selected.type === 'adjustment' ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.related_transaction')}
                                        value={selected.related_transaction?.transaction_no}
                                        href={
                                            selected.related_transaction
                                                ? transactionHref(selected.related_transaction.transaction_no)
                                                : undefined
                                        }
                                        headers={navigationPushHeaders}
                                        copyable
                                        mono
                                    />
                                ) : null}
                                <DetailItem
                                    label={t('common.status')}
                                    value={null}
                                    status={selected.status}
                                    className={
                                        selected.type === 'ftth_bill' ||
                                        selected.type === 'cg_bill' ||
                                        selected.type === 'wifi_package'
                                            ? undefined
                                            : 'sm:col-span-2'
                                    }
                                />
                                {selected.type === 'ftth_bill' || selected.type === 'cg_bill' ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.bill_payment_id')}
                                        value={selected.related.bill_payment_id}
                                        href={
                                            selected.related.bill_payment_id
                                                ? `/billing/bill-payments?${new URLSearchParams({
                                                      payment_id: String(selected.related.bill_payment_id),
                                                  }).toString()}`
                                                : undefined
                                        }
                                        copyable
                                        mono
                                        secondary={
                                            selected.related.bill_payment_account ? (
                                                <StatusBadge
                                                    status={selected.related.bill_payment_account.status}
                                                    className="font-sans text-xs font-normal text-muted-foreground"
                                                />
                                            ) : null
                                        }
                                    />
                                ) : null}
                                {selected.type === 'wifi_package' ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.package_order_id')}
                                        value={selected.related.package_order_id}
                                        href={
                                            selected.related.package_order_id
                                                ? packageOrderHref(selected.related.package_order_id)
                                                : undefined
                                        }
                                        copyable
                                        mono
                                        secondary={
                                            selected.related.package_order_detail ? (
                                                <StatusBadge
                                                    status={selected.related.package_order_detail.status}
                                                    className="font-sans text-xs font-normal text-muted-foreground"
                                                />
                                            ) : null
                                        }
                                    />
                                ) : null}
                                <DetailItem
                                    label={t('transactions.actor_type')}
                                    value={selected.actor_type ? actorLabel(selected.actor_type, t) : null}
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.actor_id')}
                                    value={
                                        selected.actor_type === 'system'
                                            ? null
                                            : selected.actor_type === 'admin' &&
                                                selected.actor_id !== null &&
                                                selected.actor_name
                                              ? `${selected.actor_id} (${selected.actor_name})`
                                              : selected.actor_id
                                    }
                                />
                                <DetailItem label={t('transactions.customer')} value={selected.customer?.name} />
                                <DetailItem
                                    label={t('transactions.detail_fields.customer_phone')}
                                    value={selected.customer?.phone}
                                    copyable
                                    format="phone"
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.wallet_id')}
                                    value={selected.wallet_id}
                                    copyable
                                    mono
                                />
                                <DetailItem label={t('transactions.type')} value={transactionLabel(selected.type, t)} />
                                <DetailItem
                                    label={t('transactions.direction')}
                                    value={selected.direction ? t(`transactions.${selected.direction}`) : null}
                                />
                                <DetailItem
                                    label={t('transactions.amount')}
                                    value={formatTopUpAmount(selected.amount)}
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.balance_before')}
                                    value={formatTopUpAmount(selected.wallet_entry?.balance_before ?? '')}
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.balance_after')}
                                    value={formatTopUpAmount(selected.wallet_entry?.balance_after ?? '')}
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.idempotency_key')}
                                    value={selected.idempotency_key}
                                />
                                <DetailItem
                                    label={t('common.created_at')}
                                    value={formatDateTime(selected.created_at)}
                                />
                                {selected.resolved_by !== null ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.resolved_by')}
                                        value={
                                            selected.resolved_by_name
                                                ? `${selected.resolved_by} (${selected.resolved_by_name})`
                                                : selected.resolved_by
                                        }
                                    />
                                ) : null}
                                {selected.resolved_at ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.resolved_at')}
                                        value={formatDateTime(selected.resolved_at)}
                                    />
                                ) : null}
                                {displayedNote ? (
                                    <DetailItem
                                        label={
                                            selected.type === 'adjustment'
                                                ? t('transactions.detail_fields.adjustment_reason')
                                                : selected.type === 'refund'
                                                  ? t('transactions.detail_fields.refund_reason')
                                                  : t('transactions.detail_fields.resolution_reason')
                                        }
                                        value={displayedNote}
                                        className="sm:col-span-2"
                                    />
                                ) : null}
                                <DetailItem
                                    label={t('transactions.detail_fields.ip_address')}
                                    value={selected.ip_address}
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.device')}
                                    value={selected.user_agent}
                                />
                            </dl>
                        </div>
                        {canAdjustSelectedTransaction && selected?.customer ? (
                            <div className="flex shrink-0 justify-end border-t border-border/70 px-4 py-3 sm:px-5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                                    onClick={() => setAdjustOpen(true)}
                                >
                                    {t('customers.wallet_adjust.action')}
                                </Button>
                            </div>
                        ) : null}
                    </div>
                ) : null}
            </FormDialog>

            {canAdjustSelectedTransaction && selected?.customer ? (
                <WalletAdjustDialog
                    open={adjustOpen}
                    onOpenChange={setAdjustOpen}
                    customerId={selected.customer.id}
                    source="transactions"
                    relatedTransaction={{
                        id: selected.id,
                        transaction_no: selected.transaction_no,
                    }}
                />
            ) : null}
        </>
    );
}

function packageOrderHref(packageOrderId: number): string {
    const query = new URLSearchParams({
        open_package_order: String(packageOrderId),
    });

    return `/billing/package-orders?${query.toString()}`;
}

export default function TransactionsIndex(props: TransactionsProps) {
    const { t } = useTranslation();
    const returnTo = useReturnTo('');

    return (
        <>
            <Head title={t('menu.transactions')} />
            <PageContent>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageHeader title={t('menu.transactions')} description={t('transactions.description')} />
                    {returnTo ? <BackButton href={returnTo} /> : null}
                </div>
                <TransactionsTable {...props} />
            </PageContent>
        </>
    );
}
