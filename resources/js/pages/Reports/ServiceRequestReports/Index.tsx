import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    BarChart3Icon,
    CalendarDays,
    BookX,
    XCircle,
    ClipboardList,
    CircleCheckBig,
    PackageIcon,
    PieChartIcon,
    RefreshCcw,
    RotateCcw,
    SlidersHorizontal,
    TrendingUpIcon,
    ScanEye,
} from 'lucide-react';
import { BarListChart, DistributionChart, TrendChart } from '@/components/ui/charts';
import { BackButton } from '@/components/BackButton';
import { MultiSelect } from '@/components/MultiSelect';
import type { MultiSelectOption } from '@/components/MultiSelect';
import { buildWindowedPaginationLinks, Pagination } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { SearchInput } from '@/components/SearchInput';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { FormControl } from '@/components/ui/form-control';
import { FormField } from '@/components/ui/form-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useReturnTo } from '@/hooks/useReturnTo';
import { useTranslation } from '@/hooks/useTranslation';
import { cn } from '@/lib/utils';

type Filters = {
    mode: 'yearly' | 'date_range';
    year: string;
    from: string;
    to: string;
    type: string;
    status: string;
};

type Props = {
    filters: Filters;
    years: { value: string; label: string }[];
    statuses: string[];
    summary: {
        total_requests: number;
        pending_requests: number;
        completed_requests: number;
        cancelled_requests: number;
        rejected_requests: number;
    };
    request_volume: { label: string; requests: number }[];
    request_types: { type: string; label: string; count: number }[];
    service_types: { service_type: string; count: number }[];
    failure_types: {
        type: string;
        name_en: string;
        name_my: string;
        name_zh: string;
        count: number;
    }[];
    installation_packages: { name: string; speed: string | null; count: number; quantity: number }[];
    change_plan_packages: {
        service_type: string;
        current_package_detail: PackageDetail | null;
        new_package_detail: PackageDetail | null;
        count: number;
    }[];
    request_statuses: { status: string; label: string; count: number }[];
};

type PackageDetail = {
    network_name?: { en?: string | null; my?: string | null; zh?: string | null } | null;
    speed?: { mbps?: number | string | null } | null;
    term?: { months?: number | string | null } | null;
};

const numberFormat = new Intl.NumberFormat();
const changePlanPageSize = 10;
const requestTypePaths: Record<string, string> = {
    installation_application: '/service-requests/installations',
    failure_report: '/service-requests/failures',
    relocation: '/service-requests/relocations',
    change_plan: '/service-requests/change-plan',
    change_password: '/service-requests/change-password',
};

const packageDetailKey = (detail: PackageDetail | null) => JSON.stringify(detail) ?? 'null';

type InstallationPackageGroup = {
    name: string;
    count: number;
    quantity: number;
    breakdown: { name: string; count: number }[];
};

function groupInstallationPackages(packages: Props['installation_packages']): InstallationPackageGroup[] {
    const groups = new Map<string, InstallationPackageGroup>();

    packages.forEach((item) => {
        const name = item.name.replace(/_?(?:\d+个?月|月)$/u, '');
        const group = groups.get(name) ?? { name, count: 0, quantity: 0, breakdown: [] };
        const originalPackage = group.breakdown.find((row) => row.name === item.name);

        group.count += item.count;
        group.quantity += item.quantity;
        if (originalPackage) {
            originalPackage.count += item.count;
        } else {
            group.breakdown.push({ name: item.name, count: item.count });
        }
        groups.set(name, group);
    });

    return [...groups.values()].sort((left, right) => right.count - left.count);
}

const installationPackageColor = (index: number) => `hsl(${Math.round((index * 137.508) % 360)} 65% 48%)`;

const requestStatusColors: Record<string, string> = {
    approved: '#22C55E',
    cancelled: '#64748B',
    completed: '#22C55E',
    failed: '#E11D48',
    in_progress: '#3B82F6',
    pending: '#F59E0B',
    rejected: '#E11D48',
    under_review: '#F59E0B',
};

const titleCaseStatus = (status: string) =>
    status
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');

export default function ServiceRequestReportsIndex({
    filters: reportFilters,
    years,
    statuses,
    summary,
    request_volume,
    request_types,
    service_types,
    failure_types,
    installation_packages,
    change_plan_packages,
    request_statuses,
}: Props) {
    const { t, locale } = useTranslation();
    const returnTo = useReturnTo('/reports');
    const [filters, setFilters] = useState(reportFilters);
    const [dateError, setDateError] = useState<string>();
    const [reportError, setReportError] = useState<string>();
    const [isLoading, setIsLoading] = useState(false);
    const [currentPackageFilters, setCurrentPackageFilters] = useState<string[]>([]);
    const [newPackageFilters, setNewPackageFilters] = useState<string[]>([]);
    const [changePlanSearch, setChangePlanSearch] = useState('');
    const [changePlanPage, setChangePlanPage] = useState(1);
    const statusLabel = (status: string) => {
        const key = `status.${status}`;
        const translated = t(key);

        return translated === key ? titleCaseStatus(status) : translated;
    };
    const requestTypeLabel = (type: string, fallback: string) => {
        const key = `service_request_report.types.${type}`;
        const translated = t(key);

        return translated === key ? fallback : translated;
    };
    const serviceTypeLabel = (serviceType: string) => {
        const labels: Record<string, string> = {
            CG: t('customer_report.service_cg_router'),
            'CG Router': t('customer_report.service_cg_router'),
            FTTH: t('customer_report.service_ftth'),
        };

        return serviceType === 'Unknown' ? t('customer_report.unknown') : (labels[serviceType] ?? serviceType);
    };
    const failureTypeLabel = (failureType: Props['failure_types'][number]) => {
        const label =
            locale === 'my' ? failureType.name_my : locale === 'zh' ? failureType.name_zh : failureType.name_en;

        return label.trim() || failureType.type;
    };
    const mostFrequentFailureType = failure_types.reduce<Props['failure_types'][number] | null>(
        (mostFrequent, failureType) =>
            !mostFrequent || failureType.count > mostFrequent.count ? failureType : mostFrequent,
        null,
    );
    const packageLabel = (detail: PackageDetail | null) => {
        if (!detail) {
            return '—';
        }

        const networkName =
            (locale === 'my' ? detail.network_name?.my : locale === 'zh' ? detail.network_name?.zh : null) ??
            detail.network_name?.en;
        const speed = detail.speed?.mbps != null ? `${detail.speed.mbps} Mbps` : null;
        const months = detail.term?.months;
        const term = months != null ? `${months} ${t(months === 1 ? 'month' : 'months')}` : null;
        const parts = [networkName, speed, term].filter(Boolean);

        return parts.length > 0 ? parts.join(' - ') : '—';
    };
    const currentPackageOptions: MultiSelectOption[] = [
        ...new Map(
            change_plan_packages.map((row) => [
                packageDetailKey(row.current_package_detail),
                packageLabel(row.current_package_detail),
            ]),
        ),
    ].map(([value, label]) => ({ value, label, icon: PackageIcon }));
    const newPackageOptions: MultiSelectOption[] = [
        ...new Map(
            change_plan_packages.map((row) => [
                packageDetailKey(row.new_package_detail),
                packageLabel(row.new_package_detail),
            ]),
        ),
    ].map(([value, label]) => ({ value, label, icon: PackageIcon }));
    const changePlanSearchQuery = changePlanSearch.trim().toLowerCase();
    const filteredChangePlanPackages = change_plan_packages.filter((row) => {
        const matchesSearch =
            !changePlanSearchQuery ||
            [
                serviceTypeLabel(row.service_type),
                packageLabel(row.current_package_detail),
                packageLabel(row.new_package_detail),
                String(row.count),
            ].some((value) => value.toLowerCase().includes(changePlanSearchQuery));

        return (
            matchesSearch &&
            (currentPackageFilters.length === 0 ||
                currentPackageFilters.includes(packageDetailKey(row.current_package_detail))) &&
            (newPackageFilters.length === 0 || newPackageFilters.includes(packageDetailKey(row.new_package_detail)))
        );
    });
    const changePlanLastPage = Math.max(1, Math.ceil(filteredChangePlanPackages.length / changePlanPageSize));
    const currentChangePlanPage = Math.min(changePlanPage, changePlanLastPage);
    const changePlanOffset = (currentChangePlanPage - 1) * changePlanPageSize;
    const paginatedChangePlanPackages = filteredChangePlanPackages.slice(
        changePlanOffset,
        changePlanOffset + changePlanPageSize,
    );
    const changePlanPagination = {
        from: filteredChangePlanPackages.length > 0 ? changePlanOffset + 1 : null,
        to:
            filteredChangePlanPackages.length > 0
                ? Math.min(changePlanOffset + changePlanPageSize, filteredChangePlanPackages.length)
                : null,
        total: filteredChangePlanPackages.length,
        links: buildWindowedPaginationLinks(
            currentChangePlanPage,
            changePlanLastPage,
            t('common.previous_page'),
            t('common.next_page'),
        ),
    };

    useEffect(() => {
        setFilters(reportFilters);
        setDateError(undefined);
    }, [reportFilters]);

    useEffect(() => {
        setCurrentPackageFilters([]);
        setNewPackageFilters([]);
        setChangePlanSearch('');
        setChangePlanPage(1);
    }, [change_plan_packages]);

    const resetFilters = () => router.get('/reports/service-requests', {}, { preserveState: false, replace: true });

    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (filters.mode === 'date_range' && filters.from && filters.to && filters.to < filters.from) {
            setDateError(t('service_request_report.errors.invalid_date_range'));
            return;
        }

        setDateError(undefined);
        setReportError(undefined);
        router.get(
            '/reports/service-requests',
            {
                mode: filters.mode,
                year: filters.mode === 'yearly' ? filters.year : undefined,
                from: filters.mode === 'date_range' ? filters.from : undefined,
                to: filters.mode === 'date_range' ? filters.to : undefined,
                type: filters.type === 'all' ? undefined : filters.type,
                status: filters.status === 'all' ? undefined : filters.status,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setIsLoading(true),
                onError: (errors) => {
                    setReportError(Object.values(errors)[0] ?? t('service_request_report.errors.load'));
                },
                onHttpException: () => {
                    setReportError(t('service_request_report.errors.http'));
                    return false;
                },
                onNetworkError: () => {
                    setReportError(t('service_request_report.errors.network'));
                    return false;
                },
                onFinish: () => setIsLoading(false),
            },
        );
    };

    const summaryCards = [
        {
            label: t('requests.total_requests'),
            value: summary.total_requests,
            note: t('service_request_report.summary.total_note'),
            icon: ClipboardList,
            status: 'all',
        },
        ...(['all', 'failure_report'].includes(reportFilters.type) &&
        mostFrequentFailureType &&
        mostFrequentFailureType.count > 0
            ? [
                  {
                      label: t('service_request_report.summary.top_failure_type'),
                      value: numberFormat.format(mostFrequentFailureType.count),
                      note: failureTypeLabel(mostFrequentFailureType),
                      icon: PieChartIcon,
                      status: 'all',
                  },
              ]
            : []),
        {
            label: t('requests.under_review_requests'),
            value: summary.pending_requests,
            note: t('service_request_report.summary.pending_note'),
            icon: ScanEye,
            status: 'under_review',
        },
        {
            label: t('requests.approved_requests'),
            value: summary.completed_requests,
            note: t('service_request_report.summary.completed_note'),
            icon: CircleCheckBig,
            status: 'approved',
        },
        {
            label: t('requests.cancelled_requests'),
            value: summary.cancelled_requests,
            note: t('service_request_report.summary.cancelled_note'),
            icon: BookX,
            status: 'cancelled',
        },
        ...(reportFilters.type === 'installation_application'
            ? [
                  {
                      label: t('requests.rejected_requests'),
                      value: summary.rejected_requests,
                      note: t('service_request_report.summary.rejected_note'),
                      icon: XCircle,
                      status: 'rejected',
                  },
              ]
            : []),
    ];

    const hasRequests = summary.total_requests > 0;
    const installationPackageGroups = groupInstallationPackages(installation_packages);
    const chartSkeleton = (
        <div
            className="flex h-64 items-end gap-3 px-5 pb-5"
            aria-label={t('service_request_report.loading_chart')}
            role="status"
        >
            {[42, 68, 53, 84, 61, 75, 48, 90, 57, 72, 46, 65].map((height, index) => (
                <div key={index} className="flex-1 animate-pulse rounded-t bg-muted" style={{ height: `${height}%` }} />
            ))}
        </div>
    );

    return (
        <>
            <Head title={t('menu.service_request_reports')} />

            <PageContent className="gap-3 lg:gap-3.5">
                <div className="flex items-center justify-between gap-3">
                    <PageHeader
                        title={t('menu.service_request_reports')}
                        description={t('menu.service_request_reports_description')}
                        className="min-w-0 flex-1 break-words"
                    />
                    <BackButton href={returnTo} />
                </div>

                <form onSubmit={applyFilters}>
                    <Card>
                        <CardContent>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 xl:items-end">
                                <FormField
                                    label={t('service_request_report.filters.period')}
                                    htmlFor="service-request-mode"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <FormControl icon={CalendarDays}>
                                        <Select
                                            value={filters.mode}
                                            onValueChange={(mode: Filters['mode']) => setFilters({ ...filters, mode })}
                                        >
                                            <SelectTrigger
                                                id="service-request-mode"
                                                className="h-10 w-full text-[12px]"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent className="[&_[data-slot=select-item]]:text-[12px]">
                                                <SelectItem value="yearly">
                                                    {t('service_request_report.filters.yearly')}
                                                </SelectItem>
                                                <SelectItem value="date_range">
                                                    {t('service_request_report.filters.date_range')}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </FormControl>
                                </FormField>

                                {filters.mode === 'yearly' ? (
                                    <FormField
                                        label={t('service_request_report.filters.year')}
                                        htmlFor="service-request-year"
                                        className="min-w-0"
                                        labelClassName="text-[13px]"
                                    >
                                        <Select
                                            value={filters.year}
                                            onValueChange={(year) => setFilters({ ...filters, year })}
                                        >
                                            <SelectTrigger id="service-request-year" className="h-10 w-full text-xs">
                                                <SelectValue
                                                    placeholder={t('service_request_report.filters.select_year')}
                                                />
                                            </SelectTrigger>
                                            <SelectContent className="[&_[data-slot=select-item]]:text-xs">
                                                {years.map((year) => (
                                                    <SelectItem key={year.value} value={year.value}>
                                                        {year.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                ) : (
                                    <>
                                        <FormField
                                            label={t('service_request_report.filters.start_date')}
                                            htmlFor="service-request-from"
                                            icon={CalendarDays}
                                            error={dateError}
                                            className="min-w-0"
                                            labelClassName="text-[13px]"
                                        >
                                            <DatePicker
                                                id="service-request-from"
                                                value={filters.from}
                                                max={filters.to || undefined}
                                                className="text-xs"
                                                onChange={(from) => {
                                                    setDateError(undefined);
                                                    setFilters({ ...filters, from });
                                                }}
                                            />
                                        </FormField>
                                        <FormField
                                            label={t('service_request_report.filters.end_date')}
                                            htmlFor="service-request-to"
                                            icon={CalendarDays}
                                            error={dateError}
                                            className="min-w-0"
                                            labelClassName="text-[13px]"
                                        >
                                            <DatePicker
                                                id="service-request-to"
                                                value={filters.to}
                                                min={filters.from || undefined}
                                                className="text-xs"
                                                onChange={(to) => {
                                                    setDateError(undefined);
                                                    setFilters({ ...filters, to });
                                                }}
                                            />
                                        </FormField>
                                    </>
                                )}

                                <FormField
                                    label={t('service_request_report.filters.request_type')}
                                    htmlFor="service-request-type"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={filters.type}
                                        onValueChange={(type) => setFilters({ ...filters, type })}
                                    >
                                        <SelectTrigger id="service-request-type" className="h-10 w-full text-[12px]">
                                            <SelectValue
                                                placeholder={t('service_request_report.filters.all_request_types')}
                                            />
                                        </SelectTrigger>
                                        <SelectContent className="[&_[data-slot=select-item]]:text-[12px]">
                                            <SelectItem value="all">
                                                {t('service_request_report.actions.all')}
                                            </SelectItem>
                                            {request_types.map(({ type, label }) => (
                                                <SelectItem key={type} value={type}>
                                                    {requestTypeLabel(type, label)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField
                                    label={t('service_request_report.filters.status')}
                                    htmlFor="service-request-status"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={filters.status}
                                        onValueChange={(status) => setFilters({ ...filters, status })}
                                    >
                                        <SelectTrigger id="service-request-status" className="h-10 w-full text-[12px]">
                                            <SelectValue
                                                placeholder={t('service_request_report.filters.all_statuses')}
                                            />
                                        </SelectTrigger>
                                        <SelectContent className="[&_[data-slot=select-item]]:text-[12px]">
                                            <SelectItem value="all">
                                                {t('service_request_report.actions.all')}
                                            </SelectItem>
                                            {statuses.map((status) => (
                                                <SelectItem key={status} value={status}>
                                                    {statusLabel(status)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField
                                    label={'\u00a0'}
                                    htmlFor="service-request-report-actions"
                                    className="w-full min-w-0 sm:col-span-2 lg:col-span-2"
                                    labelClassName="text-[13px]"
                                >
                                    <div className="grid grid-cols-1 gap-2 sm:flex">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="h-10 min-h-10 w-full shrink-0 gap-2 px-3 whitespace-nowrap sm:w-auto"
                                            onClick={resetFilters}
                                            disabled={isLoading}
                                        >
                                            <RotateCcw className="size-4" />
                                            {t('service_request_report.actions.reset')}
                                        </Button>

                                        <Button
                                            type="submit"
                                            id="service-request-report-actions"
                                            size="sm"
                                            className="h-10 min-h-10 w-full shrink-0 gap-2 px-3 whitespace-nowrap sm:w-auto"
                                            disabled={isLoading}
                                        >
                                            <SlidersHorizontal className="size-4" />
                                            {isLoading
                                                ? t('service_request_report.actions.loading')
                                                : t('service_request_report.actions.apply')}
                                        </Button>
                                    </div>
                                </FormField>
                            </div>
                            {reportError ? (
                                <p className="mt-3 text-sm text-destructive" role="alert">
                                    {reportError}
                                </p>
                            ) : null}
                        </CardContent>
                    </Card>
                </form>

                <div
                    className={cn(
                        'grid grid-cols-1 gap-5 sm:grid-cols-2',
                        summaryCards.length >= 6
                            ? '2xl:grid-cols-6'
                            : summaryCards.length === 5
                              ? '2xl:grid-cols-5'
                              : '2xl:grid-cols-4',
                    )}
                >
                    {summaryCards.map(({ label, value, note, icon: Icon, status }) => {
                        const card = (
                            <Card className="gap-2 py-4">
                                <CardContent className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">{label}</p>
                                        {isLoading ? (
                                            <div
                                                className="mt-2 h-7 w-24 animate-pulse rounded bg-muted"
                                                role="status"
                                            />
                                        ) : (
                                            <p className="mt-2 break-words font-heading text-xl font-semibold tabular-nums">
                                                {typeof value === 'number' ? numberFormat.format(value) : value}
                                            </p>
                                        )}
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {!isLoading && !hasRequests
                                                ? t('service_request_report.summary.no_requests')
                                                : note}
                                        </p>
                                    </div>
                                    <Icon className="size-4 shrink-0 text-primary" aria-hidden="true" />
                                </CardContent>
                            </Card>
                        );
                        const requestTypePath = requestTypePaths[reportFilters.type];

                        return requestTypePath ? (
                            <Link
                                key={label}
                                href={`${requestTypePath}?status=${status}`}
                                className="block rounded-xl transition-shadow hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                aria-label={`${label}: ${value}`}
                            >
                                {card}
                            </Link>
                        ) : (
                            <div key={label}>{card}</div>
                        );
                    })}
                </div>

                <div className="grid grid-cols-1 gap-3 2xl:grid-cols-[1.45fr_1fr]">
                    <TrendChart
                        data={request_volume.map((row) => ({
                            date: row.label,
                            requests: row.requests,
                        }))}
                        title={t('service_request_report.volume.title')}
                        description={t('service_request_report.volume.description')}
                        icon={<TrendingUpIcon className="size-3.5" strokeWidth={1.85} />}
                        showLegend
                        series={[
                            {
                                dataKey: 'requests',
                                label: t('service_request_report.chart.requests'),
                                color: '#4F46E5',
                            },
                        ]}
                    />

                    <DistributionChart
                        data={service_types.map((row, index) => ({
                            name: serviceTypeLabel(row.service_type),
                            value: row.count,
                            color: ['#4F46E5', '#14B8A6', '#94A3B8', '#F59E0B'][index % 4],
                        }))}
                        title={t('service_request_report.service_types.title')}
                        description={t('service_request_report.service_types.description')}
                        icon={<PieChartIcon className="size-3.5" strokeWidth={1.85} />}
                        total={service_types.reduce((sum, row) => sum + row.count, 0)}
                        totalLabel={t('service_request_report.chart.requests')}
                    />
                </div>

                <div className="grid grid-cols-1 gap-3 2xl:grid-cols-[1.45fr_1fr]">
                    {reportFilters.type === 'change_plan' ? (
                        <Card className="2xl:col-span-2">
                            <CardContent className="space-y-3">
                                <div>
                                    <h2 className="text-sm font-semibold">
                                        {t('service_request_report.change_plan_packages.title')}
                                    </h2>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t('service_request_report.change_plan_packages.description')}
                                    </p>
                                </div>
                                <div className="flex w-full max-w-4xl flex-wrap gap-3">
                                    <FormField
                                        label={t('common.search')}
                                        htmlFor="change-plan-package-search"
                                        className="w-full sm:w-64 mr-4"
                                        labelClassName="text-[13px]"
                                    >
                                        <SearchInput
                                            id="change-plan-package-search"
                                            value={changePlanSearch}
                                            onChange={(value) => {
                                                setChangePlanSearch(value);
                                                setChangePlanPage(1);
                                            }}
                                            placeholder={t('change_plan.search_placeholder')}
                                            size="sm"
                                        />
                                    </FormField>
                                    <FormField
                                        label={t('service_request_report.change_plan_packages.current_package')}
                                        htmlFor="change-plan-current-package-filter"
                                        className="w-full sm:w-64"
                                        labelClassName="text-[13px]"
                                    >
                                        <MultiSelect
                                            id="change-plan-current-package-filter"
                                            values={currentPackageFilters}
                                            options={currentPackageOptions}
                                            onChange={(values) => {
                                                setCurrentPackageFilters(values);
                                                setChangePlanPage(1);
                                            }}
                                            placeholder={t(
                                                'service_request_report.change_plan_packages.current_package_filter_placeholder',
                                            )}
                                            heading={t('service_request_report.change_plan_packages.current_package')}
                                            className="flex w-64"
                                            showFullOptionLabels
                                        />
                                    </FormField>
                                    <FormField
                                        label={t('service_request_report.change_plan_packages.new_package')}
                                        htmlFor="change-plan-new-package-filter"
                                        className="w-full sm:w-64"
                                        labelClassName="text-[13px]"
                                    >
                                        <MultiSelect
                                            id="change-plan-new-package-filter"
                                            values={newPackageFilters}
                                            options={newPackageOptions}
                                            onChange={(values) => {
                                                setNewPackageFilters(values);
                                                setChangePlanPage(1);
                                            }}
                                            placeholder={t(
                                                'service_request_report.change_plan_packages.new_package_filter_placeholder',
                                            )}
                                            heading={t('service_request_report.change_plan_packages.new_package')}
                                            className="flex w-64"
                                            showFullOptionLabels
                                        />
                                    </FormField>
                                </div>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('service_request_report.change_plan_packages.no')}</TableHead>
                                            <TableHead>
                                                {t(
                                                    'service_request_report.change_plan_packages.request_package_service_type',
                                                )}
                                            </TableHead>
                                            <TableHead>
                                                {t('service_request_report.change_plan_packages.current_package')}
                                            </TableHead>
                                            <TableHead>
                                                {t('service_request_report.change_plan_packages.new_package')}
                                            </TableHead>
                                            <TableHead className="text-right">
                                                {t('service_request_report.change_plan_packages.request_count')}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {paginatedChangePlanPackages.length > 0 ? (
                                            paginatedChangePlanPackages.map((row, index) => {
                                                const currentSpeed = Number(row.current_package_detail?.speed?.mbps);
                                                const newSpeed = Number(row.new_package_detail?.speed?.mbps);
                                                const speedChanged =
                                                    Number.isFinite(currentSpeed) &&
                                                    Number.isFinite(newSpeed) &&
                                                    newSpeed !== currentSpeed;
                                                const SpeedIcon = speedChanged
                                                    ? newSpeed > currentSpeed
                                                        ? ArrowUp
                                                        : ArrowDown
                                                    : RefreshCcw;
                                                const speedIconColor = speedChanged
                                                    ? newSpeed > currentSpeed
                                                        ? 'text-green-600'
                                                        : 'text-red-400'
                                                    : 'text-primary';

                                                return (
                                                    <TableRow key={`${row.service_type}-${index}`}>
                                                        <TableCell>{changePlanOffset + index + 1}</TableCell>
                                                        <TableCell>{serviceTypeLabel(row.service_type)}</TableCell>
                                                        <TableCell>
                                                            {packageLabel(row.current_package_detail)}
                                                        </TableCell>
                                                        <TableCell>
                                                            <span className="flex items-center gap-1.5 truncate font-semibold">
                                                                <SpeedIcon
                                                                    className={`size-5 ${speedIconColor}`}
                                                                    strokeWidth={2.5}
                                                                    aria-hidden="true"
                                                                />
                                                                <span className="truncate">
                                                                    {packageLabel(row.new_package_detail)}
                                                                </span>
                                                            </span>
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {numberFormat.format(row.count)}
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })
                                        ) : (
                                            <TableRow>
                                                <TableCell colSpan={6} className="text-center text-muted-foreground">
                                                    {t('service_request_report.change_plan_packages.empty')}
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </TableBody>
                                </Table>
                                <Pagination
                                    meta={changePlanPagination}
                                    summary={t('common.showing')
                                        .replace(':from', String(changePlanPagination.from ?? 0))
                                        .replace(':to', String(changePlanPagination.to ?? 0))
                                        .replace(':total', numberFormat.format(changePlanPagination.total))}
                                    onPageChange={setChangePlanPage}
                                />
                            </CardContent>
                        </Card>
                    ) : reportFilters.type === 'failure_report' ? (
                        <DistributionChart
                            className="2xl:col-span-2"
                            large
                            data={failure_types.map((row, index) => ({
                                name: failureTypeLabel(row),
                                value: row.count,
                                color: ['#4F46E5', '#14B8A6', '#0EA5E9', '#F59E0B', '#E11D48', '#8B5CF6'][index % 6],
                            }))}
                            title={t('service_request_report.failure_types.title')}
                            description={t('service_request_report.failure_types.description')}
                            icon={<PieChartIcon className="size-3.5" strokeWidth={1.85} />}
                            total={failure_types.reduce((sum, row) => sum + row.count, 0)}
                            totalLabel={t('service_request_report.chart.requests')}
                        />
                    ) : reportFilters.type === 'installation_application' ? (
                        <DistributionChart
                            className="2xl:col-span-2"
                            large
                            data={installationPackageGroups.map((group, index) => ({
                                name: group.name === 'Unknown' ? t('customer_report.unknown') : group.name,
                                value: group.count,
                                quantity: group.quantity,
                                color: installationPackageColor(index),
                                breakdown: group.breakdown,
                            }))}
                            title={t('service_request_report.installation_packages.title')}
                            description={t('service_request_report.installation_packages.description')}
                            icon={<PieChartIcon className="size-3.5" strokeWidth={1.85} />}
                            total={installation_packages.reduce((sum, row) => sum + row.count, 0)}
                            totalLabel={t('service_request_report.chart.requests')}
                            centerLabel={t('service_request_report.installation_packages.tooltip.total')}
                            tooltipLabels={{
                                packageName: t('service_request_report.installation_packages.tooltip.package_name'),
                                count: t('service_request_report.installation_packages.tooltip.count'),
                                totalQuantity: t('service_request_report.installation_packages.tooltip.total_quantity'),
                                totalRequests: t('service_request_report.installation_packages.tooltip.total_requests'),
                            }}
                        />
                    ) : (
                        <BarListChart
                            data={request_types.map((row, index) => ({
                                label: requestTypeLabel(row.type, row.label),
                                value: row.count,
                                color: ['#4F46E5', '#E11D48', '#0EA5E9', '#14B8A6', '#F59E0B'][index % 5],
                            }))}
                            title={t('service_request_report.types.title')}
                            description={t('service_request_report.types.description')}
                            icon={<BarChart3Icon className="size-3.5" strokeWidth={1.85} />}
                            total={request_types.reduce((sum, row) => sum + row.count, 0)}
                        />
                    )}

                    {!['installation_application', 'failure_report', 'change_plan'].includes(reportFilters.type) ? (
                        <BarListChart
                            data={request_statuses.map((row, index) => ({
                                label: statusLabel(row.status),
                                value: row.count,
                                color: requestStatusColors[row.status] ?? ['#4F46E5', '#0EA5E9', '#8B5CF6'][index % 3],
                            }))}
                            title={t('service_request_report.statuses.title')}
                            description={t('service_request_report.statuses.description')}
                            icon={<BarChart3Icon className="size-3.5" strokeWidth={1.85} />}
                            total={request_statuses.reduce((sum, row) => sum + row.count, 0)}
                        />
                    ) : null}
                </div>
            </PageContent>
        </>
    );
}
