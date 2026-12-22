import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    Area,
    Bar as RechartsBar,
    BarChart as RechartsBarChart,
    CartesianGrid,
    Cell,
    ComposedChart,
    Line,
    LineChart,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ChartHeaderProps = {
    icon?: ReactNode;
    title: string;
    titleClassName?: string;
    description?: string;
    action?: ReactNode;
    className?: string;
};

function ChartHeader({ icon, title, titleClassName, description, action, className }: ChartHeaderProps) {
    return (
        <CardHeader
            className={
                className ?? 'flex flex-row items-start justify-between gap-3 space-y-0 px-4 pb-2 pt-3.5 sm:px-5'
            }
        >
            <div className="flex min-w-0 items-start gap-2.5">
                {icon ? (
                    <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                        {icon}
                    </span>
                ) : null}
                <div className="min-w-0">
                    <CardTitle
                        className={
                            titleClassName ??
                            'text-[14px] font-semibold tracking-tight text-foreground sm:text-[15px]'
                        }
                    >
                        {title}
                    </CardTitle>
                    {description ? (
                        <CardDescription className="mt-0.5 text-[11px] leading-4">{description}</CardDescription>
                    ) : null}
                </div>
            </div>
            {action ? <div className="shrink-0">{action}</div> : null}
        </CardHeader>
    );
}

type TrendSeries<T extends { date: string }> = {
    dataKey: Exclude<keyof T, 'date'>;
    label: string;
    color: string;
    unit?: string;
    change?: number | null;
};

type TooltipEntry = {
    dataKey?: string;
    value?: number | string;
};

type TooltipMotionMode = 'hidden' | 'entering' | 'moving';

function useTooltipMotion() {
    const [mode, setMode] = useState<TooltipMotionMode>('hidden');

    const onActivate = useCallback(() => {
        setMode((currentMode) => (currentMode === 'hidden' ? 'entering' : currentMode));
    }, []);
    const onDeactivate = useCallback(() => setMode('hidden'), []);

    useEffect(() => {
        if (mode !== 'entering') {
            return;
        }

        const timeout = window.setTimeout(() => setMode('moving'), 200);
        return () => window.clearTimeout(timeout);
    }, [mode]);

    return { mode, onActivate, onDeactivate };
}

type TrendTooltipProps<T extends { date: string }> = {
    active?: boolean;
    label?: string;
    payload?: TooltipEntry[];
    series: TrendSeries<T>[];
    initialFade: boolean;
    onActivate: () => void;
    onDeactivate: () => void;
};

function formatValue(value: number, unit?: string): string {
    const formattedValue = value.toLocaleString();
    return unit ? `${formattedValue} ${unit}` : formattedValue;
}

function formatTrendDate(value: string): string {
    return /^\d{4}-\d{2}(?:-\d{2})?$/.test(value) ? value.slice(5) : value;
}

function TrendTooltip<T extends { date: string }>({
    active,
    label,
    payload,
    series,
    initialFade,
    onActivate,
    onDeactivate,
}: TrendTooltipProps<T>) {
    const wasActive = useRef(false);

    useEffect(() => {
        if (active && !wasActive.current) {
            wasActive.current = true;
            onActivate();
        } else if (!active && wasActive.current) {
            wasActive.current = false;
            onDeactivate();
        }
    }, [active, onActivate, onDeactivate]);

    if (!active || !payload?.length) {
        return null;
    }

    const visibleSeries = payload.flatMap((entry) => {
        const item = series.find((candidate) => String(candidate.dataKey) === String(entry.dataKey));
        return item ? [{ entry, item }] : [];
    });

    if (!visibleSeries.length) {
        return null;
    }

    return (
        <div
            className={`min-w-[10.5rem] rounded-[10px] border border-border/70 bg-card px-3 py-2.5 shadow-md ${
                initialFade ? 'animate-in fade-in-0 duration-200' : ''
            }`}
        >
            <p className="mb-1.5 text-[10px] font-medium text-muted-foreground">{label}</p>
            <div className="space-y-1.5">
                {visibleSeries.map(({ entry, item }) => (
                    <div key={String(item.dataKey)} className="flex items-center justify-between gap-4 text-[12px]">
                        <span className="flex items-center gap-1.5 text-muted-foreground">
                            <span className="size-1.5 rounded-full" style={{ background: item.color }} />
                            {item.label}
                        </span>
                        <span className="font-semibold tabular-nums text-foreground">
                            {formatValue(Number(entry.value ?? 0), item.unit)}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

type TrendChartProps<T extends { date: string }> = {
    data: T[];
    series: TrendSeries<T>[];
    title: string;
    description?: string;
    icon?: ReactNode;
    showLegend?: boolean;
    className?: string;
    onPointClick?: (point: T, seriesKey: string) => void;
    onSeriesClick?: (seriesKey: string) => void;
    pointAriaLabel?: (point: T, seriesKey: string) => string;
    seriesAriaLabel?: (seriesKey: string, label: string) => string;
};

export function TrendChart<T extends { date: string }>({
    data,
    series,
    title,
    description,
    icon,
    showLegend = true,
    className,
    onPointClick,
    onSeriesClick,
    pointAriaLabel,
    seriesAriaLabel,
}: TrendChartProps<T>) {
    const tooltipMotion = useTooltipMotion();
    const iconColor = series.length === 1 ? series[0].color : undefined;
    const singleSeriesChange = series.length === 1 ? series[0].change : null;

    return (
        <Card
            className={
                className ?? 'h-full gap-0 overflow-hidden border-border/70 py-0 shadow-[0_8px_24px_rgb(23_50_54/0.06)]'
            }
        >
            <ChartHeader
                title={title}
                description={description ?? 'Last 30 days'}
                icon={
                    icon ? (
                        <span
                            className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-indigo-50 dark:bg-indigo-500/15"
                            style={iconColor ? { color: iconColor } : undefined}
                        >
                            {icon}
                        </span>
                    ) : null
                }
                action={
                    singleSeriesChange !== undefined && singleSeriesChange !== null ? (
                        <span className="inline-flex shrink-0 items-center rounded-[6px] bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold tabular-nums text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-200">
                            {singleSeriesChange >= 0 ? '+' : ''}
                            {singleSeriesChange.toFixed(1)}%
                        </span>
                    ) : null
                }
                className="flex flex-row items-start justify-between gap-3 space-y-0 px-4 pb-2 pt-3.5 sm:px-5"
            />
            <CardContent className="px-4 pb-3.5 pt-0 sm:px-5">
                <div className="dashboard-chart flex h-48 w-full min-w-0 flex-col outline-none sm:h-52">
                    <div className="min-h-0 flex-1">
                        <ResponsiveContainer width="100%" height="100%">
                            <LineChart
                                key={JSON.stringify(data)}
                                accessibilityLayer={false}
                                data={data}
                                margin={{ top: 4, right: 40, left: 0, bottom: 0 }}
                                style={{ outline: 'none' }}
                            >
                                <CartesianGrid stroke="var(--border)" strokeOpacity={0.7} vertical={false} />
                                <XAxis
                                    dataKey="date"
                                    axisLine={false}
                                    tickLine={false}
                                    interval="preserveStartEnd"
                                    minTickGap={28}
                                    tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                    tickFormatter={(value) => formatTrendDate(String(value))}
                                    dy={4}
                                />
                                <YAxis
                                    axisLine={false}
                                    tickLine={false}
                                    tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                    width={48}
                                />
                                <Tooltip
                                    isAnimationActive={tooltipMotion.mode === 'moving'}
                                    animationDuration={200}
                                    content={
                                        <TrendTooltip
                                            series={series}
                                            initialFade={tooltipMotion.mode === 'entering'}
                                            onActivate={tooltipMotion.onActivate}
                                            onDeactivate={tooltipMotion.onDeactivate}
                                        />
                                    }
                                    cursor={{ stroke: 'var(--border)', strokeDasharray: '3 3' }}
                                />
                                {series.map((item) => {
                                    const seriesKey = String(item.dataKey);

                                    return (
                                        <Line
                                            key={seriesKey}
                                            type="monotone"
                                            dataKey={seriesKey}
                                            name={item.label}
                                            stroke={item.color}
                                            strokeWidth={2}
                                            dot={false}
                                            activeDot={
                                                onPointClick
                                                    ? (props) => {
                                                          const point = data[props.index];
                                                          const drillable =
                                                              point !== undefined && Number(props.value) > 0;
                                                          const click = () => {
                                                              if (point && drillable) {
                                                                  onPointClick(point, seriesKey);
                                                              }
                                                          };

                                                          return (
                                                              <circle
                                                                  cx={props.cx}
                                                                  cy={props.cy}
                                                                  r={props.r ?? 3.5}
                                                                  stroke={props.stroke}
                                                                  strokeWidth={props.strokeWidth}
                                                                  fill={props.fill}
                                                                  role={drillable ? 'button' : undefined}
                                                                  tabIndex={drillable ? 0 : undefined}
                                                                  aria-label={
                                                                      point && drillable
                                                                          ? (pointAriaLabel?.(point, seriesKey) ??
                                                                            `${item.label}, ${point.date}`)
                                                                          : undefined
                                                                  }
                                                                  style={{
                                                                      cursor: drillable ? 'pointer' : 'default',
                                                                  }}
                                                                  onClick={click}
                                                                  onKeyDown={(event) => {
                                                                      if (
                                                                          drillable &&
                                                                          (event.key === 'Enter' || event.key === ' ')
                                                                      ) {
                                                                          event.preventDefault();
                                                                          click();
                                                                      }
                                                                  }}
                                                              />
                                                          );
                                                      }
                                                    : {
                                                          r: 3.5,
                                                          strokeWidth: 2,
                                                          stroke: '#fff',
                                                          fill: item.color,
                                                      }
                                            }
                                            isAnimationActive
                                            animationBegin={0}
                                            animationDuration={500}
                                            animationEasing="ease-out"
                                        />
                                    );
                                })}
                            </LineChart>
                        </ResponsiveContainer>
                    </div>
                    {showLegend ? (
                        <ul className="flex shrink-0 flex-wrap justify-center gap-x-3 gap-y-1 px-1 pt-1.5">
                            {series.map((item) => {
                                const seriesKey = String(item.dataKey);
                                const label = (
                                    <span className="flex max-w-full items-center gap-1.5 text-[10px] text-muted-foreground">
                                        <span
                                            className="size-2 shrink-0 rounded-[2px]"
                                            style={{ backgroundColor: item.color }}
                                        />
                                        <span className="truncate text-foreground/80">{item.label}</span>
                                    </span>
                                );

                                return (
                                    <li key={seriesKey} className="max-w-full">
                                        {onSeriesClick ? (
                                            <button
                                                type="button"
                                                className="cursor-pointer rounded-sm hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                aria-label={seriesAriaLabel?.(seriesKey, item.label)}
                                                onClick={() => onSeriesClick(seriesKey)}
                                            >
                                                {label}
                                            </button>
                                        ) : (
                                            label
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    ) : null}
                </div>
            </CardContent>
        </Card>
    );
}

type PieSlice = {
    name: string;
    value: number;
    color: string;
    quantity?: number;
    breakdown?: { name: string; count: number }[];
};

type PackageDistributionTooltipEntry = {
    name?: string;
    value?: number | string;
    payload?: PieSlice;
};

type PackageDistributionTooltipLabels = {
    packageName: string;
    count: string;
    totalQuantity: string;
    totalRequests: string;
};

type PackageDistributionTooltipProps = {
    active?: boolean;
    payload?: PackageDistributionTooltipEntry[];
    labels: PackageDistributionTooltipLabels;
};

const defaultPackageDistributionTooltipLabels: PackageDistributionTooltipLabels = {
    packageName: 'Package Name',
    count: 'Count',
    totalQuantity: 'Total quantity',
    totalRequests: 'Total requests',
};

function PackageDistributionTooltip({ active, payload, labels }: PackageDistributionTooltipProps) {
    const entry = payload?.[0];
    const slice = entry?.payload;

    if (!active || !slice?.breakdown) {
        return null;
    }

    const totalQuantity = Number(slice.quantity ?? 0);
    const totalApplications = Number(entry?.value ?? slice.value);

    return (
        <div className="max-h-64 min-w-[15rem] max-w-[22rem] overflow-y-auto rounded-[10px] border border-border/70 bg-card p-3 shadow-md">
            <div className="mb-2 flex items-center justify-between gap-3">
                <p className="flex min-w-0 items-center gap-1.5 text-[12px] font-medium text-foreground">
                    <span className="size-2 shrink-0 rounded-[2px]" style={{ background: slice.color }} />
                    <span className="truncate">{slice.name}</span>
                </p>
                <span className="shrink-0 text-[11px] font-semibold tabular-nums text-foreground">
                    {labels.totalQuantity}: {totalQuantity.toLocaleString()}
                </span>
            </div>
            <table className="w-full text-[11px]">
                <thead>
                    <tr className="border-b border-border/70 text-left text-muted-foreground">
                        <th className="pb-1 pr-3 font-medium">{labels.packageName}</th>
                        <th className="pb-1 text-right font-medium">{labels.count}</th>
                    </tr>
                </thead>
                <tbody>
                    {slice.breakdown.map((item) => (
                        <tr key={item.name}>
                            <td className="max-w-[15rem] break-words whitespace-normal py-0.5 pr-3 text-foreground">
                                {item.name}
                            </td>
                            <td className="py-0.5 text-right tabular-nums text-foreground">
                                {item.count.toLocaleString()}
                            </td>
                        </tr>
                    ))}
                    <tr className="border-t border-border/70 font-semibold">
                        <td className="pt-1.5 pr-3 text-foreground">{labels.totalRequests}</td>
                        <td className="pt-1.5 text-right tabular-nums text-foreground">
                            {totalApplications.toLocaleString()}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

type DonutTooltipEntry = {
    name?: string;
    value?: number | string;
};

type DonutTooltipProps = {
    active?: boolean;
    payload?: DonutTooltipEntry[];
    data: PieSlice[];
    initialFade: boolean;
    onActivate: () => void;
    onDeactivate: () => void;
};

function DonutTooltip({ active, payload, data, initialFade, onActivate, onDeactivate }: DonutTooltipProps) {
    const wasActive = useRef(false);
    const entry = payload?.[0];

    useEffect(() => {
        if (active && !wasActive.current) {
            wasActive.current = true;
            onActivate();
        } else if (!active && wasActive.current) {
            wasActive.current = false;
            onDeactivate();
        }
    }, [active, onActivate, onDeactivate]);

    if (!active || !entry) {
        return null;
    }

    const value = Number(entry.value ?? 0);
    const denominator = data.reduce((sum, slice) => sum + slice.value, 0);
    const slice = data.find((item) => item.name === entry.name);

    return (
        <div
            className={`min-w-[9rem] rounded-[10px] border border-border/70 bg-card px-3 py-2 shadow-md ${
                initialFade ? 'animate-in fade-in-0 duration-200' : ''
            }`}
        >
            <p className="flex items-center gap-1.5 text-[12px] font-medium text-foreground">
                <span className="size-2 rounded-[2px]" style={{ background: slice?.color }} />
                {entry.name}
            </p>
            <p className="mt-1 text-[11px] text-muted-foreground">
                <span className="font-semibold tabular-nums text-foreground">{value.toLocaleString()}</span>
                {denominator > 0 ? (
                    <span className="ml-1 tabular-nums">({((value / denominator) * 100).toFixed(1)}%)</span>
                ) : null}
            </p>
        </div>
    );
}

type DonutChartProps = {
    data: PieSlice[];
    title: string;
    titleClassName?: string;
    description?: string;
    icon?: ReactNode;
    total?: number;
    totalLabel?: string;
    legendColumns?: number;
    className?: string;
};

export function DonutChart({
    data,
    title,
    titleClassName,
    description,
    icon,
    total,
    totalLabel,
    legendColumns = 1,
    className,
}: DonutChartProps) {
    const tooltipMotion = useTooltipMotion();
    const hasData = data.some((item) => item.value > 0);
    const chartData = hasData ? data : [{ name: '', value: 1, color: 'var(--muted)' }];

    return (
        <Card
            className={
                className ?? 'h-full gap-0 overflow-hidden border-border/70 py-0 shadow-[0_8px_24px_rgb(23_50_54/0.06)]'
            }
        >
            <ChartHeader
                title={title}
                titleClassName={titleClassName}
                description={description}
                icon={
                    icon ? (
                        <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-pink-50 text-pink-600 dark:bg-pink-500/15 dark:text-pink-300">
                            {icon}
                        </span>
                    ) : null
                }
                className="flex flex-row items-start gap-2.5 space-y-0 px-4 pb-2 pt-3.5 sm:px-5"
            />
            <CardContent className="px-4 pb-3.5 pt-0 sm:px-5">
                {hasData ? (
                    <div className="dashboard-chart flex flex-col">
                        <div className="h-40 shrink-0 outline-none sm:h-44">
                            <ResponsiveContainer width="100%" height="100%">
                                <PieChart
                                    accessibilityLayer={false}
                                    margin={{ top: 4, right: 8, bottom: 0, left: 8 }}
                                    style={{ outline: 'none' }}
                                >
                                    <Pie
                                        key={JSON.stringify(chartData)}
                                        data={chartData}
                                        dataKey="value"
                                        nameKey="name"
                                        cx="50%"
                                        cy="48%"
                                        innerRadius="58%"
                                        outerRadius="78%"
                                        startAngle={90}
                                        endAngle={-270}
                                        paddingAngle={1.5}
                                        stroke="#fff"
                                        strokeWidth={2}
                                        isAnimationActive
                                        animationBegin={0}
                                        animationDuration={500}
                                        animationEasing="ease-out"
                                    >
                                        {chartData.map((slice, index) => (
                                            <Cell
                                                key={`${slice.name || 'empty'}-${index}`}
                                                fill={slice.color}
                                                stroke="#fff"
                                                strokeWidth={2}
                                                style={{ outline: 'none' }}
                                            />
                                        ))}
                                    </Pie>
                                    <Tooltip
                                        cursor={false}
                                        isAnimationActive={tooltipMotion.mode === 'moving'}
                                        animationDuration={200}
                                        content={
                                            <DonutTooltip
                                                data={data}
                                                initialFade={tooltipMotion.mode === 'entering'}
                                                onActivate={tooltipMotion.onActivate}
                                                onDeactivate={tooltipMotion.onDeactivate}
                                            />
                                        }
                                    />
                                </PieChart>
                            </ResponsiveContainer>
                        </div>
                        <ul
                            className={
                                legendColumns > 1
                                    ? 'grid shrink-0 gap-x-3 gap-y-1 px-1 pt-1'
                                    : 'flex shrink-0 flex-wrap justify-center gap-x-3 gap-y-1 px-1 pt-1'
                            }
                            style={
                                legendColumns > 1
                                    ? { gridTemplateColumns: `repeat(${legendColumns}, minmax(0, 1fr))` }
                                    : undefined
                            }
                        >
                            {data.map((slice) => (
                                <li
                                    key={slice.name}
                                    className="flex min-w-0 max-w-full items-center gap-1.5 text-[10px] text-muted-foreground"
                                >
                                    <span
                                        className="size-2 shrink-0 rounded-[2px]"
                                        style={{ background: slice.color }}
                                    />
                                    <span className="truncate text-foreground/80">
                                        {slice.name} ({slice.value.toLocaleString()})
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : (
                    <div className="flex h-40 flex-col items-center justify-center gap-1.5 text-center sm:h-44">
                        <p className="max-w-[14rem] text-[12px] text-muted-foreground">
                            {totalLabel ? `${totalLabel}: 0` : 'No data'}
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

type DistributionChartProps = {
    data: PieSlice[];
    title: string;
    titleClassName?: string;
    description?: string;
    icon?: ReactNode;
    total?: number;
    totalLabel?: string;
    showPercentage?: boolean;
    className?: string;
    large?: boolean;
    tooltipLabels?: PackageDistributionTooltipLabels;
    centerLabel?: string;
    onTotalClick?: () => void;
    onSliceClick?: (index: number) => void;
};

export function DistributionChart({
    data,
    title,
    titleClassName,
    description,
    icon,
    total,
    totalLabel,
    showPercentage = true,
    className,
    large = false,
    tooltipLabels = defaultPackageDistributionTooltipLabels,
    centerLabel = 'Total',
    onTotalClick,
    onSliceClick,
}: DistributionChartProps) {
    const hasData = data.some((item) => item.value > 0);
    const denominator = data.reduce((sum, item) => sum + item.value, 0);

    return (
        <Card
            className={
                className ?? 'h-full gap-0 overflow-hidden border-border/70 py-0 shadow-[0_8px_24px_rgb(23_50_54/0.06)]'
            }
        >
            <ChartHeader
                title={title}
                titleClassName={titleClassName}
                description={description}
                icon={icon}
                action={
                    typeof total === 'number' ? (
                        onTotalClick ? (
                            <button
                                type="button"
                                className="inline-flex h-6 shrink-0 cursor-pointer items-center rounded-[6px] border-0 bg-muted px-2 text-[11px] font-semibold tabular-nums text-foreground/80 transition-colors hover:bg-primary/10 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                aria-label={`${title}: ${total.toLocaleString()} ${totalLabel ?? 'Users'}`}
                                onClick={onTotalClick}
                            >
                                {total.toLocaleString()} {totalLabel ?? 'Users'}
                            </button>
                        ) : (
                            <span className="inline-flex h-6 shrink-0 items-center rounded-[6px] bg-muted px-2 text-[11px] font-semibold tabular-nums text-foreground/80">
                                {total.toLocaleString()} {totalLabel ?? 'Users'}
                            </span>
                        )
                    ) : null
                }
                className="flex flex-row items-start justify-between gap-3 space-y-0 px-4 pb-2 pt-3.5 sm:px-5"
            />
            <CardContent
                className={
                    large
                        ? 'grid min-h-[24rem] grid-cols-1 items-center gap-3 px-4 pb-4 pt-1 sm:px-5 lg:grid-cols-2'
                        : 'grid min-h-44 grid-cols-2 items-center gap-3 px-4 pb-4 pt-1 sm:px-5'
                }
            >
                {hasData ? (
                    <>
                        <div className={`relative ${large ? 'h-[22rem] sm:h-[28rem]' : 'h-40'} min-w-0`}>
                            <ResponsiveContainer width="100%" height="100%">
                                <PieChart accessibilityLayer={false} style={{ outline: 'none' }}>
                                    <Pie
                                        key={JSON.stringify(data)}
                                        data={data}
                                        dataKey="value"
                                        nameKey="name"
                                        cx="50%"
                                        cy="50%"
                                        innerRadius="58%"
                                        outerRadius={large ? '92%' : '82%'}
                                        startAngle={90}
                                        endAngle={-270}
                                        paddingAngle={1.5}
                                        stroke="#fff"
                                        strokeWidth={2}
                                        isAnimationActive
                                        animationDuration={500}
                                        onClick={
                                            onSliceClick
                                                ? (_, index) => {
                                                      if (data[index]?.value > 0) {
                                                          onSliceClick(index);
                                                      }
                                                  }
                                                : undefined
                                        }
                                    >
                                        {data.map((slice, index) => (
                                            <Cell
                                                key={`${slice.name}-${index}`}
                                                fill={slice.color}
                                                stroke="#fff"
                                                strokeWidth={2}
                                                style={{
                                                    outline: 'none',
                                                    cursor: onSliceClick && slice.value > 0 ? 'pointer' : 'default',
                                                }}
                                            />
                                        ))}
                                    </Pie>
                                    {data.some((slice) => slice.breakdown) ? (
                                        <Tooltip
                                            cursor={false}
                                            content={<PackageDistributionTooltip labels={tooltipLabels} />}
                                        />
                                    ) : null}
                                </PieChart>
                            </ResponsiveContainer>
                            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                <span className="text-[10px] text-muted-foreground">{centerLabel}</span>
                                <span className="font-heading text-lg font-semibold tabular-nums">
                                    {total?.toLocaleString() ?? denominator.toLocaleString()}
                                </span>
                            </div>
                        </div>
                        <div className="flex min-w-0 flex-col gap-2.5">
                            {data.map((item, index) => {
                                const percentage = denominator > 0 ? (item.value / denominator) * 100 : 0;
                                const content = (
                                    <>
                                        <div className="mb-1 flex items-center justify-between gap-2 text-[10px]">
                                            <span className="flex min-w-0 items-center gap-1.5">
                                                <span
                                                    className="size-2 shrink-0 rounded-[2px]"
                                                    style={{ background: item.color }}
                                                />
                                                <span className="truncate text-foreground/80">{item.name}</span>
                                            </span>
                                            <span className="shrink-0 tabular-nums text-muted-foreground">
                                                ({item.value})
                                                {showPercentage ? (
                                                    <b className="ml-1 text-foreground">{percentage.toFixed(1)}%</b>
                                                ) : null}
                                            </span>
                                        </div>
                                        <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full transition-[width] duration-500"
                                                style={{ width: `${percentage}%`, background: item.color }}
                                            />
                                        </div>
                                    </>
                                );

                                return onSliceClick && item.value > 0 ? (
                                    <button
                                        key={item.name}
                                        type="button"
                                        className="min-w-0 cursor-pointer text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label={`${item.name}: ${item.value.toLocaleString()}`}
                                        onClick={() => onSliceClick(index)}
                                    >
                                        {content}
                                    </button>
                                ) : (
                                    <div key={item.name} className="min-w-0">
                                        {content}
                                    </div>
                                );
                            })}
                        </div>
                    </>
                ) : (
                    <p className="col-span-2 text-center text-[12px] text-muted-foreground">No data available</p>
                )}
            </CardContent>
        </Card>
    );
}

type BarValue = {
    label: string;
    value: number;
    color?: string;
};

type GrowthChartProps<T extends { date: string }> = {
    data: T[];
    title: string;
    description?: string;
    icon?: ReactNode;
    barDataKey: Exclude<keyof T, 'date'>;
    lineDataKey: Exclude<keyof T, 'date'>;
    barLabel: string;
    lineLabel: string;
    change?: number | null;
    className?: string;
};

export function GrowthChart<T extends { date: string }>({
    data,
    title,
    description,
    icon,
    barDataKey,
    lineDataKey,
    barLabel,
    lineLabel,
    change,
    className,
}: GrowthChartProps<T>) {
    const gradientId = useId();
    const lineGradientId = `${gradientId}-line`;
    const tooltipMotion = useTooltipMotion();

    return (
        <Card
            className={
                className ?? 'h-full gap-0 overflow-hidden border-border/70 py-0 shadow-[0_8px_24px_rgb(23_50_54/0.06)]'
            }
        >
            <ChartHeader
                title={title}
                description={description}
                icon={
                    icon ? (
                        <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-300">
                            {icon}
                        </span>
                    ) : null
                }
                action={
                    change !== undefined && change !== null ? (
                        <span
                            className={`inline-flex shrink-0 items-center rounded-[6px] px-2 py-0.5 text-[10px] font-semibold tabular-nums ${
                                change >= 0
                                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                    : 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300'
                            }`}
                        >
                            {change >= 0 ? '+' : ''}
                            {change.toFixed(1)}%
                        </span>
                    ) : null
                }
                className="flex flex-row items-start justify-between gap-3 space-y-0 px-4 pb-2 pt-3.5 sm:px-5"
            />
            <CardContent className="px-3 pb-3.5 pt-0 sm:px-4">
                <div className="dashboard-chart flex h-48 w-full min-w-0 flex-col outline-none sm:h-52">
                    <ResponsiveContainer width="100%" height="100%">
                        <ComposedChart
                            key={JSON.stringify(data)}
                            data={data}
                            accessibilityLayer={false}
                            margin={{ top: 8, right: 12, left: -8, bottom: 0 }}
                            style={{ outline: 'none' }}
                        >
                            <defs>
                                <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stopColor="#38BDF8" stopOpacity={0.95} />
                                    <stop offset="100%" stopColor="#CBD5E1" stopOpacity={0.38} />
                                </linearGradient>
                                <linearGradient id={lineGradientId} x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0%" stopColor="#BAE6FD" stopOpacity={0.45} />
                                    <stop offset="100%" stopColor="#38BDF8" stopOpacity={0.95} />
                                </linearGradient>
                            </defs>
                            <CartesianGrid stroke="var(--border)" strokeOpacity={0.55} vertical={false} />
                            <XAxis
                                dataKey="date"
                                axisLine={false}
                                tickLine={false}
                                interval="preserveStartEnd"
                                tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                dy={4}
                            />
                            <YAxis
                                axisLine={false}
                                tickLine={false}
                                tick={{ fill: 'var(--muted-foreground)', fontSize: 10 }}
                                width={48}
                            />
                            <Tooltip
                                isAnimationActive={tooltipMotion.mode === 'moving'}
                                animationDuration={200}
                                content={
                                    <TrendTooltip
                                        series={[
                                            {
                                                dataKey: barDataKey,
                                                label: barLabel,
                                                color: '#38BDF8',
                                            },
                                            {
                                                dataKey: lineDataKey,
                                                label: lineLabel,
                                                color: '#0EA5E9',
                                            },
                                        ]}
                                        initialFade={tooltipMotion.mode === 'entering'}
                                        onActivate={tooltipMotion.onActivate}
                                        onDeactivate={tooltipMotion.onDeactivate}
                                    />
                                }
                                cursor={{ stroke: 'var(--border)', strokeDasharray: '3 3' }}
                            />
                            <RechartsBar
                                dataKey={String(barDataKey)}
                                name={barLabel}
                                fill={`url(#${gradientId})`}
                                stroke="#38BDF8"
                                strokeWidth={1.5}
                                radius={[18, 18, 3, 3]}
                                maxBarSize={52}
                                isAnimationActive
                                animationDuration={600}
                            />
                            <Area
                                type="monotone"
                                dataKey={String(lineDataKey)}
                                name={lineLabel}
                                fill="none"
                                stroke={`url(#${lineGradientId})`}
                                strokeWidth={3}
                                dot={false}
                                activeDot={{ r: 4, strokeWidth: 2, stroke: '#fff', fill: '#0EA5E9' }}
                                isAnimationActive
                                animationDuration={700}
                            />
                        </ComposedChart>
                    </ResponsiveContainer>
                </div>
            </CardContent>
        </Card>
    );
}

type BarListChartProps = {
    data: BarValue[];
    title: string;
    description?: string;
    icon?: ReactNode;
    total?: number;
    totalLabel?: string;
    showPercentage?: boolean;
    colorPalette?: string[];
    className?: string;
};

export function BarListChart({
    data,
    title,
    description,
    icon,
    total,
    totalLabel,
    showPercentage = false,
    colorPalette = ['#4F46E5', '#E11D48', '#0EA5E9', '#14B8A6', '#F59E0B'],
    className,
}: BarListChartProps) {
    const maxValue = Math.max(...data.map((item) => item.value), 1);
    const percentageTotal = total ?? data.reduce((sum, item) => sum + item.value, 0);

    return (
        <Card
            className={
                className ?? 'h-full gap-0 overflow-hidden border-border/70 py-0 shadow-[0_8px_24px_rgb(23_50_54/0.06)]'
            }
        >
            <ChartHeader
                title={title}
                description={description}
                icon={
                    icon ? (
                        <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-[8px] bg-orange-50 text-orange-600 dark:bg-orange-500/15 dark:text-orange-300">
                            {icon}
                        </span>
                    ) : null
                }
                action={
                    typeof total === 'number' ? (
                        <span className="inline-flex h-6 shrink-0 items-center rounded-[6px] bg-orange-50 px-2 text-[11px] font-bold tabular-nums text-orange-700 dark:bg-orange-500/15 dark:text-orange-300">
                            {total.toLocaleString()}
                            {totalLabel ? ` ${totalLabel}` : ''}
                        </span>
                    ) : null
                }
                className="flex flex-row items-start justify-between gap-3 space-y-0 px-4 pb-2 pt-3.5 sm:px-5"
            />
            <CardContent
                key={JSON.stringify(data)}
                className="mt-3 flex min-h-40 flex-col justify-center gap-2.5 px-4 pb-3.5 pt-0 sm:min-h-44 sm:px-5"
            >
                {data.length === 0 ? (
                    <p className="text-center text-[12px] text-muted-foreground">No data available</p>
                ) : (
                    data.map((item, index) => {
                        const barColor = item.color ?? colorPalette[index % colorPalette.length];
                        const width = Math.max((item.value / maxValue) * 100, 6);

                        return (
                            <div key={item.label} className="flex flex-col gap-1">
                                <div className="flex items-center justify-between gap-2 text-[11px]">
                                    <span className="min-w-0 flex-1 whitespace-normal break-words font-medium text-foreground">
                                        {item.label}
                                    </span>
                                    <span
                                        className="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-[5px] px-1.5 text-[10px] font-bold tabular-nums text-white"
                                        style={{ background: barColor }}
                                    >
                                        {showPercentage ? (
                                            <>
                                                ({item.value.toLocaleString()})
                                                <span className="ml-1">
                                                    {(percentageTotal > 0
                                                        ? (item.value / percentageTotal) * 100
                                                        : 0
                                                    ).toFixed(1)}
                                                    %
                                                </span>
                                            </>
                                        ) : (
                                            item.value.toLocaleString()
                                        )}
                                    </span>
                                </div>
                                <div
                                    className="h-1.5 overflow-hidden rounded-full"
                                    style={{ background: `color-mix(in srgb, ${barColor} 13%, transparent)` }}
                                >
                                    <div
                                        className="chart-bar-grow h-full rounded-full transition-[width] duration-500"
                                        style={{
                                            width: `${width}%`,
                                            background: barColor,
                                            animationDelay: `${index * 50}ms`,
                                        }}
                                    />
                                </div>
                            </div>
                        );
                    })
                )}
            </CardContent>
        </Card>
    );
}

export { RechartsBar as Bar, RechartsBarChart as BarChart, Pie as RechartsPie, PieChart as RechartsPieChart };
