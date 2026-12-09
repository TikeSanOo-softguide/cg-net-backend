import { useEffect, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    CircleAlert,
    EyeIcon,
    EyeOffIcon,
    LoaderCircleIcon,
    PackageIcon,
    PencilIcon,
    RefreshCwIcon,
    SaveIcon,
    StarIcon,
    XIcon,
} from 'lucide-react';

import { SearchInput } from '@/components/SearchInput';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ColorPicker } from '@/components/ui/color-picker';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { EDGE_CELL, headerCellClass } from '@/components/data-table/styles';
import { ColumnHeaderLabel } from '@/components/data-table/toolbar';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { formLabelClass } from '@/lib/form-control';
import { formatTopUpNumber, TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

type ProductType = 'CG_NET' | 'FTTH' | 'CG';

type Product = {
    id: number;
    type: ProductType;
    product_id: string;
    product_name: string;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
    product_price: number;
    month_cycle: number;
    month_cycle_unit: string;
    product_line: string;
    product_speed: string;
    total_data: string | null;
    installation_fee: number | null;
    display_color: string | null;
    is_active: boolean;
    is_special: boolean;
    is_available: boolean;
    sort_order: number;
    last_synced_at: string | null;
};

type Props = {
    products: Product[];
    filters: {
        search: string;
        type: ProductType | 'all';
        line: string;
    };
};

const productTypes: ProductType[] = ['FTTH', 'CG', 'CG_NET'];
const productTypeBadgeClass: Record<ProductType, string> = {
    FTTH: 'border-sky-500/25 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    CG: 'border-emerald-500/25 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    CG_NET: 'border-violet-500/25 bg-violet-500/10 text-violet-700 dark:text-violet-300',
};

export default function CgNetCatalog({ products, filters }: Props) {
    const { t } = useTranslation();
    const can = useCan();
    const { flash } = usePage<PageProps>().props;
    const [type, setType] = useState<ProductType | 'all'>(filters.type);
    const [lineFilter, setLineFilter] = useState(filters.line);
    const [search, setSearch] = useState(filters.search);
    const [syncing, setSyncing] = useState(false);
    const debounce = useRef<number>(0);

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => setType(filters.type), [filters.type]);
    useEffect(() => setLineFilter(filters.line), [filters.line]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<Props['filters']>) => {
        window.clearTimeout(debounce.current);

        const nextSearch = next.search ?? search;
        const nextType = next.type ?? type;
        const nextLine = next.line ?? lineFilter;

        router.get(
            '/packages/cg-net-products',
            {
                search: nextSearch || undefined,
                type: nextType === 'all' ? undefined : nextType,
                line: nextLine === 'all' ? undefined : nextLine,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const updateSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit({ search: value }), 300);
    };

    const normalizedSearch = search.trim().toLowerCase();
    const lines = Array.from(
        new Set(
            products
                .filter((product) => type === 'all' || product.type === type)
                .map((product) => product.product_line.trim())
                .filter(Boolean),
        ),
    ).sort((a, b) => a.localeCompare(b));
    const changeType = (nextType: ProductType | 'all') => {
        const nextLineFilter =
            lineFilter !== 'all' &&
            !products.some(
                (product) =>
                    (nextType === 'all' || product.type === nextType) && product.product_line.trim() === lineFilter,
            )
                ? 'all'
                : lineFilter;

        setType(nextType);
        setLineFilter(nextLineFilter);
        visit({ type: nextType, line: nextLineFilter });
    };
    const visibleProducts = products.filter((product) => {
        const matchesType = type === 'all' || product.type === type;
        const matchesLine = lineFilter === 'all' || product.product_line.trim() === lineFilter;
        const matchesSearch =
            !normalizedSearch ||
            [
                product.product_id,
                product.product_name,
                product.product_name_en,
                product.product_name_my,
                product.product_name_zh,
            ].some((value) => value?.toLowerCase().includes(normalizedSearch));

        return matchesType && matchesLine && matchesSearch;
    });

    return (
        <>
            <Head title={t('menu.cg_products')} />
            <PageContent>
                <PageHeader
                    actions={
                        can('packages.update') ? (
                            <Button
                                type="button"
                                size="sm"
                                className="gap-1.5"
                                disabled={syncing}
                                onClick={() => {
                                    setSyncing(true);
                                    router.post(
                                        '/packages/cg-net-products/sync',
                                        {},
                                        { preserveScroll: true, onFinish: () => setSyncing(false) },
                                    );
                                }}
                            >
                                <RefreshCwIcon className={`size-3.5 ${syncing ? 'animate-spin' : ''}`} />
                                {t(syncing ? 'packages.cg_net_catalog.syncing' : 'packages.cg_net_catalog.sync')}
                            </Button>
                        ) : null
                    }
                />

                {flash.error ? (
                    <div
                        role="alert"
                        className="flex w-full items-center gap-2 rounded-md ring-1 ring-inset px-3 py-2.5 text-sm font-semibold ring-danger bg-danger/10 text-danger"
                    >
                        <CircleAlert className="size-4 shrink-0" />
                        {t(flash.error)}
                    </div>
                ) : null}

                <Card className="gap-0 border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]">
                    <div className="flex flex-col gap-3 border-b border-border/70 bg-card/95 px-4 py-3.5 backdrop-blur lg:flex-row lg:items-start lg:justify-between sm:px-5">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                            <FormField
                                label={t('packages.cg_net_catalog.search_label')}
                                htmlFor="package-catalog-search"
                                className="sm:w-64"
                                labelClassName="text-[13px]"
                            >
                                <SearchInput
                                    id="package-catalog-search"
                                    value={search}
                                    onChange={updateSearch}
                                    placeholder={t('packages.cg_net_catalog.search_placeholder')}
                                    ariaLabel={t('packages.cg_net_catalog.search_placeholder')}
                                    size="sm"
                                />
                            </FormField>
                            <div className="group/field mt-1 flex min-w-0 flex-col">
                                <span
                                    id="package-type-filter-label"
                                    className={cn(formLabelClass, 'block text-[13px] font-medium leading-none')}
                                >
                                    {t('packages.cg_net_catalog.type_label')}
                                </span>
                                <div className="mt-3 w-full max-w-full overflow-x-auto">
                                    <div
                                        className="flex h-8 w-max flex-nowrap gap-1 rounded-[8px] bg-muted/70 p-0.5 shadow-inner"
                                        role="tablist"
                                        aria-labelledby="package-type-filter-label"
                                    >
                                        <TypeTab
                                            active={type === 'all'}
                                            count={products.length}
                                            onClick={() => changeType('all')}
                                        >
                                            {t('packages.cg_net_catalog.all_types')}
                                        </TypeTab>
                                        {productTypes.map((item) => (
                                            <TypeTab
                                                key={item}
                                                active={type === item}
                                                count={products.filter((product) => product.type === item).length}
                                                onClick={() => changeType(item)}
                                            >
                                                {t(`packages.cg_net_catalog.type_${item.toLowerCase()}`)}
                                            </TypeTab>
                                        ))}
                                    </div>
                                </div>
                            </div>
                            <FormField
                                label={t('packages.cg_net_catalog.line_label')}
                                htmlFor="package-line-filter"
                                className="w-full shrink-0 sm:w-45"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={lineFilter}
                                    onValueChange={(nextLine) => {
                                        setLineFilter(nextLine);
                                        visit({ line: nextLine });
                                    }}
                                >
                                    <SelectTrigger
                                        id="package-line-filter"
                                        aria-label={t('packages.cg_net_catalog.line_filter')}
                                        className="h-8 [&_[data-slot=select-value]]:text-[11px] [&_[data-slot=select-value]]:font-medium"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('packages.cg_net_catalog.all_lines')}</SelectItem>
                                        {lines.map((line) => (
                                            <SelectItem key={line} value={line}>
                                                {line}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        </div>
                    </div>
                    {visibleProducts.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 px-4 py-12 text-center">
                            <span className="flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <PackageIcon className="size-5" />
                            </span>
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    normalizedSearch || type !== 'all' || lineFilter !== 'all'
                                        ? 'packages.cg_net_catalog.search_empty'
                                        : 'packages.cg_net_catalog.empty',
                                )}
                            </p>
                        </div>
                    ) : (
                        <div className="px-4 pb-3 sm:px-5">
                            <Table>
                                <TableHeader className="bg-transparent">
                                    <TableRow className="border-b border-border hover:bg-transparent">
                                        <CatalogTableHead label={t('packages.cg_net_catalog.product_id')} />
                                        <CatalogTableHead
                                            label={t('packages.cg_net_catalog.product')}
                                            className="min-w-[220px]"
                                        />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.product_line')} />
                                        <CatalogTableHead label={t('packages.speed')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.total_data')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.month_cycle')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.type')} />
                                        <CatalogTableHead label={t('packages.price')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.installation_fee')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.order')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.color')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.visibility')} />
                                        <CatalogTableHead label={t('packages.cg_net_catalog.special')} />
                                        {can('packages.update') ? (
                                            <CatalogTableHead
                                                label={t('common.actions')}
                                                className="w-px text-center"
                                                labelClassName="justify-center"
                                            />
                                        ) : null}
                                    </TableRow>
                                </TableHeader>
                                <TableBody className="[&_td:first-child]:pl-3.5 [&_td:last-child]:pr-3.5">
                                    {visibleProducts.map((product) => (
                                        <CatalogProductRow
                                            key={product.id}
                                            product={product}
                                            canUpdate={can('packages.update')}
                                        />
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </Card>
            </PageContent>
        </>
    );
}

function CatalogTableHead({
    label,
    className,
    labelClassName,
}: {
    label: string;
    className?: string;
    labelClassName?: string;
}) {
    return (
        <TableHead className={cn(headerCellClass, EDGE_CELL, className)}>
            <ColumnHeaderLabel label={label} className={labelClassName} />
        </TableHead>
    );
}

function TypeTab({
    active,
    children,
    count,
    onClick,
}: {
    active: boolean;
    children: string;
    count: number;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            role="tab"
            aria-selected={active}
            onClick={onClick}
            className={`inline-flex h-7 shrink-0 items-center gap-1.5 rounded-[6px] border px-2.5 py-0 text-[11px] font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                active
                    ? 'border-transparent bg-card text-foreground shadow-sm ring-1 ring-border'
                    : 'border-transparent text-muted-foreground hover:bg-background/70 hover:text-foreground'
            }`}
        >
            {children}
            <span
                className={`inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] tabular-nums ${
                    active ? 'bg-primary/10 text-primary' : 'bg-background/70 text-muted-foreground'
                }`}
            >
                {count}
            </span>
        </button>
    );
}

function CatalogProductRow({ product, canUpdate }: { product: Product; canUpdate: boolean }) {
    const { t, locale } = useTranslation();
    const [nameDialogOpen, setNameDialogOpen] = useState(false);
    const form = useForm({
        is_active: product.is_active,
        is_special: product.is_special,
        product_name_en: product.product_name_en,
        product_name_my: product.product_name_my,
        product_name_zh: product.product_name_zh,
        sort_order: product.sort_order,
        display_color: product.display_color,
    });
    const customName =
        locale === 'my'
            ? form.data.product_name_my
            : locale === 'zh'
              ? form.data.product_name_zh
              : form.data.product_name_en;

    const save = () => {
        form.put(`/packages/cg-net-products/${product.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults();
                setNameDialogOpen(false);
            },
        });
    };

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <TableRow className={!product.is_available ? 'bg-warning/20 hover:bg-warning/25' : undefined}>
                    <TableCell>{product.product_id}</TableCell>
                    <TableCell className="min-w-[220px] whitespace-normal">
                        <div className="flex items-center gap-1.5 font-medium text-foreground">
                            {product.product_name}
                            {canUpdate ? (
                                <DropdownMenu open={nameDialogOpen} onOpenChange={setNameDialogOpen} modal={false}>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            aria-label={`${t('common.edit')} ${product.product_name}`}
                                            title={t('common.edit')}
                                            className="inline-flex size-6 shrink-0 items-center justify-center rounded-[5px] text-primary transition-colors hover:bg-primary/10 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        >
                                            <PencilIcon aria-hidden="true" className="size-3.5" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        side="right"
                                        align="start"
                                        sideOffset={8}
                                        className="w-[320px] min-w-0 space-y-3 border-border bg-card p-4 text-card-foreground shadow-lg"
                                    >
                                        <div className="space-y-1.5">
                                            <label
                                                htmlFor={`product-name-en-${product.id}`}
                                                className="text-xs font-medium text-foreground"
                                            >
                                                {t('packages.cg_net_catalog.product_name_en')}
                                            </label>
                                            <Input
                                                id={`product-name-en-${product.id}`}
                                                placeholder={t('packages.name_en_placeholder')}
                                                value={form.data.product_name_en ?? ''}
                                                disabled={form.processing}
                                                className="h-9"
                                                onChange={(event) =>
                                                    form.setData('product_name_en', event.target.value || null)
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <label
                                                htmlFor={`product-name-my-${product.id}`}
                                                className="text-xs font-medium text-foreground"
                                            >
                                                {t('packages.cg_net_catalog.product_name_my')}
                                            </label>
                                            <Input
                                                id={`product-name-my-${product.id}`}
                                                placeholder={t('packages.name_my_placeholder')}
                                                value={form.data.product_name_my ?? ''}
                                                disabled={form.processing}
                                                className="h-9"
                                                onChange={(event) =>
                                                    form.setData('product_name_my', event.target.value || null)
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <label
                                                htmlFor={`product-name-zh-${product.id}`}
                                                className="text-xs font-medium text-foreground"
                                            >
                                                {t('packages.cg_net_catalog.product_name_zh')}
                                            </label>
                                            <Input
                                                id={`product-name-zh-${product.id}`}
                                                placeholder={t('packages.name_zh_placeholder')}
                                                value={form.data.product_name_zh ?? ''}
                                                disabled={form.processing}
                                                className="h-9"
                                                onChange={(event) =>
                                                    form.setData('product_name_zh', event.target.value || null)
                                                }
                                            />
                                        </div>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ) : null}
                        </div>
                        {customName?.trim() ? (
                            <div className="mt-1 text-[11px] text-muted-foreground">{customName}</div>
                        ) : null}
                    </TableCell>
                    <TableCell>{product.product_line || '—'}</TableCell>
                    <TableCell>{product.product_speed || '—'}</TableCell>
                    <TableCell>{product.total_data || '—'}</TableCell>
                    <TableCell>
                        {product.month_cycle} {product.month_cycle_unit}
                    </TableCell>
                    <TableCell>
                        <div className="flex flex-col items-start gap-1.5">
                            <Badge variant="outline" className={productTypeBadgeClass[product.type]}>
                                {t(`packages.cg_net_catalog.type_${product.type.toLowerCase()}`)}
                            </Badge>
                        </div>
                    </TableCell>
                    <TableCell className="tabular-nums">
                        <span className="font-heading">
                            <span className="text-[14px] font-semibold tabular-nums">
                                {formatTopUpNumber(product.product_price)}
                            </span>
                            <span className="ml-1 text-[12px]">{TOP_UP_CARD_CURRENCY}</span>
                        </span>
                    </TableCell>
                    <TableCell className="tabular-nums">
                        {product.installation_fee !== null ? (
                            <span className="font-heading">
                                <span className="text-[14px] font-semibold tabular-nums">
                                    {formatTopUpNumber(product.installation_fee)}
                                </span>
                                <span className="ml-1 text-[12px]">{TOP_UP_CARD_CURRENCY}</span>
                            </span>
                        ) : (
                            '—'
                        )}
                    </TableCell>
                    <TableCell>
                        <Input
                            type="number"
                            min={0}
                            step={1}
                            aria-label={`${t('packages.cg_net_catalog.order')} ${product.product_name}`}
                            value={form.data.sort_order}
                            disabled={!canUpdate || form.processing}
                            className="h-9 w-20"
                            onChange={(event) => form.setData('sort_order', Number(event.target.value))}
                        />
                    </TableCell>
                    <TableCell>
                        <ColorPicker
                            ariaLabel={`${t('packages.cg_net_catalog.color')} ${product.product_name}`}
                            value={form.data.display_color}
                            disabled={!canUpdate || form.processing}
                            formatPicker
                            onChange={(color) => form.setData('display_color', color)}
                            onClear={() => form.setData('display_color', null)}
                            clearLabel={t('common.clear')}
                        />
                    </TableCell>
                    <TableCell>
                        <div className="w-28">
                            <button
                                type="button"
                                aria-label={`${t('packages.cg_net_catalog.visibility')} ${product.product_name}`}
                                aria-pressed={form.data.is_active}
                                disabled={!canUpdate || form.processing}
                                onClick={() => form.setData('is_active', !form.data.is_active)}
                                className="inline-flex items-center gap-1.5 rounded-[6px] px-2 py-1 text-xs font-medium whitespace-nowrap text-primary transition-colors hover:bg-primary/10 disabled:cursor-not-allowed disabled:text-muted-foreground"
                            >
                                {form.data.is_active ? (
                                    <EyeIcon className="size-3.5" />
                                ) : (
                                    <EyeOffIcon className="size-3.5" />
                                )}
                                {t(
                                    form.data.is_active
                                        ? 'packages.cg_net_catalog.visible'
                                        : 'packages.cg_net_catalog.hidden',
                                )}
                            </button>
                        </div>
                    </TableCell>
                    <TableCell>
                        <button
                            type="button"
                            aria-label={`${t('packages.cg_net_catalog.special')} ${product.product_name}`}
                            aria-pressed={form.data.is_special}
                            disabled={!canUpdate || form.processing}
                            onClick={() => form.setData('is_special', !form.data.is_special)}
                            className="rounded-[6px] p-1.5 transition-colors hover:bg-muted disabled:cursor-not-allowed"
                        >
                            <StarIcon
                                className={
                                    form.data.is_special
                                        ? 'size-4 fill-amber-400 text-amber-500'
                                        : 'size-4 text-muted-foreground'
                                }
                            />
                        </button>
                    </TableCell>
                    {canUpdate ? (
                        <TableCell className="relative text-center">
                            <div className="flex h-full items-center justify-center gap-1">
                                {form.isDirty ? (
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <span className="inline-flex">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-danger/12 px-0 text-danger transition-all duration-200 ease-out hover:scale-105 hover:bg-danger hover:text-danger-foreground hover:shadow-sm active:scale-95"
                                                    disabled={form.processing}
                                                    aria-label={t('packages.cg_net_catalog.discard_changes')}
                                                    onClick={() => form.reset()}
                                                >
                                                    <XIcon className="size-3.5" strokeWidth={1.85} />
                                                </Button>
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent
                                            side="top"
                                            sideOffset={6}
                                            className="rounded-[4px] px-1.5 py-0.5 text-[10px]"
                                        >
                                            {t('packages.cg_net_catalog.discard_changes')}
                                        </TooltipContent>
                                    </Tooltip>
                                ) : (
                                    <span aria-hidden="true" className="size-7 shrink-0" />
                                )}
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span className="inline-flex">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-primary/12 px-0 text-primary transition-all duration-200 ease-out hover:scale-105 hover:bg-primary hover:text-primary-foreground hover:shadow-sm active:scale-95"
                                                disabled={form.processing}
                                                aria-label={t(
                                                    form.processing
                                                        ? 'packages.cg_net_catalog.saving'
                                                        : 'packages.cg_net_catalog.save',
                                                )}
                                                onClick={save}
                                            >
                                                {form.processing ? (
                                                    <LoaderCircleIcon className="size-4 animate-spin" />
                                                ) : (
                                                    <SaveIcon className="size-4" />
                                                )}
                                            </Button>
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        side="top"
                                        sideOffset={6}
                                        className="rounded-[4px] px-1.5 py-0.5 text-[10px]"
                                    >
                                        {t(
                                            form.processing
                                                ? 'packages.cg_net_catalog.saving'
                                                : 'packages.cg_net_catalog.save',
                                        )}
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        </TableCell>
                    ) : null}
                </TableRow>
            </TooltipTrigger>
            {!product.is_available ? (
                <TooltipContent side="top" arrowClassName="fill-amber-700" className="bg-amber-700 text-white">
                    {t('packages.cg_net_catalog.unavailable')}
                </TooltipContent>
            ) : null}
        </Tooltip>
    );
}
