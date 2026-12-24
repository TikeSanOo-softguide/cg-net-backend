import { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    Ban,
    BarChart3,
    CalendarX,
    CalendarDays,
    CircleCheck,
    CreditCard,
    PieChartIcon,
    RotateCcw,
    SlidersHorizontal,
    TicketPlus,
    TrendingUpIcon,
} from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { DistributionChart, TrendChart } from '@/components/ui/charts';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { FormControl } from '@/components/ui/form-control';
import { FormField } from '@/components/ui/form-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/useTranslation';
import { formatTopUpNumber, TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';

type Filters = {
    mode: 'yearly' | 'date_range';
    year: string;
    from: string;
    to: string;
    office: string;
    amount: string;
};

type CardHistoryDrilldown = {
    status?: string;
    office?: string;
    amount?: string;
    from?: string;
    to?: string;
    remaining?: boolean;
};

type Props = {
    canViewCardHistory: boolean;
    filters: Filters;
    years: { value: string; label: string }[];
    summary: {
        total_cards: number;
        total_card_value: number;
        best_selling_amount: number | null;
        best_selling_cards: number;
        total_sales_value: number;
        current_inventory_status: {
            used_cards: number;
            used_value: number;
            blocked_cards: number;
            blocked_value: number;
            expired_cards: number;
            expired_value: number;
            remaining_cards: number;
            remaining_value: number;
        };
    };
    trend: {
        label: string;
        period_start: string;
        period_end: string;
        generated: number;
        redeemed: number;
    }[];
    hasCards: boolean;
    officeDistribution: {
        id: number;
        name_en: string | null;
        name_mm: string | null;
        name_zh: string | null;
        code: string | null;
        sold_cards: number;
        sales_value: number;
        remaining_cards: number;
        remaining_value: number;
        best_selling_amount: number | null;
        best_selling_cards: number;
    }[];
    offices: {
        value: string;
        name_en: string;
        name_mm: string;
        name_zh: string;
        code: string | null;
    }[];
    amounts: string[];
};

const numberFormat = new Intl.NumberFormat();
const pointFormat = new Intl.NumberFormat(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const formatPointValue = (value: number) => `${pointFormat.format(value)} ${TOP_UP_CARD_CURRENCY}`;

type OfficeValueTooltipProps = {
    active?: boolean;
    label?: string;
    payload?: { dataKey?: string; value?: number | string }[];
    salesLabel: string;
    remainingLabel: string;
};

function OfficeValueTooltip({ active, label, payload, salesLabel, remainingLabel }: OfficeValueTooltipProps) {
    if (!active || !payload?.length) {
        return null;
    }

    const series = payload.flatMap((entry) => {
        const key = String(entry.dataKey);
        if (key === 'sales') {
            return [{ key, label: salesLabel, color: '#4F46E5', value: entry.value }];
        }
        if (key === 'remaining') {
            return [{ key, label: remainingLabel, color: '#14B8A6', value: entry.value }];
        }
        return [];
    });

    return (
        <div className="min-w-[10.5rem] rounded-[10px] border border-border/70 bg-card px-3 py-2.5 shadow-md">
            {label ? <p className="mb-1.5 text-[10px] font-medium text-muted-foreground">{label}</p> : null}
            <div className="space-y-1.5">
                {series.map((item) => (
                    <div key={item.key} className="flex items-center justify-between gap-4 text-[12px]">
                        <span className="flex items-center gap-1.5 text-muted-foreground">
                            <span className="size-1.5 rounded-full" style={{ background: item.color }} />
                            {item.label}
                        </span>
                        <span className="font-semibold tabular-nums text-foreground">
                            {formatTopUpNumber(Number(item.value ?? 0))} {TOP_UP_CARD_CURRENCY}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function TopUpReportsIndex({
    canViewCardHistory,
    filters: reportFilters,
    years,
    summary,
    trend,
    hasCards,
    officeDistribution,
    offices,
    amounts,
}: Props) {
    const { t, locale } = useTranslation();
    const [filters, setFilters] = useState(reportFilters);
    const [dateError, setDateError] = useState<string>();
    const [isLoading, setIsLoading] = useState(false);

    useEffect(() => {
        setFilters(reportFilters);
        setDateError(undefined);
    }, [reportFilters]);

    const openCardHistory = (overrides: CardHistoryDrilldown = {}) => {
        const query: Record<string, string> = {
            batch: 'all',
            from: overrides.from ?? reportFilters.from,
            to: overrides.to ?? reportFilters.to,
        };
        const office = overrides.office ?? reportFilters.office;
        const amount = overrides.amount ?? reportFilters.amount;

        if (office !== 'all') {
            query.office = office;
        }
        if (amount !== 'all') {
            query.amount = amount;
        }
        if (overrides.status) {
            query.status = overrides.status;
        }
        if (overrides.remaining) {
            query.remaining = '1';
        }
        query.return_to = `${window.location.pathname}${window.location.search}`;

        router.get('/top-up-cards/card-history', query);
    };

    const resetFilters = () => router.get('/reports/top-ups', {}, { preserveState: false, replace: true });

    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (filters.mode === 'date_range' && filters.from && filters.to && filters.to < filters.from) {
            setDateError(t('top_up_report.invalid_date_range'));
            return;
        }

        setDateError(undefined);
        router.get(
            '/reports/top-ups',
            {
                mode: filters.mode,
                year: filters.mode === 'yearly' ? filters.year : undefined,
                from: filters.mode === 'date_range' ? filters.from : undefined,
                to: filters.mode === 'date_range' ? filters.to : undefined,
                office: filters.office === 'all' ? undefined : filters.office,
                amount: filters.amount === 'all' ? undefined : filters.amount,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            },
        );
    };

    const inventoryStatusCards = [
        {
            key: 'total_cards',
            label: t('top_up_report.total_cards'),
            value: formatPointValue(summary.total_card_value),
            count: summary.total_cards,
            icon: TicketPlus,
            detail: t('top_up_cards.card_count_detail').replace(':count', numberFormat.format(summary.total_cards)),
            drilldown: {},
            className: 'border-border/70',
            iconClassName: 'text-primary',
        },
        {
            key: 'best_selling',
            label: t('top_up_report.best_selling_card_type'),
            value: summary.best_selling_amount === null ? '—' : formatPointValue(summary.best_selling_amount),
            count: summary.best_selling_cards,
            detail:
                summary.best_selling_cards > 0
                    ? t('top_up_report.best_selling_detail').replace(
                          ':count',
                          numberFormat.format(summary.best_selling_cards),
                      )
                    : undefined,
            drilldown:
                summary.best_selling_amount === null
                    ? null
                    : { status: 'used', amount: String(summary.best_selling_amount) },
            icon: TicketPlus,
            className: 'border-border/70',
            iconClassName: 'text-primary',
        },
        {
            key: 'used_cards',
            label: t('top_up_cards.total_used_card_value_summary'),
            value: formatPointValue(summary.current_inventory_status.used_value),
            count: summary.current_inventory_status.used_cards,
            detail: t('top_up_cards.card_count_detail').replace(
                ':count',
                numberFormat.format(summary.current_inventory_status.used_cards),
            ),
            drilldown: { status: 'used' },
            icon: CircleCheck,
            className: 'border-amber-500/25',
            iconClassName: 'text-amber-600 dark:text-amber-300',
        },
        {
            key: 'blocked_cards',
            label: t('top_up_cards.total_blocked_card_value_summary'),
            value: formatPointValue(summary.current_inventory_status.blocked_value),
            count: summary.current_inventory_status.blocked_cards,
            detail: t('top_up_cards.card_count_detail').replace(
                ':count',
                numberFormat.format(summary.current_inventory_status.blocked_cards),
            ),
            drilldown: { status: 'blocked' },
            icon: Ban,
            className: 'border-red-500/25',
            iconClassName: 'text-red-600 dark:text-red-300',
        },
        {
            key: 'expired_cards',
            label: t('top_up_cards.total_expired_card_value_summary'),
            value: formatPointValue(summary.current_inventory_status.expired_value),
            count: summary.current_inventory_status.expired_cards,
            detail: t('top_up_cards.card_count_detail').replace(
                ':count',
                numberFormat.format(summary.current_inventory_status.expired_cards),
            ),
            drilldown: { status: 'expired' },
            icon: CalendarX,
            className: 'border-orange-500/25',
            iconClassName: 'text-orange-600 dark:text-orange-300',
        },
        {
            key: 'remaining_cards',
            label: t('top_up_cards.total_remaining_card_value_summary'),
            value: formatPointValue(summary.current_inventory_status.remaining_value),
            count: summary.current_inventory_status.remaining_cards,
            detail: t('top_up_cards.card_count_detail').replace(
                ':count',
                numberFormat.format(summary.current_inventory_status.remaining_cards),
            ),
            drilldown: { status: 'active', remaining: true },
            icon: CreditCard,
            className: 'border-emerald-500/25',
            iconClassName: 'text-emerald-600 dark:text-emerald-300',
        },
    ];
    const officeName = (office: { name_en: string | null; name_mm: string | null; name_zh: string | null }) =>
        locale === 'my' ? office.name_mm : locale === 'zh' ? office.name_zh : office.name_en;

    return (
        <>
            <Head title={t('menu.top_up_reports')} />

            <PageContent className="gap-3 lg:gap-3.5">
                <div className="flex items-center justify-between gap-3">
                    <PageHeader
                        title={t('menu.top_up_reports')}
                        description={t('menu.top_up_reports_description')}
                        className="min-w-0 flex-1 break-words"
                    />
                    <Button
                        type="button"
                        size="sm"
                        className="shrink-0 gap-1.5"
                        onClick={() => router.visit('/reports')}
                    >
                        <ArrowLeftIcon className="size-3.5" strokeWidth={1.9} />
                        {t('common.back')}
                    </Button>
                </div>

                <form onSubmit={applyFilters}>
                    <Card>
                        <CardContent>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 xl:items-end">
                                <FormField
                                    label={t('top_up_report.reporting_period')}
                                    htmlFor="top-up-mode"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <FormControl icon={CalendarDays}>
                                        <Select
                                            value={filters.mode}
                                            onValueChange={(mode: Filters['mode']) => setFilters({ ...filters, mode })}
                                        >
                                            <SelectTrigger id="top-up-mode" className="h-10 w-full text-xs">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent className="[&_[data-slot=select-item]]:text-xs">
                                                <SelectItem value="yearly">{t('top_up_report.yearly')}</SelectItem>
                                                <SelectItem value="date_range">
                                                    {t('top_up_report.date_range')}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </FormControl>
                                </FormField>

                                {filters.mode === 'yearly' ? (
                                    <FormField
                                        label={t('top_up_report.year')}
                                        htmlFor="top-up-year"
                                        className="min-w-0"
                                        labelClassName="text-[13px]"
                                    >
                                        <Select
                                            value={filters.year}
                                            onValueChange={(year) => setFilters({ ...filters, year })}
                                        >
                                            <SelectTrigger id="top-up-year" className="h-10 w-full text-xs">
                                                <SelectValue placeholder={t('top_up_report.select_year')} />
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
                                            label={t('common.start_date')}
                                            htmlFor="top-up-from"
                                            icon={CalendarDays}
                                            error={dateError}
                                            className="min-w-0"
                                            labelClassName="text-[13px]"
                                        >
                                            <DatePicker
                                                id="top-up-from"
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
                                            label={t('common.end_date')}
                                            htmlFor="top-up-to"
                                            icon={CalendarDays}
                                            error={dateError}
                                            className="min-w-0"
                                            labelClassName="text-[13px]"
                                        >
                                            <DatePicker
                                                id="top-up-to"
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
                                    label={t('top_up_report.office')}
                                    htmlFor="top-up-office"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={filters.office}
                                        onValueChange={(office) => setFilters({ ...filters, office })}
                                    >
                                        <SelectTrigger id="top-up-office" className="h-10 w-full text-xs">
                                            <SelectValue placeholder={t('top_up_report.office')} />
                                        </SelectTrigger>
                                        <SelectContent className="[&_[data-slot=select-item]]:text-xs">
                                            <SelectItem value="all">{t('top_up_report.all_offices')}</SelectItem>
                                            {offices.map((office) => (
                                                <SelectItem key={office.value} value={office.value}>
                                                    {office.code} :{' '}
                                                    {locale === 'my'
                                                        ? office.name_mm
                                                        : locale === 'zh'
                                                          ? office.name_zh
                                                          : office.name_en}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField
                                    label={t('top_up_report.denomination')}
                                    htmlFor="top-up-amount"
                                    className="min-w-0"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={filters.amount}
                                        onValueChange={(amount) => setFilters({ ...filters, amount })}
                                    >
                                        <SelectTrigger id="top-up-amount" className="h-10 w-full text-xs">
                                            <SelectValue placeholder={t('top_up_report.denomination')} />
                                        </SelectTrigger>
                                        <SelectContent className="[&_[data-slot=select-item]]:text-xs">
                                            <SelectItem value="all">{t('top_up_report.all_denominations')}</SelectItem>
                                            {amounts.map((amount) => (
                                                <SelectItem key={amount} value={amount}>
                                                    {numberFormat.format(Number(amount))}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField
                                    label={'\u00a0'}
                                    htmlFor="top-up-report-actions"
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
                                            {t('top_up_report.reset')}
                                        </Button>
                                        <Button
                                            type="submit"
                                            id="top-up-report-actions"
                                            size="sm"
                                            className="h-10 min-h-10 w-full shrink-0 gap-2 px-3 whitespace-nowrap sm:w-auto"
                                            disabled={isLoading}
                                        >
                                            <SlidersHorizontal className="size-4" />
                                            {isLoading ? t('top_up_report.loading') : t('top_up_report.apply_filters')}
                                        </Button>
                                    </div>
                                </FormField>
                            </div>
                        </CardContent>
                    </Card>
                </form>

                {canViewCardHistory ? (
                    <p className="text-xs text-muted-foreground">{t('top_up_report.drill_down_hint')}</p>
                ) : null}

                <section aria-label={t('top_up_report.current_inventory_status')}>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {inventoryStatusCards.map(
                            ({ key, label, value, detail, count, drilldown, icon: Icon, className, iconClassName }) => {
                                const card = (
                                    <Card className={`h-full min-h-[104px] gap-2 py-3 ${className}`}>
                                        <CardContent className="flex flex-1 items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="text-xs text-muted-foreground">{label}</p>
                                                <p className="mt-1 break-words font-heading text-lg leading-7 font-semibold tabular-nums sm:text-xl">
                                                    {isLoading ? '—' : value}
                                                </p>
                                                {detail ? (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {isLoading ? '' : detail}
                                                    </p>
                                                ) : null}
                                            </div>
                                            <span
                                                className={`inline-flex size-8 shrink-0 items-center justify-center rounded-lg ${iconClassName}`}
                                            >
                                                <Icon className="size-4" aria-hidden="true" />
                                            </span>
                                        </CardContent>
                                    </Card>
                                );

                                return canViewCardHistory && drilldown && count > 0 ? (
                                    <button
                                        key={key}
                                        type="button"
                                        className="h-full w-full cursor-pointer rounded-xl text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label={`${label}. ${t('top_up_cards.view_cards')}`}
                                        disabled={isLoading}
                                        onClick={() => openCardHistory(drilldown)}
                                    >
                                        {card}
                                    </button>
                                ) : (
                                    <div key={key}>{card}</div>
                                );
                            },
                        )}
                    </div>
                </section>

                <div className="flex w-full flex-col gap-3">
                    <div className="grid grid-cols-1 gap-3 xl:grid-cols-[1.45fr_1fr]">
                        <TrendChart
                            data={trend.map((point) => ({
                                date: point.label,
                                period_start: point.period_start,
                                period_end: point.period_end,
                                generated: point.generated,
                                redeemed: point.redeemed,
                            }))}
                            title={t('top_up_report.activity_title')}
                            description={t('top_up_report.activity_description')}
                            icon={<TrendingUpIcon className="size-3.5" strokeWidth={1.85} />}
                            showLegend
                            series={[
                                {
                                    dataKey: 'generated',
                                    label: t('top_up_report.generated'),
                                    color: '#4F46E5',
                                },
                                {
                                    dataKey: 'redeemed',
                                    label: t('top_up_report.redeemed'),
                                    color: '#14B8A6',
                                },
                            ]}
                            onPointClick={
                                canViewCardHistory
                                    ? (point, seriesKey) =>
                                          openCardHistory({
                                              from: point.period_start,
                                              to: point.period_end,
                                              status: seriesKey === 'redeemed' ? 'used' : undefined,
                                          })
                                    : undefined
                            }
                            onSeriesClick={
                                canViewCardHistory
                                    ? (seriesKey) =>
                                          openCardHistory({
                                              status: seriesKey === 'redeemed' ? 'used' : undefined,
                                          })
                                    : undefined
                            }
                            seriesAriaLabel={(_, label) => `${label}. ${t('top_up_cards.view_cards')}`}
                            pointAriaLabel={(point, seriesKey) =>
                                `${seriesKey === 'redeemed' ? t('top_up_report.redeemed') : t('top_up_report.generated')}, ${point.date}: ${numberFormat.format(seriesKey === 'redeemed' ? point.redeemed : point.generated)}. ${t('top_up_cards.view_cards')}`
                            }
                        />

                        <DistributionChart
                            data={officeDistribution.map((office, index) => ({
                                name: officeName(office) ?? t('top_up_report.unassigned'),
                                value: office.sales_value,
                                color: ['#EC4899', '#3B82F6', '#F97316', '#22C55E', '#8B5CF6', '#06B6D4'][index % 6],
                            }))}
                            title={t('top_up_report.sales_by_office')}
                            description={t('top_up_report.sales_by_office_description')}
                            icon={<PieChartIcon className="size-3.5" strokeWidth={1.85} />}
                            total={summary.total_sales_value}
                            totalLabel={TOP_UP_CARD_CURRENCY}
                            onTotalClick={canViewCardHistory ? () => openCardHistory({ status: 'used' }) : undefined}
                            onSliceClick={
                                canViewCardHistory
                                    ? (index) => {
                                          const office = officeDistribution[index];
                                          if (office) {
                                              openCardHistory({ office: String(office.id), status: 'used' });
                                          }
                                      }
                                    : undefined
                            }
                        />
                    </div>

                    <Card className="gap-0 overflow-hidden py-0">
                        <CardHeader className="flex flex-row items-start justify-between gap-3 px-4 pb-2 pt-3.5 sm:px-5">
                            <div className="flex min-w-0 items-start gap-2.5">
                                <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                                    <BarChart3 className="size-3.5" strokeWidth={1.85} />
                                </span>
                                <div className="min-w-0 space-y-1">
                                    <CardTitle className="text-sm">
                                        {t('top_up_report.office_value_breakdown')}
                                    </CardTitle>
                                    <CardDescription>
                                        {t('top_up_report.office_value_breakdown_description')}
                                    </CardDescription>
                                </div>
                            </div>
                            <ul className="flex shrink-0 flex-wrap justify-end gap-x-3 gap-y-1 text-[10px] text-muted-foreground">
                                <li className="flex items-center gap-1.5">
                                    <span className="size-2 rounded-[2px] bg-indigo-600" />
                                    {t('top_up_report.total_sales_value')}
                                </li>
                                <li className="flex items-center gap-1.5">
                                    <span className="size-2 rounded-[2px] bg-teal-500" />
                                    {t('top_up_report.remaining_card_value')}
                                </li>
                            </ul>
                        </CardHeader>
                        <CardContent className="px-4 pb-4 pt-1 sm:px-5">
                            {officeDistribution.length === 0 ? (
                                <div className="flex h-64 items-center justify-center text-sm text-muted-foreground">
                                    {t('top_up_report.no_data')}
                                </div>
                            ) : (
                                <>
                                    <div className="h-72 w-full">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart
                                                data={officeDistribution.map((office) => ({
                                                    office: office.code
                                                        ? `${office.code} · ${officeName(office) ?? t('top_up_report.unassigned')}`
                                                        : (officeName(office) ?? t('top_up_report.unassigned')),
                                                    sales: office.sales_value,
                                                    remaining: office.remaining_value,
                                                }))}
                                                margin={{ top: 10, right: 12, left: 4, bottom: 12 }}
                                            >
                                                <CartesianGrid
                                                    stroke="var(--border)"
                                                    strokeOpacity={0.7}
                                                    vertical={false}
                                                />
                                                <XAxis
                                                    dataKey="office"
                                                    axisLine={false}
                                                    tickLine={false}
                                                    interval={0}
                                                    tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                                    dy={6}
                                                />
                                                <YAxis
                                                    axisLine={false}
                                                    tickLine={false}
                                                    width={62}
                                                    tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                                    tickFormatter={(value) => formatTopUpNumber(Number(value))}
                                                />
                                                <Tooltip
                                                    content={
                                                        <OfficeValueTooltip
                                                            salesLabel={t('top_up_report.total_sales_value')}
                                                            remainingLabel={t('top_up_report.remaining_card_value')}
                                                        />
                                                    }
                                                    cursor={{ stroke: 'var(--border)', strokeDasharray: '3 3' }}
                                                />
                                                <Bar
                                                    dataKey="sales"
                                                    name="sales"
                                                    fill="#4F46E5"
                                                    radius={[4, 4, 0, 0]}
                                                    maxBarSize={48}
                                                    style={{ cursor: canViewCardHistory ? 'pointer' : 'default' }}
                                                    onClick={
                                                        canViewCardHistory
                                                            ? (_, index) => {
                                                                  const office = officeDistribution[index];
                                                                  if (office) {
                                                                      openCardHistory({
                                                                          office: String(office.id),
                                                                          status: 'used',
                                                                      });
                                                                  }
                                                              }
                                                            : undefined
                                                    }
                                                />
                                                <Bar
                                                    dataKey="remaining"
                                                    name="remaining"
                                                    fill="#14B8A6"
                                                    radius={[4, 4, 0, 0]}
                                                    maxBarSize={48}
                                                    style={{ cursor: canViewCardHistory ? 'pointer' : 'default' }}
                                                    onClick={
                                                        canViewCardHistory
                                                            ? (_, index) => {
                                                                  const office = officeDistribution[index];
                                                                  if (office) {
                                                                      openCardHistory({
                                                                          office: String(office.id),
                                                                          status: 'active',
                                                                          remaining: true,
                                                                      });
                                                                  }
                                                              }
                                                            : undefined
                                                    }
                                                />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>

                                    <div className="mt-3 overflow-x-auto border-t pt-3">
                                        <table className="w-full min-w-[760px] text-left text-xs">
                                            <thead className="text-muted-foreground">
                                                <tr className="border-b">
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        {t('top_up_report.office')}
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        {t('top_up_report.best_selling_card_type')}
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 text-right font-medium">
                                                        {t('top_up_report.sold_cards')}
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 text-right font-medium">
                                                        {t('top_up_report.total_sales_value')}
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 text-right font-medium">
                                                        {t('top_up_report.remaining_cards')}
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 text-right font-medium">
                                                        {t('top_up_report.remaining_card_value')}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {officeDistribution.map((office) => (
                                                    <tr key={office.id} className="border-b last:border-0">
                                                        <th scope="row" className="px-3 py-2.5 font-medium">
                                                            {canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer text-left hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({ office: String(office.id) })
                                                                    }
                                                                >
                                                                    {office.code ? `${office.code} · ` : ''}
                                                                    {officeName(office) ??
                                                                        t('top_up_report.unassigned')}
                                                                </button>
                                                            ) : (
                                                                <>
                                                                    {office.code ? `${office.code} · ` : ''}
                                                                    {officeName(office) ??
                                                                        t('top_up_report.unassigned')}
                                                                </>
                                                            )}
                                                        </th>
                                                        <td className="px-3 py-2.5">
                                                            {office.best_selling_amount === null ? (
                                                                '—'
                                                            ) : canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer text-left hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({
                                                                            office: String(office.id),
                                                                            amount: String(office.best_selling_amount),
                                                                            status: 'used',
                                                                        })
                                                                    }
                                                                >
                                                                    <span className="font-medium">
                                                                        {formatTopUpNumber(office.best_selling_amount)}{' '}
                                                                        {TOP_UP_CARD_CURRENCY}
                                                                    </span>
                                                                    <span className="mt-0.5 block text-muted-foreground">
                                                                        {t('top_up_report.best_selling_detail').replace(
                                                                            ':count',
                                                                            numberFormat.format(
                                                                                office.best_selling_cards,
                                                                            ),
                                                                        )}
                                                                    </span>
                                                                </button>
                                                            ) : (
                                                                <>
                                                                    <span className="font-medium">
                                                                        {formatTopUpNumber(office.best_selling_amount)}{' '}
                                                                        {TOP_UP_CARD_CURRENCY}
                                                                    </span>
                                                                    <span className="mt-0.5 block text-muted-foreground">
                                                                        {t('top_up_report.best_selling_detail').replace(
                                                                            ':count',
                                                                            numberFormat.format(
                                                                                office.best_selling_cards,
                                                                            ),
                                                                        )}
                                                                    </span>
                                                                </>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                                            {canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({
                                                                            office: String(office.id),
                                                                            status: 'used',
                                                                        })
                                                                    }
                                                                >
                                                                    {numberFormat.format(office.sold_cards)}
                                                                </button>
                                                            ) : (
                                                                numberFormat.format(office.sold_cards)
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-right font-medium tabular-nums">
                                                            {canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({
                                                                            office: String(office.id),
                                                                            status: 'used',
                                                                        })
                                                                    }
                                                                >
                                                                    {formatTopUpNumber(office.sales_value)}{' '}
                                                                    {TOP_UP_CARD_CURRENCY}
                                                                </button>
                                                            ) : (
                                                                <>
                                                                    {formatTopUpNumber(office.sales_value)}{' '}
                                                                    {TOP_UP_CARD_CURRENCY}
                                                                </>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                                            {canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({
                                                                            office: String(office.id),
                                                                            status: 'active',
                                                                            remaining: true,
                                                                        })
                                                                    }
                                                                >
                                                                    {numberFormat.format(office.remaining_cards)}
                                                                </button>
                                                            ) : (
                                                                numberFormat.format(office.remaining_cards)
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-right font-medium tabular-nums">
                                                            {canViewCardHistory ? (
                                                                <button
                                                                    type="button"
                                                                    className="cursor-pointer hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                                    onClick={() =>
                                                                        openCardHistory({
                                                                            office: String(office.id),
                                                                            status: 'active',
                                                                            remaining: true,
                                                                        })
                                                                    }
                                                                >
                                                                    {formatTopUpNumber(office.remaining_value)}{' '}
                                                                    {TOP_UP_CARD_CURRENCY}
                                                                </button>
                                                            ) : (
                                                                <>
                                                                    {formatTopUpNumber(office.remaining_value)}{' '}
                                                                    {TOP_UP_CARD_CURRENCY}
                                                                </>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </PageContent>
        </>
    );
}
