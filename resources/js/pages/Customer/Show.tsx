import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import {
    BanIcon,
    EyeIcon,
    EyeOffIcon,
    HashIcon,
    HistoryIcon,
    Link2Icon,
    LogOutIcon,
    RefreshCwIcon,
    SmartphoneIcon,
    TicketIcon,
    UnlinkIcon,
    UserCheckIcon,
    WifiIcon,
    WalletIcon,
} from 'lucide-react';

import { BackButton } from '@/components/BackButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { CustomerFormDialog } from '@/components/customer/CustomerFormDialog';
import { CustomerProfileCard } from '@/components/customer/CustomerProfileCard';
import { DetailSection } from '@/components/customer/DetailSection';
import { WalletAdjustDialog } from '@/components/customer/WalletAdjustDialog';
import { FormActionBar } from '@/components/FormActionBar';
import { FormDialog } from '@/components/FormDialog';
import {
    TransactionsTable,
    type Filters as TransactionFilters,
    type TransactionRow,
} from '@/pages/BillPayment/Transactions/Index';
import { formatPhoneInternational } from '@/lib/phone';
import { formatTopUpNumber, TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import { DataTable } from '@/components/DataTable';
import { SearchableSelect } from '@/components/SearchableSelect';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import type { Paginated } from '@/components/Pagination';
import { SearchInput } from '@/components/SearchInput';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import { useCan } from '@/hooks/useCan';
import { markDataTableVisitInitiator } from '@/hooks/useDataTableVisitLoading';
import { useReturnTo } from '@/hooks/useReturnTo';
import { navigationPopHeaders } from '@/lib/navigation-stack';
import { useTranslation } from '@/hooks/useTranslation';
import { cn, formatDate, formatDateTime, truncateText } from '@/lib/utils';

type Customer = {
    id: number;
    name: string;
    phone: string;
    status: string;
    created_at: string | null;
};

type AccountBinding = {
    service_type: string | null;
    account_number: string;
    package_name: string | null;
    address: string | null;
    starttime: string | null;
    endtime: string | null;
};

type SessionInfo = {
    device_name: string | null;
    platform: 'android' | 'ios' | 'web' | null;
    ip_address: string | null;
    last_used_at: string | null;
    expires_at: string | null;
};

function sessionPlatformLabel(platform: SessionInfo['platform']): string {
    if (platform === 'ios') return 'iOS';
    if (platform === 'android') return 'Android';
    if (platform === 'web') return 'Web';
    return '—';
}

type PackageRow = {
    id: number;
    package_name: string | null;
    cg_net_account: string | null;
    activation_password: string | null;
    starts_at: string | null;
    expires_at: string | null;
    status: string;
};

type PackageSort = 'starts_at' | 'expires_at';

const packageHistoryTableId = 'customer-package-history';

type TopUpRow = {
    id: number;
    serial_no: string;
    amount: string;
    status: string;
    redeemed_at: string | null;
};

type RechargeRow = {
    id: number;
    account_number: string;
    package_name: string | null;
    service_type: string;
    amount: string;
    status: string;
    created_at: string | null;
};

type HistoryPackageOption = {
    id: number;
    type: string;
    product_id: string;
    sort_order: number;
    product_name: string;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
};

function localizedHistoryProductName(product: HistoryPackageOption, locale: string): string {
    const originalName = product.product_name.trim() || product.product_id;
    const localizedName =
        locale === 'my' ? product.product_name_my : locale === 'zh' ? product.product_name_zh : product.product_name_en;
    const trimmedLocalizedName = localizedName?.trim();

    return trimmedLocalizedName && trimmedLocalizedName !== originalName
        ? `${originalName} (${trimmedLocalizedName})`
        : originalName;
}

type WalletTransactionRow = {
    id: number;
    transaction_no: string;
    type: string;
    status: string;
    amount: string;
    created_at: string | null;
};

type TransactionSummary = {
    count: number;
    amount: string;
};

type TransactionOverview = {
    topup: TransactionSummary;
    ftth_bill: TransactionSummary;
    cg_bill: TransactionSummary;
    wifi_package: TransactionSummary;
    refund: TransactionSummary;
    adjustment: {
        credit: TransactionSummary;
        debit: TransactionSummary;
    };
};

type CustomersShowProps = {
    customer: Customer;
    activeSession: boolean;
    sessionInfo: SessionInfo | null;
    accountBinding: AccountBinding | null;
    packageHistory: Paginated<PackageRow>;
    packageStatus: 'active' | 'expired';
    packageHistoryFilters: { account: string; product: string };
    packageHistoryOptions: HistoryPackageOption[];
    wallet: {
        balance: string;
        transaction_overview: TransactionOverview;
        transactions: WalletTransactionRow[];
    };
    topUpHistory: Paginated<TopUpRow>;
    topUpHistoryFilters: { serial_no: string };
    rechargeHistory: Paginated<RechargeRow>;
    rechargeHistoryFilters: { account: string; product: string; service_type: string };
    rechargeHistoryOptions: HistoryPackageOption[];
    rechargeServiceTypes: string[];
    transactionPage: Paginated<TransactionRow> | null;
    transactionTypeTotals: { type: string; amount: string }[];
    transactionFilters: TransactionFilters;
    transactionFilterOptions: {
        actor_types: string[];
        types: string[];
        statuses: string[];
    };
};

export default function CustomersShow({
    customer,
    activeSession,
    sessionInfo,
    accountBinding,
    packageHistory,
    packageStatus,
    packageHistoryFilters,
    packageHistoryOptions,
    wallet,
    topUpHistory,
    topUpHistoryFilters,
    rechargeHistory,
    rechargeHistoryFilters,
    rechargeHistoryOptions,
    rechargeServiceTypes,
    transactionPage,
    transactionTypeTotals,
    transactionFilters,
    transactionFilterOptions,
}: CustomersShowProps) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const canUpdate = can('customers.update');
    const [packageSort, setPackageSort] = useState<PackageSort>('starts_at');
    const [packageDirection, setPackageDirection] = useState<'asc' | 'desc'>('desc');
    const [revealedPackagePasswords, setRevealedPackagePasswords] = useState<Set<number>>(() => new Set());
    const [packageAccountSearch, setPackageAccountSearch] = useState(packageHistoryFilters.account);
    const [packageProductFilter, setPackageProductFilter] = useState(packageHistoryFilters.product);
    const [rechargeAccountSearch, setRechargeAccountSearch] = useState(rechargeHistoryFilters.account);
    const [topUpSerialSearch, setTopUpSerialSearch] = useState(topUpHistoryFilters.serial_no);
    const [rechargeProductFilter, setRechargeProductFilter] = useState(rechargeHistoryFilters.product);
    const [rechargeServiceTypeFilter, setRechargeServiceTypeFilter] = useState(rechargeHistoryFilters.service_type);
    const packageSearchDebounce = useRef<number | undefined>(undefined);
    const rechargeSearchDebounce = useRef<number | undefined>(undefined);
    const topUpSearchDebounce = useRef<number | undefined>(undefined);
    const showAllTransactions = transactionPage !== null;
    const sortedPackageHistoryOptions = useMemo(
        () =>
            [...packageHistoryOptions].sort((left, right) => left.sort_order - right.sort_order || left.id - right.id),
        [packageHistoryOptions],
    );
    const visibleRechargePackageOptions = useMemo(
        () =>
            rechargeHistoryOptions
                .filter((product) =>
                    rechargeServiceTypeFilter === 'FTTH'
                        ? product.type === 'FTTH'
                        : rechargeServiceTypeFilter === 'CG'
                          ? product.type === 'CG' || product.type === 'CG Router'
                          : true,
                )
                .sort((left, right) => left.product_name.localeCompare(right.product_name)),
        [rechargeHistoryOptions, rechargeServiceTypeFilter],
    );
    const [accountBindingData, setAccountBindingData] = useState(accountBinding);
    const [accountLookupLoading, setAccountLookupLoading] = useState(accountBinding !== null && !showAllTransactions);
    const [accountLookupFailed, setAccountLookupFailed] = useState(false);
    const [accountLookupAttempt, setAccountLookupAttempt] = useState(0);
    const returnTo = useReturnTo('/customers');
    const goBackToCustomerList = () => {
        if (showAllTransactions) {
            router.visit(`/customers/${customer.id}`);
            return;
        }

        router.visit(returnTo, { headers: navigationPopHeaders });
    };

    const [statusOpen, setStatusOpen] = useState(false);
    const [formOpen, setFormOpen] = useState(false);
    const [adjustOpen, setAdjustOpen] = useState(false);
    const [bindOpen, setBindOpen] = useState(false);
    const [unbindAccount, setUnbindAccount] = useState(false);
    const [sessionOpen, setSessionOpen] = useState(false);
    const [statusProcessing, setStatusProcessing] = useState(false);
    const [unbindProcessing, setUnbindProcessing] = useState(false);
    const [sessionProcessing, setSessionProcessing] = useState(false);
    const [bindTouched, setBindTouched] = useState(false);

    useEffect(() => {
        setPackageAccountSearch(packageHistoryFilters.account);
    }, [packageHistoryFilters.account]);

    useEffect(() => {
        setPackageProductFilter(packageHistoryFilters.product);
    }, [packageHistoryFilters.product]);

    useEffect(() => {
        setRechargeAccountSearch(rechargeHistoryFilters.account);
    }, [rechargeHistoryFilters.account]);

    useEffect(() => {
        setTopUpSerialSearch(topUpHistoryFilters.serial_no);
    }, [topUpHistoryFilters.serial_no]);

    useEffect(() => {
        setRechargeProductFilter(rechargeHistoryFilters.product);
        setRechargeServiceTypeFilter(rechargeHistoryFilters.service_type);
    }, [rechargeHistoryFilters.product, rechargeHistoryFilters.service_type]);

    useEffect(
        () => () => {
            window.clearTimeout(packageSearchDebounce.current);
            window.clearTimeout(rechargeSearchDebounce.current);
            window.clearTimeout(topUpSearchDebounce.current);
        },
        [],
    );
    const bindForm = useForm({ service_type: 'FTTH', account_number: '' });

    useEffect(() => {
        if (showAllTransactions || !accountBinding) {
            setAccountBindingData(accountBinding);
            setAccountLookupLoading(false);
            setAccountLookupFailed(false);
            return;
        }

        const controller = new AbortController();
        setAccountLookupLoading(true);

        void (async () => {
            try {
                const response = await fetch(`/customers/${customer.id}/account-binding`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error(`Account lookup failed with status ${response.status}.`);
                }

                const result: { accountBinding: AccountBinding | null } = await response.json();
                if (result.accountBinding) {
                    setAccountBindingData(result.accountBinding);
                }
                setAccountLookupFailed(false);
            } catch (error) {
                if (!controller.signal.aborted) {
                    console.error('Could not load customer broadband account information.', error);
                    setAccountLookupFailed(true);
                }
            } finally {
                if (!controller.signal.aborted) {
                    setAccountLookupLoading(false);
                }
            }
        })();

        return () => controller.abort();
    }, [accountBinding, accountLookupAttempt, customer.id, showAllTransactions]);

    const openBindDialog = () => {
        bindForm.setData({ service_type: 'FTTH', account_number: '' });
        bindForm.clearErrors();
        setBindTouched(false);
        setBindOpen(true);
    };

    const getBindValidationError = (serviceType: string, accountNumber: string) => {
        if (!accountNumber.trim()) {
            return t('customers.account_number_required');
        }

        if (Array.from(`${serviceType}${accountNumber.trim()}`).length > 32) {
            return t('customers.account_number_max');
        }

        return undefined;
    };

    const bindValidationError = bindTouched
        ? getBindValidationError(bindForm.data.service_type, bindForm.data.account_number)
        : undefined;
    const bindError =
        bindValidationError ?? (bindForm.errors.account_number ? t(bindForm.errors.account_number) : undefined);

    const submitBindForm = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        setBindTouched(true);
        if (getBindValidationError(bindForm.data.service_type, bindForm.data.account_number)) {
            return;
        }

        bindForm.transform((data) => ({
            service_type: data.service_type.trim(),
            account_number: data.account_number.trim(),
        }));
        bindForm.post(`/customers/${customer.id}/account`, {
            preserveScroll: true,
            onSuccess: () => {
                bindForm.reset();
                setBindOpen(false);
            },
        });
    };

    const nextStatus = customer.status === 'active' ? 'suspended' : 'active';
    const sortedPackageHistory = useMemo(
        () =>
            [...packageHistory.data].sort((left, right) => {
                const leftValue = left[packageSort];
                const rightValue = right[packageSort];
                const leftDate = leftValue ? Date.parse(leftValue) : Number.NEGATIVE_INFINITY;
                const rightDate = rightValue ? Date.parse(rightValue) : Number.NEGATIVE_INFINITY;
                const comparison = leftDate - rightDate;

                return packageDirection === 'asc' ? comparison : -comparison;
            }),
        [packageDirection, packageHistory.data, packageSort],
    );
    const onPackageSort = (column: string) => {
        if (column !== 'starts_at' && column !== 'expires_at') {
            return;
        }

        if (packageSort === column) {
            setPackageDirection((direction) => (direction === 'asc' ? 'desc' : 'asc'));
            return;
        }

        setPackageSort(column);
        setPackageDirection('asc');
    };

    const visitPackageHistory = (account: string, product: string) => {
        router.get(
            `/customers/${customer.id}`,
            {
                package_status: packageStatus,
                package_account: account,
                package_product: product,
                package_page: 1,
                topup_page: topUpHistory.current_page,
                topup_search: topUpSerialSearch,
                recharge_page: rechargeHistory.current_page,
                recharge_account: rechargeAccountSearch,
                recharge_product: rechargeProductFilter,
                recharge_service_type: rechargeServiceTypeFilter,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    const onPackageAccountSearch = (value: string) => {
        setPackageAccountSearch(value);
        window.clearTimeout(packageSearchDebounce.current);
        packageSearchDebounce.current = window.setTimeout(() => visitPackageHistory(value, packageProductFilter), 300);
    };

    const visitRechargeHistory = (account: string, product: string, serviceType: string) => {
        router.get(
            `/customers/${customer.id}`,
            {
                package_status: packageStatus,
                package_account: packageAccountSearch,
                package_product: packageProductFilter,
                package_page: packageHistory.current_page,
                recharge_account: account,
                recharge_product: product,
                recharge_service_type: serviceType,
                recharge_page: 1,
                topup_page: topUpHistory.current_page,
                topup_search: topUpSerialSearch,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    const onRechargeAccountSearch = (value: string) => {
        setRechargeAccountSearch(value);
        window.clearTimeout(rechargeSearchDebounce.current);
        rechargeSearchDebounce.current = window.setTimeout(
            () => visitRechargeHistory(value, rechargeProductFilter, rechargeServiceTypeFilter),
            300,
        );
    };

    const onTopUpSerialSearch = (value: string) => {
        setTopUpSerialSearch(value);
        window.clearTimeout(topUpSearchDebounce.current);
        topUpSearchDebounce.current = window.setTimeout(() => {
            router.get(
                `/customers/${customer.id}`,
                {
                    package_status: packageStatus,
                    package_account: packageAccountSearch,
                    package_product: packageProductFilter,
                    package_page: packageHistory.current_page,
                    recharge_account: rechargeAccountSearch,
                    recharge_product: rechargeProductFilter,
                    recharge_service_type: rechargeServiceTypeFilter,
                    recharge_page: rechargeHistory.current_page,
                    topup_search: value,
                    topup_page: 1,
                },
                { preserveScroll: true, preserveState: true },
            );
        }, 300);
    };

    const bindFilters = (
        <div className="hidden sm:block">
            <Button type="button" size="sm" className="h-8 shrink-0 gap-1 px-2.5 text-[11px]" onClick={openBindDialog}>
                <Link2Icon className="size-3.5" strokeWidth={1.85} />
                {t('customers.bind_account')}
            </Button>
        </div>
    );

    const packageTabs = (
        <div className="flex h-7 items-center rounded-[4px] border border-input bg-muted/40 p-0.5">
            {(['active', 'expired'] as const).map((tab) => (
                <button
                    key={tab}
                    type="button"
                    onClick={() => {
                        window.clearTimeout(packageSearchDebounce.current);
                        markDataTableVisitInitiator(packageHistoryTableId);
                        router.get(
                            `/customers/${customer.id}`,
                            {
                                package_status: tab,
                                package_account: packageAccountSearch,
                                package_product: packageProductFilter,
                                package_page: 1,
                                topup_page: topUpHistory.current_page,
                                topup_search: topUpSerialSearch,
                                recharge_page: rechargeHistory.current_page,
                                recharge_account: rechargeAccountSearch,
                                recharge_product: rechargeProductFilter,
                                recharge_service_type: rechargeServiceTypeFilter,
                            },
                            { preserveScroll: true, preserveState: true },
                        );
                    }}
                    className={cn(
                        'h-full rounded-[3px] px-2.5 text-[10px] font-medium transition-colors duration-200',
                        packageStatus === tab
                            ? 'bg-primary/12 text-primary'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {t(`status.${tab}`)}
                </button>
            ))}
        </div>
    );

    const packageHistoryFilterControls = (
        <div className="flex w-full flex-col gap-x-3 gap-y-1 sm:flex-row sm:flex-wrap">
            <FormField
                label={t('customers.account_number')}
                htmlFor="customer-package-history-account-search"
                className="w-full sm:w-56"
                labelClassName="text-[11px]"
            >
                <SearchInput
                    id="customer-package-history-account-search"
                    value={packageAccountSearch}
                    onChange={onPackageAccountSearch}
                    placeholder={t('customers.search_account_number')}
                    ariaLabel={t('customers.search_account_number')}
                    size="sm"
                />
            </FormField>
            <FormField
                label={t('customers.package')}
                htmlFor="customer-package-history-product"
                className="w-full sm:w-64"
                labelClassName="text-[11px]"
            >
                <SearchableSelect
                    id="customer-package-history-product"
                    value={packageProductFilter || 'all'}
                    onValueChange={(value) => {
                        const product = value === 'all' ? '' : value;
                        setPackageProductFilter(product);
                        window.clearTimeout(packageSearchDebounce.current);
                        visitPackageHistory(packageAccountSearch, product);
                    }}
                    options={[
                        { value: 'all', label: t('common.all') },
                        ...sortedPackageHistoryOptions.map((product) => ({
                            value: product.product_id,
                            label: localizedHistoryProductName(product, locale),
                        })),
                    ]}
                    placeholder={t('customers.package')}
                    searchPlaceholder={t('common.search')}
                    noResultsMessage={t('common.no_results')}
                    triggerClassName="h-8 font-medium"
                />
            </FormField>
        </div>
    );

    const rechargeHistoryFilterControls = (
        <div className="flex w-full flex-col gap-x-3 gap-y-1 sm:flex-row sm:flex-wrap">
            <FormField
                label={t('customers.account_number')}
                htmlFor="customer-recharge-history-account-search"
                className="w-full sm:w-56"
                labelClassName="text-[11px]"
            >
                <SearchInput
                    id="customer-recharge-history-account-search"
                    value={rechargeAccountSearch}
                    onChange={onRechargeAccountSearch}
                    placeholder={t('customers.search_account_number')}
                    ariaLabel={t('customers.search_account_number')}
                    size="sm"
                />
            </FormField>
            <FormField
                label={t('customers.service_type')}
                htmlFor="customer-recharge-history-service-type"
                className="w-full sm:w-40"
                labelClassName="text-[11px]"
            >
                <Select
                    value={rechargeServiceTypeFilter || 'all'}
                    onValueChange={(value) => {
                        const serviceType = value === 'all' ? '' : value;
                        setRechargeServiceTypeFilter(serviceType);
                        setRechargeProductFilter('');
                        window.clearTimeout(rechargeSearchDebounce.current);
                        visitRechargeHistory(rechargeAccountSearch, '', serviceType);
                    }}
                >
                    <SelectTrigger id="customer-recharge-history-service-type">
                        <SelectValue placeholder={t('customers.service_type')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('common.all')}</SelectItem>
                        {rechargeServiceTypes.map((serviceType) => (
                            <SelectItem key={serviceType} value={serviceType}>
                                {serviceType === 'CG' ? 'CG Router' : serviceType}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>
            <FormField
                label={t('customers.package')}
                htmlFor="customer-recharge-history-product"
                className="w-full sm:w-64"
                labelClassName="text-[11px]"
            >
                <SearchableSelect
                    id="customer-recharge-history-product"
                    value={rechargeProductFilter || 'all'}
                    onValueChange={(value) => {
                        const product = value === 'all' ? '' : value;
                        setRechargeProductFilter(product);
                        window.clearTimeout(rechargeSearchDebounce.current);
                        visitRechargeHistory(rechargeAccountSearch, product, rechargeServiceTypeFilter);
                    }}
                    options={[
                        { value: 'all', label: t('common.all') },
                        ...visibleRechargePackageOptions.map((product) => ({
                            value: product.product_id,
                            label: localizedHistoryProductName(product, locale),
                        })),
                    ]}
                    placeholder={t('customers.package')}
                    searchPlaceholder={t('common.search')}
                    noResultsMessage={t('common.no_results')}
                    triggerClassName="h-8 font-medium"
                />
            </FormField>
        </div>
    );

    const topUpHistoryFilterControls = (
        <div className="flex w-full flex-col gap-x-3 gap-y-1 sm:flex-row sm:flex-wrap">
            <FormField
                label={t('customers.serial_no')}
                htmlFor="customer-topup-history-serial-search"
                className="w-full sm:w-56"
                labelClassName="text-[11px]"
            >
                <SearchInput
                    id="customer-topup-history-serial-search"
                    value={topUpSerialSearch}
                    onChange={onTopUpSerialSearch}
                    placeholder={t('customers.search_serial_no')}
                    ariaLabel={t('customers.search_serial_no')}
                    size="sm"
                />
            </FormField>
        </div>
    );

    return (
        <>
            <Head title={customer.name} />
            <PageContent className="gap-4 pb-24 sm:pb-8">
                <div className="flex min-w-0 items-start justify-between gap-3">
                    <div className="min-w-0 flex-1">
                        <PageHeader title={customer.name} description={formatPhoneInternational(customer.phone)} />
                    </div>
                    <BackButton onClick={goBackToCustomerList} fallback={returnTo} />
                </div>

                {!showAllTransactions ? (
                    <CustomerProfileCard
                        name={customer.name}
                        phone={customer.phone}
                        status={customer.status}
                        canUpdate={canUpdate}
                        joined={customer.created_at}
                        walletBalance={wallet.balance}
                        transactionOverview={wallet.transaction_overview}
                        onEdit={can('customers.update') ? () => setFormOpen(true) : undefined}
                        onViewTransactions={() =>
                            router.get(`/customers/${customer.id}`, { transactions: 'all' }, { preserveScroll: true })
                        }
                        onToggleStatus={can('customers.update') ? () => setStatusOpen(true) : undefined}
                        onAdjustWallet={can('customers.adjust_balance') ? () => setAdjustOpen(true) : undefined}
                    />
                ) : null}

                {!showAllTransactions ? (
                    <>
                        <DetailSection
                            icon={SmartphoneIcon}
                            title={t('customers.active_session')}
                            description={t('customers.active_session_hint')}
                            actions={
                                canUpdate && activeSession ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="destructive"
                                        className="h-8 gap-1.5 text-[11px]"
                                        onClick={() => setSessionOpen(true)}
                                    >
                                        <LogOutIcon className="size-3.5" strokeWidth={1.85} />
                                        {t('customers.remove_session')}
                                    </Button>
                                ) : null
                            }
                        >
                            <div className="px-1 py-1">
                                <p className="text-[12px] text-muted-foreground">
                                    {t(activeSession ? 'customers.session_active' : 'customers.no_active_session')}
                                </p>
                            </div>
                            {sessionInfo ? (
                                <dl className="grid gap-1 border-t border-border/60 px-1 pt-3 sm:grid-cols-3">
                                    <div className="m-1 min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5 sm:col-span-2">
                                        <dt className="mb-1 text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            {t('customers.session_device')}
                                        </dt>
                                        <dd className="break-all font-heading text-sm leading-snug">
                                            {sessionInfo.device_name || '—'}
                                        </dd>
                                    </div>
                                    <div className="m-1 min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5">
                                        <dt className="mb-1 text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            {t('customers.session_platform')}
                                        </dt>
                                        <dd className="font-heading text-sm">
                                            {sessionPlatformLabel(sessionInfo.platform)}
                                        </dd>
                                    </div>
                                    <div className="m-1 min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5">
                                        <dt className="mb-1 text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            {t('customers.session_ip')}
                                        </dt>
                                        <dd className="break-all font-heading text-sm tabular-nums">
                                            {sessionInfo.ip_address || '—'}
                                        </dd>
                                    </div>
                                    <div className="m-1 min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5">
                                        <dt className="mb-1 text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            {t('customers.session_last_used')}
                                        </dt>
                                        <dd className="font-heading text-sm tabular-nums">
                                            {formatDateTime(sessionInfo.last_used_at)}
                                        </dd>
                                    </div>
                                    <div className="m-1 min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5">
                                        <dt className="mb-1 text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            {t('customers.session_expires')}
                                        </dt>
                                        <dd className="font-heading text-sm tabular-nums">
                                            {sessionInfo.expires_at
                                                ? formatDateTime(sessionInfo.expires_at)
                                                : t('customers.session_never_expires')}
                                        </dd>
                                    </div>
                                </dl>
                            ) : null}
                        </DetailSection>

                        <DetailSection
                            icon={WifiIcon}
                            title={t('customers.broadband_account')}
                            description={t('customers.broadband_hint')}
                            actions={
                                accountLookupFailed ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="primary"
                                        className="h-8 gap-1.5 text-[11px]"
                                        disabled={accountLookupLoading}
                                        aria-label={t('customers.retry')}
                                        title={t('customers.retry')}
                                        onClick={() => setAccountLookupAttempt((attempt) => attempt + 1)}
                                    >
                                        <RefreshCwIcon
                                            className={cn('size-3.5', accountLookupLoading && 'animate-spin')}
                                            strokeWidth={1.85}
                                        />
                                        {t('customers.retry')}
                                    </Button>
                                ) : can('customers.update') && !accountBinding ? (
                                    bindFilters
                                ) : null
                            }
                        >
                            <DataTable
                                data={accountBindingData ? [accountBindingData] : []}
                                getRowId={(row) => row.account_number}
                                emptyLabel={t('customers.no_accounts')}
                                showSearch={false}
                                directActions
                                loading={accountLookupLoading}
                                className="shadow-none"
                                actions={(row) =>
                                    can('customers.update') ? (
                                        <TableActionButton
                                            label={t('customers.remove_account')}
                                            icon={UnlinkIcon}
                                            tone="danger"
                                            size="sm"
                                            onClick={() => setUnbindAccount(true)}
                                        />
                                    ) : null
                                }
                                columns={[
                                    {
                                        id: 'service_type',
                                        header: t('customers.service_type'),
                                        mobile: 'meta',
                                        searchValue: (row) => row.service_type ?? '',
                                        cell: (row) => <span>{row.service_type || '-'}</span>,
                                    },
                                    {
                                        id: 'account_number',
                                        header: t('customers.account_number'),
                                        className: 'font-mono text-[12px]',
                                        mobile: 'title',
                                        searchValue: (row) => row.account_number,
                                        cell: (row) => <span>{row.account_number}</span>,
                                    },
                                    {
                                        id: 'package_name',
                                        header: t('customers.package_name'),
                                        mobile: 'subtitle',
                                        searchValue: (row) => row.package_name ?? '',
                                        cell: (row) => (
                                            <span className={!row.package_name ? 'text-muted-foreground' : undefined}>
                                                {row.package_name || '-'}
                                            </span>
                                        ),
                                    },
                                    {
                                        id: 'address',
                                        header: t('common.address'),
                                        mobile: 'badge',
                                        cell: (row) => <span>{row.address ? truncateText(row.address, 15) : '-'}</span>,
                                    },
                                    {
                                        id: 'starttime',
                                        header: t('common.start_date'),
                                        mobile: 'meta',
                                        cell: (row) => <span>{row.starttime ? formatDate(row.starttime) : '-'}</span>,
                                    },
                                    {
                                        id: 'endtime',
                                        header: t('common.due_date'),
                                        mobile: 'meta',
                                        cell: (row) => <span>{row.endtime ? formatDate(row.endtime) : '-'}</span>,
                                    },
                                ]}
                            />
                        </DetailSection>

                        <DetailSection
                            icon={HistoryIcon}
                            title={t('customers.package_history')}
                            description={t('customers.package_history_hint')}
                            actions={packageTabs}
                        >
                            <DataTable
                                data={sortedPackageHistory}
                                getRowId={(row) => String(row.id)}
                                emptyLabel={t('customers.no_packages')}
                                showSearch={false}
                                pagination={packageHistory}
                                visitLoadingKey={packageHistoryTableId}
                                filters={packageHistoryFilterControls}
                                sort={packageSort}
                                direction={packageDirection}
                                onSort={onPackageSort}
                                className="shadow-none"
                                columns={[
                                    {
                                        id: 'package_name',
                                        header: t('customers.package'),
                                        mobile: 'title',
                                        searchValue: (row) => row.package_name ?? '',
                                        cell: (row) => (
                                            <span
                                                className={
                                                    row.status === 'expired' ? 'text-muted-foreground' : undefined
                                                }
                                            >
                                                {row.package_name || '—'}
                                            </span>
                                        ),
                                    },
                                    {
                                        id: 'cg_net_account',
                                        header: t('customers.account_number'),
                                        mobile: 'meta',
                                        searchValue: (row) => row.cg_net_account ?? '',
                                        cell: (row) => (
                                            <span className="font-mono text-[12px]">{row.cg_net_account || '—'}</span>
                                        ),
                                    },
                                    ...(can('customers.view_password')
                                        ? [
                                              {
                                                  id: 'activation_password',
                                                  header: t('auth.password'),
                                                  cell: (row: PackageRow) => {
                                                      if (!row.activation_password) return '—';

                                                      const revealed = revealedPackagePasswords.has(row.id);

                                                      return (
                                                          <span className="flex items-center gap-1.5">
                                                              <span className="font-mono text-[12px]">
                                                                  {revealed ? row.activation_password : '••••••'}
                                                              </span>
                                                              <Button
                                                                  type="button"
                                                                  variant="ghost"
                                                                  size="icon"
                                                                  className="size-6 min-h-6 min-w-6 p-0 text-muted-foreground hover:bg-transparent hover:text-primary active:bg-transparent"
                                                                  onClick={() =>
                                                                      setRevealedPackagePasswords((current) => {
                                                                          const next = new Set(current);
                                                                          if (next.has(row.id)) next.delete(row.id);
                                                                          else next.add(row.id);
                                                                          return next;
                                                                      })
                                                                  }
                                                                  aria-label={
                                                                      revealed
                                                                          ? t('auth.hide_password')
                                                                          : t('auth.show_password')
                                                                  }
                                                                  aria-pressed={revealed}
                                                              >
                                                                  {revealed ? (
                                                                      <EyeOffIcon className="size-3.5" />
                                                                  ) : (
                                                                      <EyeIcon className="size-3.5" />
                                                                  )}
                                                              </Button>
                                                          </span>
                                                      );
                                                  },
                                              },
                                          ]
                                        : []),
                                    {
                                        id: 'starts_at',
                                        header: t('package_orders.starts_at'),
                                        mobile: 'meta',
                                        sortable: true,
                                        searchValue: (row) => row.starts_at ?? '',
                                        cell: (row) => (
                                            <span className="text-[12px]">
                                                {row.starts_at ? formatDateTime(row.starts_at) : '—'}
                                            </span>
                                        ),
                                    },
                                    {
                                        id: 'expires_at',
                                        header: t('package_orders.expires_at'),
                                        mobile: 'subtitle',
                                        sortable: true,
                                        searchValue: (row) => row.expires_at ?? '',
                                        cell: (row) => (
                                            <span className="text-[12px]">
                                                {row.expires_at ? formatDateTime(row.expires_at) : '—'}
                                            </span>
                                        ),
                                    },
                                    {
                                        id: 'status',
                                        header: t('common.status'),
                                        mobile: 'badge',
                                        searchValue: (row) => t(`status.${row.status}`),
                                        cell: (row) => <StatusBadge status={row.status} />,
                                    },
                                ]}
                            />
                        </DetailSection>

                        <DetailSection
                            icon={RefreshCwIcon}
                            title={t('customers.recharge_history')}
                            description={t('customers.recharge_history_hint')}
                        >
                            <DataTable
                                data={rechargeHistory.data}
                                getRowId={(row) => String(row.id)}
                                emptyLabel={t('customers.no_recharges')}
                                showSearch={false}
                                className="shadow-none"
                                pagination={rechargeHistory}
                                filters={rechargeHistoryFilterControls}
                                columns={[
                                    {
                                        id: 'package_name',
                                        header: t('customers.package'),
                                        mobile: 'title',
                                        searchValue: (row) => row.package_name ?? '',
                                        cell: (row) => <span>{row.package_name || '—'}</span>,
                                    },
                                    {
                                        id: 'account_number',
                                        header: t('customers.account_number'),
                                        mobile: 'subtitle',
                                        searchValue: (row) => row.account_number,
                                        cell: (row) => (
                                            <span className="font-mono text-[12px]">{row.account_number || '—'}</span>
                                        ),
                                    },
                                    {
                                        id: 'service_type',
                                        header: t('customers.service_type'),
                                        mobile: 'meta',
                                        searchValue: (row) => row.service_type,
                                        cell: (row) => <span>{row.service_type || '—'}</span>,
                                    },
                                    {
                                        id: 'amount',
                                        header: t('customers.amount'),
                                        className: 'tabular-nums',
                                        mobile: 'meta',
                                        searchValue: (row) => row.amount,
                                        cell: (row) => (
                                            <span className="text-[12px] tabular-nums">
                                                {Number(row.amount).toFixed(2)} {t('billing_report.points')}
                                            </span>
                                        ),
                                    },
                                    {
                                        id: 'status',
                                        header: t('common.status'),
                                        mobile: 'badge',
                                        searchValue: (row) => t(`status.${row.status}`),
                                        cell: (row) => <StatusBadge status={row.status} />,
                                    },
                                    {
                                        id: 'created_at',
                                        header: t('common.created_at'),
                                        className: 'text-[12px]',
                                        mobile: 'meta',
                                        searchValue: (row) => row.created_at ?? '',
                                        cell: (row) => formatDateTime(row.created_at),
                                    },
                                ]}
                            />
                        </DetailSection>

                        <DetailSection
                            icon={TicketIcon}
                            title={t('customers.top_up_history')}
                            description={t('customers.top_up_history_hint')}
                        >
                            <DataTable
                                data={topUpHistory.data}
                                getRowId={(row) => String(row.id)}
                                emptyLabel={t('customers.no_top_ups')}
                                showSearch={false}
                                className="shadow-none"
                                pagination={topUpHistory}
                                filters={topUpHistoryFilterControls}
                                columns={[
                                    {
                                        id: 'serial_no',
                                        header: t('customers.serial_no'),
                                        mobile: 'title',
                                        searchValue: (row) => row.serial_no,
                                        cell: (row) => <span className="font-mono text-[12px]">{row.serial_no}</span>,
                                    },
                                    {
                                        id: 'amount',
                                        header: t('customers.amount'),
                                        className: 'tabular-nums',
                                        mobile: 'subtitle',
                                        searchValue: (row) => row.amount,
                                        cell: (row) => (
                                            <span className="font-heading">
                                                <span className="tabular-nums text-primary text-[14px]">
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
                                        searchValue: (row) => t(`status.${row.status}`),
                                        cell: (row) => <StatusBadge status={row.status} />,
                                    },
                                    {
                                        id: 'redeemed_at',
                                        header: t('customers.redeemed_at'),
                                        className: 'text-[12px]',
                                        mobile: 'meta',
                                        searchValue: (row) => row.redeemed_at ?? '',
                                        cell: (row) => formatDateTime(row.redeemed_at),
                                    },
                                ]}
                            />
                        </DetailSection>
                    </>
                ) : null}

                {!showAllTransactions && canUpdate ? (
                    <div className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-surface/95 p-3 backdrop-blur-sm sm:hidden">
                        <div className="flex flex-col gap-2">
                            <Button type="button" size="sm" onClick={openBindDialog}>
                                <Link2Icon />
                                {t('customers.bind_account')}
                            </Button>
                            <Button
                                type="button"
                                variant={customer.status === 'active' ? 'destructive' : 'primary'}
                                className="w-full"
                                onClick={() => setStatusOpen(true)}
                            >
                                {customer.status === 'active' ? <BanIcon /> : <UserCheckIcon />}
                                {customer.status === 'active' ? t('customers.suspend') : t('customers.reactivate')}
                            </Button>
                        </div>
                    </div>
                ) : null}

                {showAllTransactions && transactionPage ? (
                    <TransactionsTable
                        transactions={transactionPage}
                        filters={transactionFilters}
                        type_totals={transactionTypeTotals}
                        filterOptions={transactionFilterOptions}
                        scope="customer"
                        baseUrl={`/customers/${customer.id}`}
                        embeddedCustomer
                    />
                ) : null}
            </PageContent>

            <CustomerFormDialog open={formOpen} onOpenChange={setFormOpen} customer={customer} />

            {can('customers.adjust_balance') ? (
                <WalletAdjustDialog open={adjustOpen} onOpenChange={setAdjustOpen} customerId={customer.id} />
            ) : null}

            <FormDialog
                open={bindOpen}
                onOpenChange={setBindOpen}
                title={t('customers.bind_account')}
                description={t('customers.broadband_hint')}
                icon={Link2Icon}
                size="sm"
            >
                <form className="flex min-h-0 flex-1 flex-col" onSubmit={submitBindForm}>
                    <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-5">
                        <FormField label={t('customers.service_type')} htmlFor="bind-service-type" required>
                            <Select
                                value={bindForm.data.service_type}
                                onValueChange={(value) => {
                                    bindForm.clearErrors('account_number');
                                    bindForm.setData('service_type', value);
                                    setBindTouched(true);
                                }}
                            >
                                <SelectTrigger id="bind-service-type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="FTTH">FTTH</SelectItem>
                                    <SelectItem value="CG">CG Router</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>

                        <FormField
                            label={t('customers.account_number')}
                            htmlFor="bind-account-number"
                            error={bindError}
                            icon={HashIcon}
                            required
                        >
                            <Input
                                id="bind-account-number"
                                value={bindForm.data.account_number}
                                onChange={(event) => {
                                    bindForm.clearErrors('account_number');
                                    bindForm.setData('account_number', event.target.value);
                                    setBindTouched(true);
                                }}
                                onBlur={() => setBindTouched(true)}
                                autoComplete="off"
                                aria-required="true"
                                aria-invalid={Boolean(bindError)}
                            />
                        </FormField>
                    </div>

                    <FormActionBar
                        mode="create"
                        processing={bindForm.processing}
                        onCancel={() => setBindOpen(false)}
                        submitLabel={t('customers.bind_account')}
                    />
                </form>
            </FormDialog>

            <ConfirmDialog
                open={statusOpen}
                onOpenChange={setStatusOpen}
                title={customer.status === 'active' ? t('customers.suspend_title') : t('customers.reactivate_title')}
                description={
                    customer.status === 'active'
                        ? t('customers.suspend_description')
                        : t('customers.reactivate_description')
                }
                confirmLabel={customer.status === 'active' ? t('customers.suspend') : t('customers.reactivate')}
                destructive={customer.status === 'active'}
                processing={statusProcessing}
                onConfirm={() => {
                    router.patch(
                        `/customers/${customer.id}/status`,
                        { status: nextStatus },
                        {
                            preserveScroll: true,
                            onStart: () => setStatusProcessing(true),
                            onFinish: () => setStatusProcessing(false),
                            onSuccess: () => setStatusOpen(false),
                        },
                    );
                }}
            />

            <ConfirmDialog
                open={sessionOpen}
                onOpenChange={setSessionOpen}
                title={t('customers.remove_session_title')}
                description={t('customers.remove_session_description')}
                confirmLabel={t('customers.remove_session')}
                destructive
                processing={sessionProcessing}
                onConfirm={() => {
                    router.delete(`/customers/${customer.id}/session`, {
                        preserveScroll: true,
                        onStart: () => setSessionProcessing(true),
                        onFinish: () => setSessionProcessing(false),
                        onSuccess: () => setSessionOpen(false),
                    });
                }}
            />

            <ConfirmDialog
                open={unbindAccount}
                onOpenChange={(open) => {
                    if (!open) {
                        setUnbindAccount(false);
                    }
                }}
                title={t('customers.remove_account_title')}
                description={t('customers.remove_account_description')}
                confirmLabel={t('customers.remove_account')}
                destructive
                processing={unbindProcessing}
                onConfirm={() => {
                    if (!unbindAccount) {
                        return;
                    }

                    router.delete(`/customers/${customer.id}/accounts`, {
                        preserveScroll: true,
                        onStart: () => setUnbindProcessing(true),
                        onFinish: () => setUnbindProcessing(false),
                        onSuccess: () => setUnbindAccount(false),
                    });
                }}
            />
        </>
    );
}
