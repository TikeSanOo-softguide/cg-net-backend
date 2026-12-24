import { useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarIcon, CheckCircle2Icon, EyeIcon, ReceiptIcon, RotateCcwIcon } from 'lucide-react';

import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { BackButton } from '@/components/BackButton';
import { FormDialog } from '@/components/FormDialog';
import { SearchableSelect } from '@/components/SearchableSelect';
import { SearchInput } from '@/components/SearchInput';
import type { Paginated } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { CopyValueButton } from '@/components/CopyValueButton';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { ReviewActionDialog, type ReviewAction } from '@/components/transactions/ReviewActionDialog';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/useTranslation';
import { useCan } from '@/hooks/useCan';
import { useReturnTo } from '@/hooks/useReturnTo';
import { formatTopUpAmount } from '@/lib/top-up-cards';
import { cn, formatDateTime } from '@/lib/utils';
import { formatPhoneInternational } from '@/lib/phone';

type BillPaymentRow = {
    id: number;
    notification_unread: boolean;
    ledger_transaction_id: number;
    transaction_no: string | null;
    amount: number | null;
    customer_id: number | null;
    customer_name: string | null;
    customer_phone: string | null;
    broadband_account_number: string | null;
    package: string | null;
    order_no: string | null;
    service_type: string | null;
    product_id: string | null;
    product_price: string | null;
    snapshot: Record<string, unknown> | null;
    remark: string | null;
    ledger_note: string | null;
    resolved_by: number | null;
    resolved_by_name: string | null;
    resolved_at: string | null;
    status: string;
    external_response: unknown;
    created_at: string | null;
    confirmed_at: string | null;
};

type Filters = {
    search: string;
    status: string;
    service_type: string;
    product_id: string;
    payment_id: number;
    from: string;
    to: string;
};

type ProductFilterOption = {
    id: number;
    type: string;
    product_id: string;
    sort_order: number;
    product_name: string;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
};

const productTypeOrder: Record<string, number> = {
    FTTH: 0,
    CG: 1,
    'CG Router': 1,
};

type Props = {
    payments: Paginated<BillPaymentRow>;
    filters: Filters;
    statuses: string[];
    products: ProductFilterOption[];
    return_to?: string | null;
};

function transactionHref(transactionNo: string): string {
    const query = new URLSearchParams({
        search: transactionNo,
        open_transaction: transactionNo,
        return_to: `${window.location.pathname}${window.location.search}`,
    });

    return `/billing/transactions?${query.toString()}`;
}

function localizedProductName(product: ProductFilterOption, locale: string): string {
    const originalName = product.product_name.trim();
    const localizedName =
        locale === 'my' ? product.product_name_my : locale === 'zh' ? product.product_name_zh : product.product_name_en;
    const trimmedLocalizedName = localizedName?.trim();

    return trimmedLocalizedName && trimmedLocalizedName !== originalName
        ? `${originalName} (${trimmedLocalizedName})`
        : originalName || product.product_id;
}

export default function BillPaymentIndex({ payments, filters, statuses, products }: Props) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const returnTo = useReturnTo('');
    const sortedProducts = [...products].sort(
        (left, right) =>
            (productTypeOrder[left.type] ?? 2) - (productTypeOrder[right.type] ?? 2) ||
            left.sort_order - right.sort_order ||
            left.id - right.id,
    );
    const productOptions = [
        { value: 'all', label: t('common.all') },
        ...sortedProducts.map((product) => ({
            value: product.product_id,
            label: localizedProductName(product, locale),
        })),
    ];
    const [search, setSearch] = useState(filters.search);
    const [selectedPayment, setSelectedPayment] = useState<BillPaymentRow | null>(null);
    const debounce = useRef<number>(0);
    const markedReadPaymentIds = useRef(new Set<number>());

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => {
        if (filters.payment_id <= 0) return;

        const payment = payments.data.find((row) => row.id === filters.payment_id);
        if (!payment) return;

        setSelectedPayment(payment);
    }, [filters.payment_id, payments.data]);
    useEffect(() => {
        if (!selectedPayment?.notification_unread || markedReadPaymentIds.current.has(selectedPayment.id)) {
            return;
        }

        markedReadPaymentIds.current.add(selectedPayment.id);
        router.put(
            `/dashboard/notifications/reference/bill_payment/${selectedPayment.id}/read`,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => markedReadPaymentIds.current.delete(selectedPayment.id),
            },
        );
    }, [selectedPayment?.id, selectedPayment?.notification_unread]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const closePaymentDetails = () => {
        setSelectedPayment(null);

        const currentUrl = new URL(window.location.href);
        if (!currentUrl.searchParams.has('payment_id')) {
            return;
        }

        currentUrl.searchParams.delete('payment_id');
        router.visit(`${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}`, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const visit = (next: Partial<Filters>) => {
        window.clearTimeout(debounce.current);
        router.get(
            '/billing/bill-payments',
            {
                search: (next.search ?? search) || undefined,
                status: (next.status ?? filters.status) || undefined,
                service_type: (next.service_type ?? filters.service_type) || undefined,
                product_id: (next.product_id ?? filters.product_id) || undefined,
                payment_id: next.payment_id || undefined,
                from: (next.from ?? filters.from) || undefined,
                to: (next.to ?? filters.to) || undefined,
                return_to: returnTo || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit({ search: value }), 300);
    };

    const exportPayments = () => {
        const query = new URLSearchParams();
        Object.entries(filters).forEach(([key, value]) => {
            if (value) query.set(key, String(value));
        });
        window.location.href = `/billing/bill-payments/export?${query.toString()}`;
    };

    const columns: DataTableColumn<BillPaymentRow>[] = [
        {
            id: 'transaction_no',
            header: t('transactions.number'),
            cell: (payment) =>
                payment.transaction_no ? (
                    <Link
                        href={transactionHref(payment.transaction_no)}
                        className="font-mono text-xs text-primary underline-offset-4 hover:underline"
                    >
                        {payment.transaction_no}
                    </Link>
                ) : (
                    '—'
                ),
        },
        {
            id: 'order_no',
            header: t('transactions.order_no'),
            cell: (payment) =>
                payment.order_no ? (
                    <span className="flex items-center gap-1.5 font-mono text-xs">
                        {payment.order_no}
                        <CopyValueButton value={payment.order_no} label={t('transactions.order_no')} />
                    </span>
                ) : (
                    '—'
                ),
        },

        {
            id: 'customer',
            header: t('transactions.customer'),
            className: 'min-w-[150px]',
            headerClassName: 'min-w-[150px]',
            cell: (payment) => (
                <span className="flex min-w-0 items-start">
                    {payment.customer_id && payment.customer_name ? (
                        <Link
                            href={`/customers/${payment.customer_id}`}
                            className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere] text-primary underline-offset-4 hover:underline"
                        >
                            {payment.customer_name}
                        </Link>
                    ) : (
                        <span className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere]">
                            {payment.customer_name || '—'}
                        </span>
                    )}
                </span>
            ),
        },
        {
            id: 'account',
            header: t('customers.account_number'),
            cell: (payment) => payment.broadband_account_number || '—',
        },
        {
            id: 'package',
            header: t('customers.package'),
            cell: (payment) => payment.package || '—',
            searchValue: (payment) => payment.package ?? '',
        },
        {
            id: 'amount',
            header: t('transactions.amount'),
            className: 'font-medium tabular-nums',
            cell: (payment) => (payment.amount === null ? '—' : formatTopUpAmount(payment.amount)),
        },
        {
            id: 'status',
            header: t('common.status'),
            cell: (payment) => <StatusBadge status={payment.status} />,
        },
        {
            id: 'created_at',
            header: t('common.created_at'),
            cell: (payment) => formatDateTime(payment.created_at),
        },
        {
            id: 'confirmed_at',
            header: t('bill_payments.confirmed_at'),
            cell: (payment) => (payment.confirmed_at ? formatDateTime(payment.confirmed_at) : '—'),
        },
    ];

    return (
        <>
            <Head title={t('menu.bill_payment')} />
            <PageContent>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageHeader title={t('menu.bill_payment')} description={t('menu.bill_payment_description')} />
                    {returnTo ? <BackButton href={returnTo} /> : null}
                </div>
                <DataTable
                    data={payments.data}
                    columns={columns}
                    getRowId={(payment) => String(payment.id)}
                    showSearch={false}
                    showExport={can('system.export')}
                    onExport={can('system.export') ? exportPayments : undefined}
                    pagination={payments}
                    emptyLabel={t('bill_payments.empty')}
                    directActions
                    actions={(payment) => (
                        <TableActionButton
                            label={t('common.view')}
                            icon={EyeIcon}
                            onClick={(event) => {
                                event.stopPropagation();
                                setSelectedPayment(payment);
                            }}
                        />
                    )}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="bill-payment-search"
                                className="w-full shrink-0 sm:w-60 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchInput
                                    id="bill-payment-search"
                                    value={search}
                                    onChange={updateSearch}
                                    placeholder={t('bill_payments.search_placeholder')}
                                    placeholderTooltip
                                    ariaLabel={t('common.search')}
                                    size="sm"
                                />
                            </FormField>
                            <FormField
                                label={t('bill_payments.service_type')}
                                htmlFor="bill-payment-service-type"
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.service_type || 'all'}
                                    onValueChange={(value) =>
                                        visit({
                                            service_type: value === 'all' ? '' : value,
                                            product_id: '',
                                        })
                                    }
                                >
                                    <SelectTrigger id="bill-payment-service-type">
                                        <SelectValue placeholder={t('bill_payments.service_type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        <SelectItem value="FTTH">FTTH</SelectItem>
                                        <SelectItem value="CG">CG Router</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('customers.package')}
                                htmlFor="bill-payment-package"
                                className="w-full shrink-0 sm:w-64 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchableSelect
                                    id="bill-payment-package"
                                    value={filters.product_id || 'all'}
                                    onValueChange={(value) => visit({ product_id: value === 'all' ? '' : value })}
                                    options={productOptions}
                                    placeholder={t('customers.package')}
                                    searchPlaceholder={t('common.search')}
                                    noResultsMessage={t('common.no_results')}
                                    triggerClassName="h-8 font-medium"
                                />
                            </FormField>
                            <FormField
                                label={t('common.status')}
                                htmlFor="bill-payment-status"
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.status || 'all'}
                                    onValueChange={(value) => visit({ status: value === 'all' ? '' : value })}
                                >
                                    <SelectTrigger id="bill-payment-status">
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
                            <div className="flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row sm:flex-nowrap">
                                <FormField
                                    label={t('common.start_date')}
                                    htmlFor="bill-payment-from"
                                    icon={CalendarIcon}
                                    className="w-full shrink-0 sm:w-40 mr-3"
                                    labelClassName="text-[13px]"
                                >
                                    <DatePicker
                                        id="bill-payment-from"
                                        value={filters.from}
                                        max={filters.to || undefined}
                                        onChange={(value) => visit({ from: value })}
                                    />
                                </FormField>
                                <FormField
                                    label={t('common.end_date')}
                                    htmlFor="bill-payment-to"
                                    icon={CalendarIcon}
                                    className="w-full shrink-0 sm:w-40 mr-3"
                                    labelClassName="text-[13px]"
                                >
                                    <DatePicker
                                        id="bill-payment-to"
                                        value={filters.to}
                                        min={filters.from || undefined}
                                        onChange={(value) => visit({ to: value })}
                                    />
                                </FormField>
                            </div>
                        </div>
                    }
                />
            </PageContent>
            <BillPaymentDetailDialog
                payment={selectedPayment}
                open={selectedPayment !== null}
                onOpenChange={(open) => {
                    if (!open) closePaymentDetails();
                }}
            />
        </>
    );
}

function BillPaymentDetailDialog({
    payment,
    open,
    onOpenChange,
}: {
    payment: BillPaymentRow | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const can = useCan();
    const canResolveReview = can('billing.update');
    const [reviewAction, setReviewAction] = useState<ReviewAction | null>(null);

    useEffect(() => {
        if (!open) setReviewAction(null);
    }, [open]);

    if (!payment) return null;

    return (
        <>
            <FormDialog
                open={open}
                onOpenChange={onOpenChange}
                title={t('bill_payments.details')}
                description={t('bill_payments.details_description')}
                icon={ReceiptIcon}
                size="xl"
            >
                <div className="space-y-3 overflow-y-auto p-4 sm:p-5">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <PaymentInfo label={t('bill_payments.order_no')} value={payment.order_no} copyable mono />
                        <PaymentInfo
                            label={t('transactions.number')}
                            value={payment.transaction_no}
                            href={payment.transaction_no ? transactionHref(payment.transaction_no) : undefined}
                            copyable
                            mono
                        />
                        <PaymentInfo label={t('bill_payments.bill_payment_id')} value={payment.id} />
                        <PaymentInfo label={t('common.status')} value={null} status={payment.status} />
                        <PaymentInfo label={t('bill_payments.service_type')} value={payment.service_type} />
                        <PaymentInfo label={t('customers.account_number')} value={payment.broadband_account_number} />
                        <PaymentInfo label={t('transactions.customer')} value={payment.customer_name} />
                        <PaymentInfo
                            label={t('transactions.detail_fields.customer_phone')}
                            value={payment.customer_phone}
                            format="phone"
                            copyable
                        />
                        <PaymentInfo label={t('customers.package')} value={payment.package} />
                        <PaymentInfo
                            label={t('transactions.amount')}
                            value={payment.amount === null ? null : formatTopUpAmount(payment.amount)}
                        />
                        <PaymentInfo
                            label={t('common.created_at')}
                            value={payment.created_at ? formatDateTime(payment.created_at) : null}
                        />
                        <PaymentInfo
                            label={t('bill_payments.confirmed_at')}
                            value={payment.confirmed_at ? formatDateTime(payment.confirmed_at) : null}
                        />
                        {payment.remark ? (
                            <PaymentInfo label={t('bill_payments.remark')} value={payment.remark} fullWidth />
                        ) : null}
                        {payment.resolved_by !== null ? (
                            <PaymentInfo
                                label={t('transactions.detail_fields.resolved_by')}
                                value={
                                    payment.resolved_by_name
                                        ? `${payment.resolved_by} (${payment.resolved_by_name})`
                                        : payment.resolved_by
                                }
                            />
                        ) : null}
                        {payment.resolved_at ? (
                            <PaymentInfo
                                label={t('transactions.detail_fields.resolved_at')}
                                value={formatDateTime(payment.resolved_at)}
                            />
                        ) : null}
                        {payment.ledger_note ? (
                            <PaymentInfo
                                label={t('transactions.detail_fields.note')}
                                value={payment.ledger_note}
                                fullWidth
                            />
                        ) : null}
                    </div>
                    <div className="mt-5">
                        <JsonDetails title={t('bill_payments.product_snapshot')} value={payment.snapshot} />
                    </div>
                    <div className="mt-5">
                        <JsonDetails title={t('bill_payments.external_response')} value={payment.external_response} />
                    </div>
                    {canResolveReview && payment.status === 'review' ? (
                        <div className="flex justify-end gap-2 border-t border-border/70 pt-4">
                            <Button
                                type="button"
                                size="sm"
                                className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                                onClick={() => setReviewAction('complete')}
                            >
                                <CheckCircle2Icon className="size-3.5" />
                                {t('transactions.review.complete')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                                onClick={() => setReviewAction('refund')}
                            >
                                <RotateCcwIcon className="size-3.5" />
                                {t('transactions.review.refund')}
                            </Button>
                        </div>
                    ) : null}
                </div>
            </FormDialog>

            {payment && reviewAction ? (
                <ReviewActionDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) setReviewAction(null);
                    }}
                    action={reviewAction}
                    endpoint={`/billing/bill-payments/${payment.id}/review/${reviewAction === 'complete' ? 'complete' : 'refund'}`}
                    description={payment.order_no ?? payment.transaction_no ?? ''}
                    onSuccess={() => onOpenChange(false)}
                />
            ) : null}
        </>
    );
}

function JsonDetails({ title, value }: { title: string; value: unknown }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-sm">{title}</CardTitle>
            </CardHeader>
            <CardContent>
                <pre className="max-h-56 overflow-auto rounded-md bg-muted p-3 text-xs">
                    {value ? JSON.stringify(value, null, 2) : '—'}
                </pre>
            </CardContent>
        </Card>
    );
}

function PaymentInfo({
    label,
    value,
    href,
    copyable = false,
    format,
    mono = false,
    status,
    fullWidth = false,
}: {
    label: string;
    value: string | number | null | undefined;
    href?: string;
    copyable?: boolean;
    format?: 'phone';
    mono?: boolean;
    status?: string;
    fullWidth?: boolean;
}) {
    const hasValue = value !== null && value !== undefined && value !== '';
    const displayValue = format === 'phone' && hasValue ? formatPhoneInternational(String(value)) : value;

    return (
        <div className={cn('rounded-xl border border-border/60 bg-muted/20 p-3.5', fullWidth && 'sm:col-span-2')}>
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <p
                className={`mt-1 flex items-center gap-1.5 break-words text-sm font-semibold text-foreground ${
                    mono ? 'font-mono' : ''
                }`}
            >
                {status ? (
                    <StatusBadge status={status} />
                ) : href && hasValue ? (
                    <Link href={href} className="min-w-0 font-semibold text-primary underline-offset-4 hover:underline">
                        {displayValue}
                    </Link>
                ) : (
                    <span className="min-w-0 break-words font-semibold">{hasValue ? displayValue : '—'}</span>
                )}
                {copyable && hasValue ? <CopyValueButton value={String(value)} label={label} format={format} /> : null}
            </p>
        </div>
    );
}
