import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarIcon,
    CheckCircle2Icon,
    EyeIcon,
    EyeOffIcon,
    PackageIcon,
    RotateCcwIcon,
    SearchIcon,
    XIcon,
} from 'lucide-react';

import { BackButton } from '@/components/BackButton';
import { CopyValueButton } from '@/components/CopyValueButton';
import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { FormDialog } from '@/components/FormDialog';
import { SearchableSelect } from '@/components/SearchableSelect';
import type { Paginated } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { ReviewActionDialog, type ReviewAction } from '@/components/transactions/ReviewActionDialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useCan } from '@/hooks/useCan';
import { useReturnTo } from '@/hooks/useReturnTo';
import { useTranslation } from '@/hooks/useTranslation';
import { toolbarInputClass } from '@/components/data-table/styles';
import { formatPhoneInternational } from '@/lib/phone';
import { formatTopUpAmount } from '@/lib/top-up-cards';
import { formatDateTime } from '@/lib/utils';

type PackageOrder = {
    id: number;
    notification_unread: boolean;
    customer: { id: number | null; name: string | null; phone: string | null };
    package: string | null;
    transaction_no: string | null;
    order_no: string | null;
    cg_net_account: string | null;
    activation_password: string | null;
    activation_result_code: number | null;
    failure_reason: string | null;
    amount: string;
    status: string;
    created_at: string | null;
    completed_at: string | null;
    snapshot: Record<string, unknown> | null;
    external_response: Record<string, unknown> | null;
    ledger_note: string | null;
    resolved_by: number | null;
    resolved_by_name: string | null;
    resolved_at: string | null;
    customer_package: { status: string; starts_at: string | null; expires_at: string | null } | null;
};

type PackageFilterOption = {
    id: number;
    type: string;
    product_id: string;
    sort_order: number;
    product_name: string;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
};

type Props = {
    orders: Paginated<PackageOrder>;
    canViewPassword: boolean;
    search: string;
    filters: { product_id: string; status: string; from: string; to: string };
    filter_options: {
        packages: PackageFilterOption[];
        statuses: string[];
    };
    open_order_id: number | null;
};

function localizedProductName(product: PackageFilterOption, locale: string): string {
    const originalName = product.product_name.trim();
    const localizedName =
        locale === 'my' ? product.product_name_my : locale === 'zh' ? product.product_name_zh : product.product_name_en;
    const trimmedLocalizedName = localizedName?.trim();

    return trimmedLocalizedName && trimmedLocalizedName !== originalName
        ? `${originalName} (${trimmedLocalizedName})`
        : originalName || product.product_id;
}

function JsonDetails({ title, value }: { title: string; value: Record<string, unknown> | null }) {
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

export default function PackageOrdersIndex({
    orders,
    canViewPassword,
    search: initialSearch,
    filters,
    filter_options,
    open_order_id,
}: Props) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const canResolveReview = can('billing.update');
    const returnTo = useReturnTo('');
    const sortedPackages = [...filter_options.packages].sort(
        (left, right) => left.sort_order - right.sort_order || left.id - right.id,
    );
    const packageOptions = [
        { value: 'all', label: t('common.all') },
        ...sortedPackages.map((product) => ({
            value: product.product_id,
            label: localizedProductName(product, locale),
        })),
    ];
    const [search, setSearch] = useState(initialSearch);
    const [productId, setProductId] = useState(filters.product_id);
    const [status, setStatus] = useState(filters.status);
    const [selected, setSelected] = useState<PackageOrder | null>(null);
    const [showActivationPassword, setShowActivationPassword] = useState(false);
    const [reviewAction, setReviewAction] = useState<ReviewAction | null>(null);
    const debounce = useRef<number>(0);
    const markingReadOrderIds = useRef(new Set<number>());

    useEffect(() => setSearch(initialSearch), [initialSearch]);
    useEffect(() => setProductId(filters.product_id), [filters.product_id]);
    useEffect(() => setStatus(filters.status), [filters.status]);
    useEffect(() => setShowActivationPassword(false), [selected?.id]);
    useEffect(() => {
        if (open_order_id === null) return;

        const order = orders.data.find((row) => row.id === open_order_id);
        if (order) setSelected(order);
    }, [open_order_id, orders.data]);
    useEffect(() => {
        if (!selected?.notification_unread || markingReadOrderIds.current.has(selected.id)) {
            return;
        }

        markingReadOrderIds.current.add(selected.id);
        router.put(
            `/dashboard/notifications/reference/package_order/${selected.id}/read`,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => markingReadOrderIds.current.delete(selected.id),
            },
        );
    }, [selected?.id, selected?.notification_unread]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visitOrders = (
        nextSearch: string,
        nextProductId: string,
        nextStatus: string,
        nextFrom = filters.from,
        nextTo = filters.to,
    ) => {
        router.get(
            '/billing/package-orders',
            {
                search: nextSearch || undefined,
                product_id: nextProductId || undefined,
                status: nextStatus || undefined,
                from: nextFrom || undefined,
                to: nextTo || undefined,
                return_to: returnTo || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const closeOrderDetails = () => {
        setSelected(null);
        setShowActivationPassword(false);
        setReviewAction(null);

        const currentUrl = new URL(window.location.href);
        if (!currentUrl.searchParams.has('open_package_order')) return;

        currentUrl.searchParams.delete('open_package_order');
        router.visit(`${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}`, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const updateFilter = (field: 'product_id' | 'status', value: string) => {
        const nextProductId = field === 'product_id' ? (value === 'all' ? '' : value) : productId;
        const nextStatus = field === 'status' ? (value === 'all' ? '' : value) : status;

        field === 'product_id' ? setProductId(nextProductId) : setStatus(nextStatus);
        window.clearTimeout(debounce.current);
        visitOrders(search, nextProductId, nextStatus);
    };

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => {
            visitOrders(value, productId, status);
        }, 300);
    };

    const exportOrders = () => {
        const query = new URLSearchParams();
        const exportFilters = {
            search,
            product_id: productId,
            status,
            from: filters.from,
            to: filters.to,
            open_package_order: open_order_id ? String(open_order_id) : '',
        };
        Object.entries(exportFilters).forEach(([key, value]) => {
            if (value) query.set(key, value);
        });
        window.location.href = `/billing/package-orders/export?${query.toString()}`;
    };

    const columns: DataTableColumn<PackageOrder>[] = [
        {
            id: 'transaction',
            header: t('transactions.number'),
            cell: (row) =>
                row.transaction_no ? (
                    <Link
                        className="font-mono text-xs text-primary underline-offset-4 hover:underline"
                        href={transactionHref(row.transaction_no)}
                    >
                        {row.transaction_no}
                    </Link>
                ) : (
                    '—'
                ),
            searchValue: (row) => row.transaction_no ?? '',
        },
        {
            id: 'order_no',
            header: t('transactions.order_no'),
            cell: (row) =>
                row.order_no ? (
                    <span className="flex items-center gap-1.5 font-mono text-xs">
                        {row.order_no}
                        <CopyValueButton value={row.order_no} label={t('package_orders.order_no')} />
                    </span>
                ) : (
                    '—'
                ),
            searchValue: (row) => row.order_no ?? '',
        },
        {
            id: 'customer',
            header: t('transactions.customer'),
            className: 'min-w-[150px]',
            headerClassName: 'min-w-[150px]',
            cell: (row) => (
                <span className="flex min-w-0 items-start">
                    {row.customer.id && row.customer.name ? (
                        <Link
                            href={`/customers/${row.customer.id}`}
                            className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere] font-medium text-primary underline-offset-4 hover:underline"
                        >
                            {row.customer.name}
                        </Link>
                    ) : (
                        <span className="min-w-0 flex-1 whitespace-normal break-words [overflow-wrap:anywhere]">
                            {row.customer.name ?? '—'}
                        </span>
                    )}
                </span>
            ),
            searchValue: (row) => `${row.customer.name ?? ''} ${row.customer.phone ?? ''}`,
        },
        {
            id: 'cg_net_account',
            header: t('customers.account_number'),
            cell: (row) =>
                row.cg_net_account ? (
                    <span className="flex items-center gap-1.5 font-mono text-xs">
                        {row.cg_net_account}
                        <CopyValueButton value={row.cg_net_account} label={t('customers.account_number')} />
                    </span>
                ) : (
                    '—'
                ),
            searchValue: (row) => row.cg_net_account ?? '',
        },
        {
            id: 'package',
            header: t('customers.package'),
            cell: (row) => row.package ?? '—',
            searchValue: (row) => row.package ?? '',
        },
        {
            id: 'amount',
            header: t('transactions.amount'),
            cell: (row) => formatTopUpAmount(row.amount),
        },
        {
            id: 'status',
            header: t('common.status'),
            cell: (row) => (
                <span className="inline-flex items-center gap-2">
                    <StatusBadge status={row.status} />
                    {row.notification_unread ? (
                        <span className="size-2 rounded-full bg-danger" title={t('admin_notifications.unread')} />
                    ) : null}
                </span>
            ),
            searchValue: (row) => row.status,
        },
        {
            id: 'created_at',
            header: t('common.created_at'),
            cell: (row) => formatDateTime(row.created_at),
        },
        {
            id: 'completed_at',
            header: t('package_orders.completed_at'),
            cell: (row) => formatDateTime(row.completed_at),
        },
    ];

    return (
        <>
            <Head title={t('menu.package_orders')} />
            <PageContent>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <PageHeader title={t('menu.package_orders')} description={t('menu.package_orders_description')} />
                    {returnTo ? <BackButton href={returnTo} /> : null}
                </div>
                <DataTable
                    data={orders.data}
                    columns={columns}
                    getRowId={(row) => String(row.id)}
                    showSearch={false}
                    showExport={can('system.export')}
                    onExport={can('system.export') ? exportOrders : undefined}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('transactions.search')}
                                htmlFor="package-order-search"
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
                                    id="package-order-search"
                                    type="text"
                                    inputMode="search"
                                    autoComplete="off"
                                    value={search}
                                    onChange={(event) => updateSearch(event.target.value)}
                                    placeholder={t('package_orders.search_placeholder')}
                                    placeholderTooltip
                                    aria-label={t('package_orders.search_placeholder')}
                                    className={toolbarInputClass}
                                />
                            </FormField>
                            <FormField
                                label={t('menu.packages')}
                                htmlFor="package-order-package"
                                className="w-full shrink-0 sm:w-64 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <SearchableSelect
                                    id="package-order-package"
                                    value={productId || 'all'}
                                    onValueChange={(value) => updateFilter('product_id', value)}
                                    options={packageOptions}
                                    placeholder={t('menu.packages')}
                                    searchPlaceholder={t('common.search')}
                                    noResultsMessage={t('common.no_results')}
                                    triggerClassName="h-8 font-medium"
                                />
                            </FormField>
                            <FormField
                                label={t('common.status')}
                                htmlFor="package-order-status"
                                className="w-full shrink-0 sm:w-40 mr-3"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={status || 'all'}
                                    onValueChange={(value) => updateFilter('status', value)}
                                >
                                    <SelectTrigger id="package-order-status">
                                        <SelectValue placeholder={t('common.status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        {filter_options.statuses.map((value) => (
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
                                    htmlFor="package-order-from"
                                    icon={CalendarIcon}
                                    className="w-full shrink-0 sm:w-40 mr-3"
                                    labelClassName="text-[13px]"
                                >
                                    <DatePicker
                                        id="package-order-from"
                                        value={filters.from}
                                        max={filters.to || undefined}
                                        onChange={(value) => visitOrders(search, productId, status, value, filters.to)}
                                    />
                                </FormField>
                                <FormField
                                    label={t('common.end_date')}
                                    htmlFor="package-order-to"
                                    icon={CalendarIcon}
                                    className="w-full shrink-0 sm:w-40 mr-3"
                                    labelClassName="text-[13px]"
                                >
                                    <DatePicker
                                        id="package-order-to"
                                        value={filters.to}
                                        min={filters.from || undefined}
                                        onChange={(value) =>
                                            visitOrders(search, productId, status, filters.from, value)
                                        }
                                    />
                                </FormField>
                            </div>
                        </div>
                    }
                    pagination={orders}
                    emptyLabel={t('common.no_results')}
                    directActions
                    actions={(row) => (
                        <TableActionButton label={t('common.view')} icon={EyeIcon} onClick={() => setSelected(row)} />
                    )}
                />
            </PageContent>

            <FormDialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) closeOrderDetails();
                }}
                title={t('package_orders.order_details')}
                description={t('menu.package_orders_description')}
                icon={PackageIcon}
                size="xl"
            >
                {selected ? (
                    <div className="flex min-h-0 flex-1 flex-col">
                        <div className="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5">
                            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <DetailItem
                                    label={t('package_orders.order_no')}
                                    value={
                                        selected.order_no ? (
                                            <span className="flex items-center gap-1.5 font-mono">
                                                {selected.order_no}
                                                <CopyValueButton
                                                    value={selected.order_no}
                                                    label={t('package_orders.order_no')}
                                                />
                                            </span>
                                        ) : null
                                    }
                                />
                                <DetailItem
                                    label={t('transactions.number')}
                                    value={
                                        selected.transaction_no ? (
                                            <span className="flex items-center gap-1.5">
                                                <Link
                                                    className="font-mono text-primary underline-offset-4 hover:underline"
                                                    href={transactionHref(selected.transaction_no)}
                                                >
                                                    {selected.transaction_no}
                                                </Link>
                                                <CopyValueButton
                                                    value={selected.transaction_no}
                                                    label={t('transactions.number')}
                                                />
                                            </span>
                                        ) : (
                                            '-'
                                        )
                                    }
                                />
                                <DetailItem
                                    label={t('transactions.detail_fields.package_order_id')}
                                    value={selected.id}
                                />
                                <DetailItem
                                    label={t('common.status')}
                                    value={<StatusBadge status={selected.status} />}
                                />
                                <DetailItem label={t('transactions.customer')} value={selected.customer.name} />
                                <DetailItem
                                    label={t('transactions.detail_fields.customer_phone')}
                                    value={
                                        selected.customer.phone ? (
                                            <span className="flex items-center gap-1.5">
                                                {formatPhoneInternational(selected.customer.phone)}
                                                <CopyValueButton
                                                    value={selected.customer.phone}
                                                    label={t('transactions.detail_fields.customer_phone')}
                                                    format="phone"
                                                />
                                            </span>
                                        ) : null
                                    }
                                />
                                <DetailItem label={t('customers.package')} value={selected.package} />
                                <DetailItem
                                    label={t('transactions.amount')}
                                    value={formatTopUpAmount(selected.amount)}
                                />
                                <DetailItem
                                    label={t('customers.account_number')}
                                    value={selected.cg_net_account ?? '-'}
                                />
                                <DetailItem
                                    label={t('auth.password')}
                                    value={
                                        canViewPassword && selected.activation_password ? (
                                            <span className="flex items-center gap-1.5">
                                                <span className="w-15 shrink-0">
                                                    {showActivationPassword ? selected.activation_password : '••••••'}
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-6 min-h-6 min-w-6 p-0 text-muted-foreground hover:bg-transparent hover:text-primary active:bg-transparent"
                                                    onClick={() => setShowActivationPassword((visible) => !visible)}
                                                    aria-label={
                                                        showActivationPassword
                                                            ? t('auth.hide_password')
                                                            : t('auth.show_password')
                                                    }
                                                    aria-pressed={showActivationPassword}
                                                >
                                                    {showActivationPassword ? (
                                                        <EyeOffIcon className="size-3.5" />
                                                    ) : (
                                                        <EyeIcon className="size-3.5" />
                                                    )}
                                                </Button>
                                                <CopyValueButton
                                                    value={selected.activation_password}
                                                    label={t('auth.password')}
                                                />
                                            </span>
                                        ) : (
                                            '-'
                                        )
                                    }
                                />
                                {selected.customer_package ? (
                                    <>
                                        <DetailItem
                                            label={t('package_orders.starts_at')}
                                            value={formatDateTime(selected.customer_package.starts_at)}
                                        />
                                        <DetailItem
                                            label={t('package_orders.expires_at')}
                                            value={formatDateTime(selected.customer_package.expires_at)}
                                        />
                                        <DetailItem
                                            label={t('package_orders.service_details')}
                                            value={<StatusBadge status={selected.customer_package.status} />}
                                            fullWidth
                                        />
                                    </>
                                ) : null}
                                <DetailItem
                                    label={t('package_orders.activation_result_code')}
                                    value={selected.activation_result_code}
                                />
                                <DetailItem
                                    label={t('package_orders.failure_reason')}
                                    value={selected.failure_reason}
                                />
                                <DetailItem
                                    label={t('common.created_at')}
                                    value={formatDateTime(selected.created_at)}
                                />
                                <DetailItem
                                    label={t('package_orders.completed_at')}
                                    value={formatDateTime(selected.completed_at)}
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
                                {selected.ledger_note ? (
                                    <DetailItem
                                        label={t('transactions.detail_fields.note')}
                                        value={selected.ledger_note}
                                        fullWidth
                                    />
                                ) : null}
                            </dl>
                            <div className="mt-5 grid w-full gap-4">
                                <JsonDetails title={t('package_orders.snapshot')} value={selected.snapshot} />
                                <JsonDetails
                                    title={t('package_orders.external_response')}
                                    value={selected.external_response}
                                />
                            </div>
                        </div>
                        {canResolveReview && selected.status === 'review' ? (
                            <div className="flex shrink-0 justify-end gap-2 border-t border-border/70 px-4 py-3 sm:px-5">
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
                ) : null}
            </FormDialog>

            {selected && reviewAction ? (
                <ReviewActionDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) setReviewAction(null);
                    }}
                    action={reviewAction}
                    endpoint={`/billing/package-orders/${selected.id}/review/${reviewAction === 'complete' ? 'complete' : 'refund'}`}
                    description={selected.order_no ?? selected.transaction_no ?? ''}
                    onSuccess={closeOrderDetails}
                />
            ) : null}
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

function DetailItem({ label, value, fullWidth = false }: { label: string; value: ReactNode; fullWidth?: boolean }) {
    return (
        <div
            className={`min-w-0 rounded-xl border border-border/60 bg-muted/20 p-3.5${fullWidth ? ' sm:col-span-2' : ''}`}
        >
            <dt className="text-xs font-medium text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 break-words text-sm font-semibold text-foreground">
                <span className="flex items-center gap-1.5">{value ?? '—'}</span>
            </dd>
        </div>
    );
}
