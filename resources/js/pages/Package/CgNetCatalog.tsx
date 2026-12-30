import { useCallback, useEffect, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    CircleAlert,
    EyeIcon,
    EyeOffIcon,
    LoaderCircleIcon,
    PackageIcon,
    PencilIcon,
    PlusIcon,
    RefreshCwIcon,
    SaveIcon,
    SquarePenIcon,
    StarIcon,
    Trash2Icon,
    XIcon,
} from 'lucide-react';

import { ToolbarIconButton } from '@/components/data-table/toolbar';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SearchInput } from '@/components/SearchInput';
import { TableActionButton } from '@/components/TableActionButton';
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
import { EDGE_CELL, headerCellClass, toolbarFiltersWrapperClass } from '@/components/data-table/styles';
import { ColumnHeaderLabel } from '@/components/data-table/toolbar';
import { useCan } from '@/hooks/useCan';
import { toast } from '@/hooks/use-toast';
import { useTranslation } from '@/hooks/useTranslation';
import { formLabelClass } from '@/lib/form-control';
import { borderRadiusClass, DEFAULT_THEME_SETTINGS } from '@/lib/theme-settings';
import { CG_NET_NETWORK_NAME_MAX_LENGTH, validateCgNetNetworkName } from '@/lib/cg-net-network-name-validation';
import { CG_NET_PACKAGE_NAME_MAX_LENGTH, validateCgNetPackageName } from '@/lib/cg-net-package-name-validation';
import { formatTopUpNumber, TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import { cn } from '@/lib/utils';
import { useOptionalThemeSettings } from '@/providers/ThemeSettingsProvider';
import {
    addonNameFields,
    getAddonNameError,
    getAddonPriceError,
    validateAddonName,
    validateAddonPrice,
} from './cgnet-catalog-validation';
import type { PageProps } from '@/types';

type ProductType = 'CG_NET' | 'FTTH' | 'CG';
type CatalogSection = 'lines' | 'packages' | 'addons';
const MAX_CG_NET_DISPLAY_ORDER = 9999;

type Product = {
    id: number;
    type: ProductType;
    product_id: string;
    product_name: string;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
    product_line_en: string | null;
    product_line_my: string | null;
    product_line_zh: string | null;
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

type Addon = {
    id: number;
    name_en: string;
    name_my: string;
    name_zh: string;
    price: number;
};

type Props = {
    products: Product[];
    addons: Addon[];
    filters: {
        search: string;
        type: ProductType | 'all';
        line: string;
        visibility: 'all' | 'visible' | 'hidden';
        special: 'all' | 'special' | 'not_special';
    };
};

type ProductBulkUpdate = {
    kind: 'product';
    id: number;
    is_active: boolean;
    is_special: boolean;
    product_name_en: string | null;
    product_name_my: string | null;
    product_name_zh: string | null;
    sort_order: number;
    display_color: string | null;
};
type LineBulkUpdate = {
    kind: 'line';
    line: string;
    product_line_en: string | null;
    product_line_my: string | null;
    product_line_zh: string | null;
};
type ProductRowUpdate = ProductBulkUpdate | LineBulkUpdate;
type ProductRowActions = {
    getUpdate: () => ProductRowUpdate;
    validate: () => boolean;
    markSaved: () => void;
    discard: () => void;
};
type ProductRowStateChange = (id: number, isDirty: boolean, actions: ProductRowActions | null) => void;

const productTypes: ProductType[] = ['FTTH', 'CG', 'CG_NET'];
const defaultDisplayColor = '#0100ca';
const localizedNameFields = [
    { language: 'en', field: 'product_name_en' },
    { language: 'my', field: 'product_name_my' },
    { language: 'zh', field: 'product_name_zh' },
] as const;
const localizedLineFields = [
    { language: 'en', field: 'product_line_en' },
    { language: 'my', field: 'product_line_my' },
    { language: 'zh', field: 'product_line_zh' },
] as const;
const productTypeBadgeClass: Record<ProductType, string> = {
    FTTH: 'border-sky-500/25 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    CG: 'border-emerald-500/25 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    CG_NET: 'border-violet-500/25 bg-violet-500/10 text-violet-700 dark:text-violet-300',
};

function productTypeTranslationKey(type: ProductType): string {
    return `packages.cg_net_catalog.type_${type === 'CG' ? 'cg_router' : type.toLowerCase()}`;
}

function localizedNetworkName(product: Product, locale: string): string {
    const originalName = product.product_line.trim();
    const localizedName =
        locale === 'my' ? product.product_line_my : locale === 'zh' ? product.product_line_zh : product.product_line_en;
    const trimmedLocalizedName = localizedName?.trim();

    return trimmedLocalizedName && trimmedLocalizedName !== originalName
        ? `${originalName} (${trimmedLocalizedName})`
        : originalName;
}

function parseProductType(value: string): ProductType | 'all' | undefined {
    if (value === 'all') {
        return value;
    }

    return productTypes.find((type) => type === value);
}

function trimLocalizedName(value: string | null): string | null {
    const trimmed = value?.trim() ?? '';

    return trimmed === '' ? null : trimmed;
}

export default function CgNetCatalog({ products, addons, filters }: Props) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const canCreate = can('packages.create');
    const canUpdate = can('packages.update');
    const canDelete = can('packages.delete');
    const themeSettings = useOptionalThemeSettings();
    const { flash } = usePage<PageProps>().props;
    const [selectedSection, setSelectedSection] = useState<CatalogSection>('packages');
    const [type, setType] = useState<ProductType | 'all'>(filters.type);
    const [lineFilter, setLineFilter] = useState(filters.line);
    const [search, setSearch] = useState(filters.search);
    const [visibility, setVisibility] = useState(filters.visibility);
    const [special, setSpecial] = useState(filters.special);
    const [displayOrderDirection, setDisplayOrderDirection] = useState<'asc' | 'desc'>('asc');
    const [syncing, setSyncing] = useState(false);
    const [savingAll, setSavingAll] = useState(false);
    const [dirtyProductIds, setDirtyProductIds] = useState<Set<number>>(() => new Set());
    const debounce = useRef<number>(0);
    const productRowActions = useRef(new Map<number, ProductRowActions>());

    const updateProductRowState = useCallback((id: number, isDirty: boolean, actions: ProductRowActions | null) => {
        if (isDirty && actions) {
            productRowActions.current.set(id, actions);
        } else {
            productRowActions.current.delete(id);
        }

        setDirtyProductIds((current) => {
            if (current.has(id) === isDirty) {
                return current;
            }

            const next = new Set(current);

            if (isDirty) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    }, []);

    const discardAll = () => {
        if (!canUpdate) {
            return;
        }

        Array.from(dirtyProductIds).forEach((id) => productRowActions.current.get(id)?.discard());
    };

    const saveAll = () => {
        if (!canUpdate) {
            return;
        }

        const actions = Array.from(dirtyProductIds)
            .map((id) => productRowActions.current.get(id))
            .filter((action): action is ProductRowActions => action !== undefined);

        if (actions.length === 0) {
            return;
        }

        if (actions.map((action) => action.validate()).some((isValid) => !isValid)) {
            return;
        }

        const updates = actions.map((action) => action.getUpdate());
        const productUpdates = updates.flatMap((update) => {
            if (update.kind !== 'product') {
                return [];
            }

            return [
                {
                    id: update.id,
                    is_active: update.is_active,
                    is_special: update.is_special,
                    product_name_en: update.product_name_en,
                    product_name_my: update.product_name_my,
                    product_name_zh: update.product_name_zh,
                    sort_order: update.sort_order,
                    display_color: update.display_color,
                },
            ];
        });
        const lineUpdates = updates.flatMap((update) => {
            if (update.kind !== 'line') {
                return [];
            }

            return [
                {
                    line: update.line,
                    product_line_en: update.product_line_en,
                    product_line_my: update.product_line_my,
                    product_line_zh: update.product_line_zh,
                },
            ];
        });

        setSavingAll(true);
        router.put(
            '/packages/cg-net-products/bulk-update',
            {
                ...(productUpdates.length > 0 ? { products: productUpdates } : {}),
                ...(lineUpdates.length > 0 ? { lines: lineUpdates } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => actions.forEach((action) => action.markSaved()),
                onFinish: () => setSavingAll(false),
            },
        );
    };

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => setType(filters.type), [filters.type]);
    useEffect(() => setLineFilter(filters.line), [filters.line]);
    useEffect(() => setVisibility(filters.visibility), [filters.visibility]);
    useEffect(() => setSpecial(filters.special), [filters.special]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<Props['filters']>) => {
        window.clearTimeout(debounce.current);

        const nextSearch = next.search ?? search;
        const nextType = next.type ?? type;
        const nextLine = next.line ?? lineFilter;
        const nextVisibility = next.visibility ?? visibility;
        const nextSpecial = next.special ?? special;

        router.get(
            '/packages/cg-net-products',
            {
                search: nextSearch || undefined,
                type: nextType === 'all' ? undefined : nextType,
                line: nextLine === 'all' ? undefined : nextLine,
                visibility: nextVisibility === 'all' ? undefined : nextVisibility,
                special: nextSpecial === 'all' ? undefined : nextSpecial,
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
    const radiusClass = borderRadiusClass[themeSettings?.borderRadius ?? DEFAULT_THEME_SETTINGS.borderRadius];
    const matchesPackageFilters = (product: Product) => {
        const matchesLine = lineFilter === 'all' || product.product_line.trim() === lineFilter;
        const matchesVisibility = visibility === 'all' || product.is_active === (visibility === 'visible');
        const matchesSpecial = special === 'all' || product.is_special === (special === 'special');
        const matchesSearch =
            !normalizedSearch ||
            [
                product.product_id,
                product.product_name,
                product.product_name_en,
                product.product_name_my,
                product.product_name_zh,
            ].some((value) => value?.toLowerCase().includes(normalizedSearch));

        return matchesLine && matchesVisibility && matchesSpecial && matchesSearch;
    };
    const countPackages = (productType: ProductType | 'all') =>
        products.filter(
            (product) => (productType === 'all' || product.type === productType) && matchesPackageFilters(product),
        ).length;
    const lineTypeOptions = [
        {
            value: 'all' as const,
            label: t('packages.cg_net_catalog.all_types'),
        },
        ...productTypes.map((productType) => ({
            value: productType,
            label: t(productTypeTranslationKey(productType)),
        })),
    ];
    const lineOptions = new Map<string, string>();
    products
        .filter((product) => type === 'all' || product.type === type)
        .forEach((product) => {
            const line = product.product_line.trim();

            if (!line) {
                return;
            }

            const localizedName = localizedNetworkName(product, locale);
            const existingName = lineOptions.get(line);

            if (!existingName || existingName === line) {
                lineOptions.set(line, localizedName);
            }
        });
    const lines = Array.from(lineOptions, ([value, label]) => ({ value, label })).sort((a, b) =>
        a.label.localeCompare(b.label),
    );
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
    const visibleProducts = products.filter(
        (product) => (type === 'all' || product.type === type) && matchesPackageFilters(product),
    );
    const sortedVisibleProducts = productTypes.flatMap((productType) =>
        visibleProducts
            .filter((product) => product.type === productType)
            .sort((left, right) => {
                const orderDifference = left.sort_order - right.sort_order;
                const direction = displayOrderDirection === 'asc' ? 1 : -1;

                return orderDifference * direction || left.id - right.id;
            }),
    );
    return (
        <>
            <Head title={t('menu.cg_products')} />
            <PageContent>
                <PageHeader
                    actions={
                        canUpdate && selectedSection !== 'addons' ? (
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

                <section className={cn(radiusClass, 'border bg-card p-4')}>
                    <div className="flex flex-wrap items-center justify-center gap-6">
                        <label className="mr-6 flex cursor-pointer items-center gap-2">
                            <input
                                type="radio"
                                name="cg-net-catalog-section"
                                value="lines"
                                checked={selectedSection === 'lines'}
                                onChange={() => setSelectedSection('lines')}
                                className="size-4 accent-primary"
                            />
                            <span className="text-sm font-medium">{t('packages.cg_net_catalog.lines_tab')}</span>
                        </label>
                        <label className="mr-6 flex cursor-pointer items-center gap-2">
                            <input
                                type="radio"
                                name="cg-net-catalog-section"
                                value="packages"
                                checked={selectedSection === 'packages'}
                                onChange={() => setSelectedSection('packages')}
                                className="size-4 accent-primary"
                            />
                            <span className="text-sm font-medium">{t('packages.cg_net_catalog.packages_tab')}</span>
                        </label>
                        <label className="mr-6 flex cursor-pointer items-center gap-2">
                            <input
                                type="radio"
                                name="cg-net-catalog-section"
                                value="addons"
                                checked={selectedSection === 'addons'}
                                onChange={() => setSelectedSection('addons')}
                                className="size-4 accent-primary"
                            />
                            <span className="text-sm font-medium">{t('packages.addons.title')}</span>
                        </label>
                    </div>
                </section>

                {selectedSection === 'addons' ? (
                    <AddonsCatalog
                        addons={addons}
                        radiusClass={radiusClass}
                        canCreate={canCreate}
                        canUpdate={canUpdate}
                        canDelete={canDelete}
                    />
                ) : selectedSection === 'packages' ? (
                    <Card
                        className={cn(
                            radiusClass,
                            'overflow-hidden gap-0 border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]',
                        )}
                    >
                        <div className="flex flex-col gap-3 border-b border-border/70 bg-card/95 px-4 py-3.5 backdrop-blur lg:flex-row lg:items-start lg:justify-between sm:px-5">
                            <div className="flex w-full min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap lg:flex-1">
                                <FormField
                                    label={t('packages.cg_net_catalog.search_label')}
                                    htmlFor="package-catalog-search"
                                    className="w-full shrink-0 sm:w-60"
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
                                <div className="group/field mt-1 flex w-full shrink-0 min-w-0 flex-col sm:w-auto sm:max-w-full">
                                    <span
                                        id="package-type-filter-label"
                                        className={cn(
                                            formLabelClass,
                                            'block text-[13px] font-medium',
                                            locale === 'my' ? 'leading-[1.5]' : 'leading-none',
                                        )}
                                    >
                                        {t('packages.cg_net_catalog.type_label')}
                                    </span>
                                    <div className={cn('mt-3 w-full max-w-full', locale === 'my' && '-translate-y-px')}>
                                        <div
                                            className="flex h-auto w-full flex-wrap gap-1 rounded-[8px] bg-muted/70 p-0.5 shadow-inner"
                                            role="tablist"
                                            aria-labelledby="package-type-filter-label"
                                        >
                                            <TypeTab
                                                active={type === 'all'}
                                                count={countPackages('all')}
                                                onClick={() => changeType('all')}
                                            >
                                                {t('packages.cg_net_catalog.all_types')}
                                            </TypeTab>
                                            {productTypes.map((item) => (
                                                <TypeTab
                                                    key={item}
                                                    active={type === item}
                                                    count={countPackages(item)}
                                                    onClick={() => changeType(item)}
                                                >
                                                    {t(productTypeTranslationKey(item))}
                                                </TypeTab>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                                <FormField
                                    label={t('packages.cg_net_catalog.line_label')}
                                    htmlFor="package-line-filter"
                                    className="w-full shrink-0 sm:w-60"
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
                                            className="h-8 [&_[data-slot=select-value]]:truncate [&_[data-slot=select-value]]:text-[11px] [&_[data-slot=select-value]]:font-medium"
                                        >
                                            <SelectValue className="min-w-0 flex-1 overflow-hidden text-ellipsis whitespace-nowrap" />
                                        </SelectTrigger>
                                        <SelectContent className="max-w-[260px]">
                                            <SelectItem value="all">
                                                {t('packages.cg_net_catalog.all_lines')}
                                            </SelectItem>
                                            {lines.map(({ value, label }) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                    className="grid min-w-0 grid-cols-[minmax(0,1fr)_14px] gap-2 pr-2"
                                                    textClassName="block min-w-0 whitespace-normal break-words"
                                                >
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField
                                    label={t('packages.cg_net_catalog.visibility')}
                                    htmlFor="package-visibility-filter"
                                    className="w-full shrink-0 sm:w-40"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={visibility}
                                        onValueChange={(nextVisibility) => {
                                            if (
                                                nextVisibility !== 'all' &&
                                                nextVisibility !== 'visible' &&
                                                nextVisibility !== 'hidden'
                                            ) {
                                                return;
                                            }

                                            setVisibility(nextVisibility);
                                            visit({ visibility: nextVisibility });
                                        }}
                                    >
                                        <SelectTrigger
                                            id="package-visibility-filter"
                                            className="h-8 text-[11px] font-medium"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('common.all')}</SelectItem>
                                            <SelectItem value="visible">
                                                {t('packages.cg_net_catalog.visible')}
                                            </SelectItem>
                                            <SelectItem value="hidden">
                                                {t('packages.cg_net_catalog.hidden')}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField
                                    label={t('packages.cg_net_catalog.special')}
                                    htmlFor="package-special-filter"
                                    className="w-full shrink-0 sm:w-40"
                                    labelClassName="text-[13px]"
                                >
                                    <Select
                                        value={special}
                                        onValueChange={(nextSpecial) => {
                                            if (
                                                nextSpecial !== 'all' &&
                                                nextSpecial !== 'special' &&
                                                nextSpecial !== 'not_special'
                                            ) {
                                                return;
                                            }

                                            setSpecial(nextSpecial);
                                            visit({ special: nextSpecial });
                                        }}
                                    >
                                        <SelectTrigger
                                            id="package-special-filter"
                                            className="h-8 text-[11px] font-medium"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('common.all')}</SelectItem>
                                            <SelectItem value="special">
                                                {t('packages.cg_net_catalog.special')}
                                            </SelectItem>
                                            <SelectItem value="not_special">
                                                {t('packages.cg_net_catalog.not_special')}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                {canUpdate ? (
                                    <div
                                        className={cn(
                                            'flex items-center gap-2 self-end sm:ml-auto sm:self-center sm:translate-y-1',
                                            dirtyProductIds.size === 0 && 'invisible',
                                        )}
                                        aria-hidden={dirtyProductIds.size === 0}
                                    >
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="border-danger bg-danger/10 text-danger hover:bg-danger/20 hover:text-danger"
                                            disabled={savingAll}
                                            onClick={discardAll}
                                        >
                                            <XIcon className="size-3.5" />
                                            {t('packages.cg_net_catalog.discard_all')}
                                        </Button>
                                        <Button type="button" size="sm" disabled={savingAll} onClick={saveAll}>
                                            {savingAll ? (
                                                <LoaderCircleIcon className="size-3.5 animate-spin" />
                                            ) : (
                                                <SaveIcon className="size-3.5" />
                                            )}
                                            {t(
                                                savingAll
                                                    ? 'packages.cg_net_catalog.saving'
                                                    : 'packages.cg_net_catalog.save_all',
                                            )}
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        </div>
                        {visibleProducts.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 px-4 py-12 text-center">
                                <span className="flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <PackageIcon className="size-5" />
                                </span>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        normalizedSearch ||
                                            type !== 'all' ||
                                            lineFilter !== 'all' ||
                                            visibility !== 'all' ||
                                            special !== 'all'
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
                                                className="w-[260px] min-w-[220px] max-w-[260px]"
                                            />
                                            <CatalogTableHead
                                                label={t('packages.network')}
                                                className="w-[200px] min-w-[180px] max-w-[200px]"
                                            />
                                            <CatalogTableHead label={t('packages.speed')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.total_data')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.month_cycle')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.type')} />
                                            <CatalogTableHead label={t('packages.price')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.installation_fee')} />
                                            <TableHead
                                                aria-sort={displayOrderDirection === 'asc' ? 'ascending' : 'descending'}
                                                className={cn(headerCellClass, EDGE_CELL)}
                                            >
                                                <button
                                                    type="button"
                                                    className="inline-flex items-center gap-1.5 rounded-md py-0.5"
                                                    onClick={() =>
                                                        setDisplayOrderDirection((current) =>
                                                            current === 'asc' ? 'desc' : 'asc',
                                                        )
                                                    }
                                                >
                                                    <ColumnHeaderLabel label={t('packages.cg_net_catalog.order')} />
                                                    {displayOrderDirection === 'asc' ? (
                                                        <ArrowUpIcon className="size-3.5 text-muted-foreground" />
                                                    ) : (
                                                        <ArrowDownIcon className="size-3.5 text-muted-foreground" />
                                                    )}
                                                </button>
                                            </TableHead>
                                            <CatalogTableHead label={t('packages.cg_net_catalog.color')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.visibility')} />
                                            <CatalogTableHead label={t('packages.cg_net_catalog.special')} />
                                            {canUpdate ? (
                                                <CatalogTableHead
                                                    label={t('common.actions')}
                                                    className="w-16 min-w-16 text-center"
                                                    labelClassName="justify-center"
                                                />
                                            ) : null}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody className="[&_td:first-child]:pl-3.5 [&_td:last-child]:pr-3.5">
                                        {sortedVisibleProducts.map((product) => (
                                            <CatalogProductRow
                                                key={product.id}
                                                product={product}
                                                canUpdate={canUpdate}
                                                savingAll={savingAll}
                                                onRowStateChange={updateProductRowState}
                                            />
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </Card>
                ) : (
                    <LinesCatalog
                        products={products.filter((product) => type === 'all' || product.type === type)}
                        allProducts={products}
                        radiusClass={radiusClass}
                        type={type}
                        typeOptions={lineTypeOptions}
                        onTypeChange={(value) => {
                            const nextType = parseProductType(value);

                            if (nextType) {
                                changeType(nextType);
                            }
                        }}
                        canUpdate={canUpdate}
                        dirtyRowCount={dirtyProductIds.size}
                        savingAll={savingAll}
                        onSaveAll={saveAll}
                        onDiscardAll={discardAll}
                        onRowStateChange={updateProductRowState}
                    />
                )}
            </PageContent>
        </>
    );
}

function AddonsCatalog({
    addons,
    radiusClass,
    canCreate,
    canUpdate,
    canDelete,
}: {
    addons: Addon[];
    radiusClass: string;
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
}) {
    const { t, locale } = useTranslation();
    const [addonSearch, setAddonSearch] = useState('');
    const [creatingAddon, setCreatingAddon] = useState(false);
    const [addonToDelete, setAddonToDelete] = useState<Addon | null>(null);
    const [deletingAddon, setDeletingAddon] = useState(false);
    const [savingAll, setSavingAll] = useState(false);
    const [dirtyAddonIds, setDirtyAddonIds] = useState<Set<number>>(() => new Set());
    const addonRowActions = useRef(new Map<number, AddonRowActions>());
    const normalizedSearch = addonSearch.trim().toLowerCase();
    const filteredAddons = addons
        .filter((addon) =>
            !normalizedSearch
                ? true
                : [addon.name_en, addon.name_my, addon.name_zh].some((name) =>
                      name.toLowerCase().includes(normalizedSearch),
                  ),
        )
        .sort((left, right) => {
            const leftName = locale === 'my' ? left.name_my : locale === 'zh' ? left.name_zh : left.name_en;
            const rightName = locale === 'my' ? right.name_my : locale === 'zh' ? right.name_zh : right.name_en;

            return leftName.localeCompare(rightName);
        });

    const updateAddonRowState = useCallback((id: number, isDirty: boolean, actions: AddonRowActions | null) => {
        if (isDirty && actions) {
            addonRowActions.current.set(id, actions);
        } else {
            addonRowActions.current.delete(id);
        }

        setDirtyAddonIds((current) => {
            if (current.has(id) === isDirty) {
                return current;
            }

            const next = new Set(current);
            if (isDirty) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    }, []);

    const discardAll = () => {
        if (!canUpdate || savingAll) {
            return;
        }

        Array.from(dirtyAddonIds).forEach((id) => addonRowActions.current.get(id)?.discard());
    };

    const saveAll = () => {
        if (!canUpdate || savingAll) {
            return;
        }

        const actions = Array.from(dirtyAddonIds)
            .map((id) => addonRowActions.current.get(id))
            .filter((action): action is AddonRowActions => action !== undefined);

        if (actions.length === 0 || actions.map((action) => action.validate()).some((valid) => !valid)) {
            return;
        }

        setSavingAll(true);
        let nextActionIndex = 0;
        let successfulSaves = 0;
        const saveNext = () => {
            const action = actions[nextActionIndex++];
            if (!action) {
                setSavingAll(false);

                if (successfulSaves === actions.length) {
                    toast({
                        variant: 'success',
                        title: t('toast.success'),
                        description: t('packages.addons.updated'),
                    });
                }

                return;
            }

            action.save(saveNext, { bulkSave: true, onSuccess: () => successfulSaves++ });
        };

        saveNext();
    };

    return (
        <Card
            className={cn(
                radiusClass,
                'overflow-hidden gap-0 border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]',
            )}
        >
            <div className="flex flex-col gap-3 border-b border-border/70 bg-card/95 px-4 py-9 backdrop-blur sm:flex-row sm:items-end sm:justify-between sm:px-5">
                <FormField
                    label={t('packages.cg_net_catalog.search_label')}
                    htmlFor="addon-search"
                    className="sm:w-64"
                    labelClassName="text-[13px]"
                    reserveMessageSpace={false}
                >
                    <SearchInput
                        id="addon-search"
                        value={addonSearch}
                        onChange={setAddonSearch}
                        placeholder={t('packages.addons.search_placeholder')}
                        ariaLabel={t('packages.addons.search_placeholder')}
                        size="sm"
                    />
                </FormField>
                <div className="flex items-center gap-2 self-end">
                    {canUpdate && dirtyAddonIds.size > 0 ? (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="border-danger bg-danger/10 text-danger hover:bg-danger/20 hover:text-danger"
                                disabled={savingAll}
                                onClick={discardAll}
                            >
                                <XIcon className="size-3.5" />
                                {t('packages.cg_net_catalog.discard_all')}
                            </Button>
                            <Button type="button" size="sm" disabled={savingAll} onClick={saveAll}>
                                {savingAll ? (
                                    <LoaderCircleIcon className="size-3.5 animate-spin" />
                                ) : (
                                    <SaveIcon className="size-3.5" />
                                )}
                                {t(savingAll ? 'packages.cg_net_catalog.saving' : 'packages.cg_net_catalog.save_all')}
                            </Button>
                        </>
                    ) : null}
                    {canCreate && !creatingAddon ? (
                        <ToolbarIconButton
                            label={t('packages.addons.create')}
                            icon={PlusIcon}
                            prominent
                            disabled={savingAll}
                            onClick={() => setCreatingAddon(true)}
                        />
                    ) : null}
                </div>
            </div>
            <div className="px-4 pb-3 sm:px-5">
                <Table>
                    <TableHeader className="bg-transparent">
                        <TableRow className="border-b border-border hover:bg-transparent">
                            <CatalogTableHead
                                label={t('common.no')}
                                className="w-px text-center"
                                labelClassName="justify-center"
                            />
                            <CatalogTableHead
                                label={t('packages.addons.title')}
                                className="w-[240px] min-w-[180px] max-w-[300px]"
                            />
                            <CatalogTableHead
                                label={t('packages.cg_net_catalog.product_name_en')}
                                className="w-[240px] min-w-[180px] max-w-[300px]"
                            />
                            <CatalogTableHead
                                label={t('packages.cg_net_catalog.product_name_my')}
                                className="w-[240px] min-w-[180px] max-w-[300px]"
                            />
                            <CatalogTableHead
                                label={t('packages.cg_net_catalog.product_name_zh')}
                                className="w-[240px] min-w-[180px] max-w-[300px]"
                            />
                            <CatalogTableHead
                                label={t('packages.price')}
                                className="w-[240px] min-w-[180px] max-w-[300px]"
                            />
                            {canUpdate || canCreate || canDelete ? (
                                <CatalogTableHead
                                    label={t('common.actions')}
                                    className="w-20 min-w-20 text-center"
                                    labelClassName="justify-center"
                                />
                            ) : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody className="[&_td:first-child]:pl-3.5 [&_td:last-child]:pr-3.5">
                        {creatingAddon ? (
                            <AddonEditorRow
                                addon={null}
                                index={0}
                                locale={locale}
                                canUpdate={false}
                                canDelete={false}
                                isCreating
                                savingAll={savingAll}
                                onCancelCreate={() => setCreatingAddon(false)}
                            />
                        ) : null}
                        {filteredAddons.map((addon, index) => (
                            <AddonEditorRow
                                key={addon.id}
                                addon={addon}
                                index={index + (creatingAddon ? 1 : 0)}
                                locale={locale}
                                canUpdate={canUpdate}
                                canDelete={canDelete}
                                savingAll={savingAll}
                                onRowStateChange={updateAddonRowState}
                                onDelete={() => setAddonToDelete(addon)}
                            />
                        ))}
                    </TableBody>
                </Table>
                {filteredAddons.length === 0 && !creatingAddon ? (
                    <div className="px-4 py-12 text-center text-sm text-muted-foreground">
                        {t('packages.addons.search_placeholder')}
                    </div>
                ) : null}
            </div>
            <ConfirmDialog
                open={addonToDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deletingAddon) {
                        setAddonToDelete(null);
                    }
                }}
                title={t('packages.addons.delete_title')}
                description={t('packages.addons.delete_description')}
                destructive
                confirmLabel={t('common.delete')}
                processing={deletingAddon}
                onConfirm={() => {
                    if (!addonToDelete || deletingAddon) {
                        return;
                    }

                    setDeletingAddon(true);
                    router.delete(`/addons/${addonToDelete.id}?return_to=cg-net-products`, {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeletingAddon(false);
                            setAddonToDelete(null);
                        },
                    });
                }}
            />
        </Card>
    );
}

type AddonFormData = {
    name_en: string;
    name_my: string;
    name_zh: string;
    price: number | string;
};

type AddonRowActions = {
    validate: () => boolean;
    save: (onFinish?: () => void, options?: { bulkSave?: boolean; onSuccess?: () => void }) => void;
    discard: () => void;
};

function AddonEditorRow({
    addon,
    index,
    locale,
    canUpdate,
    canDelete,
    savingAll,
    isCreating = false,
    onCancelCreate,
    onDelete,
    onRowStateChange,
}: {
    addon: Addon | null;
    index: number;
    locale: string;
    canUpdate: boolean;
    canDelete: boolean;
    savingAll: boolean;
    isCreating?: boolean;
    onCancelCreate?: () => void;
    onDelete?: () => void;
    onRowStateChange?: (id: number, isDirty: boolean, actions: AddonRowActions | null) => void;
}) {
    const { t } = useTranslation();
    const form = useForm<AddonFormData>({
        name_en: addon?.name_en ?? '',
        name_my: addon?.name_my ?? '',
        name_zh: addon?.name_zh ?? '',
        price: addon?.price ?? 0,
    });
    const [touchedNames, setTouchedNames] = useState<Record<(typeof addonNameFields)[number], boolean>>({
        name_en: false,
        name_my: false,
        name_zh: false,
    });
    const [touchedPrice, setTouchedPrice] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const [isEditing, setIsEditing] = useState(isCreating);
    const isEditable = isCreating || (canUpdate && isEditing);
    const hasChanges = isCreating || form.isDirty;
    const displayName = addon
        ? locale === 'my'
            ? addon.name_my
            : locale === 'zh'
              ? addon.name_zh
              : addon.name_en
        : '';

    const cancel = () => {
        if (isCreating) {
            onCancelCreate?.();
            return;
        }

        form.reset();
        form.clearErrors();
        setTouchedNames({ name_en: false, name_my: false, name_zh: false });
        setTouchedPrice(false);
        setSubmitted(false);
        setIsEditing(false);
    };

    const getNameError = (field: (typeof addonNameFields)[number]) => {
        const error = getAddonNameError(field, form.data[field], form.errors[field], submitted || touchedNames[field]);

        return error?.startsWith('packages.validation.') ? t(error) : error;
    };

    const getPriceError = () => {
        const error = getAddonPriceError(form.data.price, form.errors.price, submitted || touchedPrice);

        return error?.startsWith('packages.validation.') ? t(error) : error;
    };

    const validate = () => {
        setSubmitted(true);
        let hasNameErrors = false;

        addonNameFields.forEach((field) => {
            const error = validateAddonName(field, form.data[field]);

            if (error) {
                form.setError(field, error);
                hasNameErrors = true;
            } else {
                form.clearErrors(field);
            }
        });

        setTouchedPrice(true);
        const priceError = validateAddonPrice(form.data.price);

        if (priceError) {
            form.setError('price', priceError);
        } else {
            form.clearErrors('price');
        }

        return !hasNameErrors && !priceError;
    };

    const save = (
        onFinish?: () => void,
        { bulkSave = false, onSuccess }: { bulkSave?: boolean; onSuccess?: () => void } = {},
    ) => {
        if (!validate()) {
            onFinish?.();
            return;
        }

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (isCreating) {
                    onCancelCreate?.();
                } else {
                    form.setDefaults();
                    setIsEditing(false);
                }
                onSuccess?.();
            },
            onFinish,
        };
        const returnQuery = `?return_to=cg-net-products${bulkSave ? '&bulk_save=1' : ''}`;

        if (isCreating) {
            form.post(`/addons${returnQuery}`, options);
        } else if (addon) {
            form.put(`/addons/${addon.id}${returnQuery}`, options);
        }
    };

    const rowActions = useRef<AddonRowActions>({ validate, save, discard: cancel });
    rowActions.current = { validate, save, discard: cancel };

    useEffect(() => {
        if (!addon || isCreating) {
            return;
        }

        onRowStateChange?.(addon.id, form.isDirty, rowActions.current);
    }, [addon?.id, form.data, form.isDirty, isCreating, onRowStateChange]);

    useEffect(() => {
        if (!addon || isCreating) {
            return;
        }

        return () => onRowStateChange?.(addon.id, false, null);
    }, [addon?.id, isCreating, onRowStateChange]);

    const nameCell = (field: 'name_en' | 'name_my' | 'name_zh') => {
        const value = form.data[field];
        const error = isEditable ? getNameError(field) : undefined;
        const errorId = `addon-${addon?.id ?? 'new'}-${field}-error`;
        const input = (
            <Input
                value={value}
                aria-label={t(`packages.cg_net_catalog.${field}`)}
                aria-describedby={error ? errorId : undefined}
                maxLength={255}
                disabled={form.processing || savingAll}
                aria-invalid={Boolean(error)}
                className="h-8"
                onChange={(event) => {
                    const nextValue = event.target.value;
                    form.setData(field, nextValue);
                    setTouchedNames((current) => ({ ...current, [field]: true }));

                    const validationError = validateAddonName(field, nextValue);

                    if (validationError) {
                        form.setError(field, validationError);
                    } else {
                        form.clearErrors(field);
                    }
                }}
                onBlur={(event) => {
                    const nextValue = event.currentTarget.value.trim();
                    form.setData(field, nextValue);
                    setTouchedNames((current) => ({ ...current, [field]: true }));

                    const validationError = validateAddonName(field, nextValue);

                    if (validationError) {
                        form.setError(field, validationError);
                    } else {
                        form.clearErrors(field);
                    }
                }}
            />
        );

        return (
            <TableCell key={field} className="w-[240px] min-w-[180px] max-w-[300px]">
                {isEditable ? (
                    <div className="grid grid-rows-[2rem_1.5rem]">
                        {input}
                        <p
                            id={errorId}
                            role={error ? 'alert' : undefined}
                            aria-hidden={!error}
                            className="overflow-hidden break-words text-xs leading-6 text-danger"
                        >
                            {error ?? ''}
                        </p>
                    </div>
                ) : (
                    <span className="block min-w-0 max-w-full whitespace-normal break-words">{value || '—'}</span>
                )}
            </TableCell>
        );
    };

    const priceError = isEditable ? getPriceError() : undefined;
    const priceErrorId = `addon-${addon?.id ?? 'new'}-price-error`;

    return (
        <TableRow className="border-border/70">
            <TableCell className={cn('text-center text-sm text-muted-foreground', isEditable && 'align-top')}>
                {index + 1}
            </TableCell>
            <TableCell className={cn('font-medium', isEditable && 'align-top')}>
                <span className="block min-w-0 max-w-full whitespace-normal break-words">
                    {displayName || (isCreating ? t('packages.addons.create') : '—')}
                </span>
            </TableCell>
            {nameCell('name_en')}
            {nameCell('name_my')}
            {nameCell('name_zh')}
            <TableCell>
                {isEditable ? (
                    <div className="grid grid-rows-[2rem_1.5rem]">
                        <Input
                            type="number"
                            min="0"
                            value={String(form.data.price)}
                            aria-label={t('packages.price')}
                            aria-describedby={priceError ? priceErrorId : undefined}
                            aria-invalid={Boolean(priceError)}
                            disabled={form.processing || savingAll}
                            className="h-8 min-w-24"
                            onChange={(event) => {
                                const nextValue = event.target.value;
                                form.setData('price', nextValue);
                                setTouchedPrice(true);

                                const validationError = validateAddonPrice(nextValue);

                                if (validationError) {
                                    form.setError('price', validationError);
                                } else {
                                    form.clearErrors('price');
                                }
                            }}
                        />
                        <p
                            id={priceErrorId}
                            role={priceError ? 'alert' : undefined}
                            aria-hidden={!priceError}
                            className="overflow-hidden break-words text-xs leading-6 text-danger"
                        >
                            {priceError ?? ''}
                        </p>
                    </div>
                ) : (
                    `${addon?.price ?? 0} Points`
                )}
            </TableCell>
            {canUpdate || canDelete || isCreating ? (
                <TableCell className={cn('text-center', isEditable && 'align-top')}>
                    <div className="flex items-center justify-center gap-1">
                        {canUpdate || isCreating ? (
                            hasChanges ? (
                                <>
                                    <TableActionButton
                                        label={t('common.cancel')}
                                        icon={XIcon}
                                        tone="danger"
                                        size="sm"
                                        disabled={form.processing || savingAll}
                                        onClick={cancel}
                                    />
                                    <TableActionButton
                                        label={t(
                                            form.processing
                                                ? 'packages.cg_net_catalog.saving'
                                                : 'packages.cg_net_catalog.save',
                                        )}
                                        icon={form.processing ? LoaderCircleIcon : SaveIcon}
                                        tone="primary"
                                        size="sm"
                                        disabled={form.processing || savingAll}
                                        onClick={() => save()}
                                    />
                                </>
                            ) : isEditing ? (
                                <TableActionButton
                                    label={t('common.cancel')}
                                    icon={XIcon}
                                    tone="danger"
                                    size="sm"
                                    disabled={savingAll}
                                    onClick={cancel}
                                />
                            ) : (
                                <TableActionButton
                                    label={t('common.edit')}
                                    icon={SquarePenIcon}
                                    tone="edit"
                                    size="sm"
                                    disabled={savingAll}
                                    onClick={() => setIsEditing(true)}
                                />
                            )
                        ) : null}
                        {canDelete && addon && !isEditing ? (
                            <TableActionButton
                                label={t('common.delete')}
                                icon={Trash2Icon}
                                tone="danger"
                                size="sm"
                                disabled={form.processing || savingAll}
                                onClick={onDelete}
                            />
                        ) : null}
                    </div>
                </TableCell>
            ) : null}
        </TableRow>
    );
}

function LinesCatalog({
    products,
    allProducts,
    radiusClass,
    type,
    typeOptions,
    onTypeChange,
    canUpdate,
    dirtyRowCount,
    savingAll,
    onSaveAll,
    onDiscardAll,
    onRowStateChange,
}: {
    products: Product[];
    allProducts: Product[];
    radiusClass: string;
    type: ProductType | 'all';
    typeOptions: { value: ProductType | 'all'; label: string }[];
    onTypeChange: (value: string) => void;
    canUpdate: boolean;
    dirtyRowCount: number;
    savingAll: boolean;
    onSaveAll: () => void;
    onDiscardAll: () => void;
    onRowStateChange: ProductRowStateChange;
}) {
    const { t, locale } = useTranslation();
    const [networkSearch, setNetworkSearch] = useState('');
    const normalizedNetworkSearch = networkSearch.trim().toLowerCase();
    const linesByName = new Map<string, Product[]>();
    const allProductsByName = new Map<string, Product[]>();

    allProducts.forEach((product) => {
        const line = product.product_line.trim();

        if (!line) {
            return;
        }

        const lineProducts = allProductsByName.get(line) ?? [];
        lineProducts.push(product);
        allProductsByName.set(line, lineProducts);
    });

    const countLinesForType = (productType: ProductType | 'all') =>
        Array.from(allProductsByName.entries()).filter(([line, lineProducts]) => {
            const matchingTypeProducts = lineProducts.filter(
                (product) => productType === 'all' || product.type === productType,
            );

            return (
                matchingTypeProducts.length > 0 &&
                (!normalizedNetworkSearch ||
                    [
                        line,
                        ...matchingTypeProducts.flatMap((product) => [
                            product.product_line_en,
                            product.product_line_zh,
                            product.product_line_my,
                        ]),
                    ].some((value) => value?.toLowerCase().includes(normalizedNetworkSearch)))
            );
        }).length;
    const filteredTypeOptions = typeOptions.map((option) => ({
        ...option,
        count: countLinesForType(option.value),
    }));

    products.forEach((product) => {
        const line = product.product_line.trim();

        if (!line) {
            return;
        }

        const lineProducts = linesByName.get(line) ?? [];
        lineProducts.push(product);
        linesByName.set(line, lineProducts);
    });

    const lineGroups = Array.from(linesByName.entries())
        .filter(
            ([line, lineProducts]) =>
                !normalizedNetworkSearch ||
                [
                    line,
                    ...lineProducts.flatMap((product) => [
                        product.product_line_en,
                        product.product_line_zh,
                        product.product_line_my,
                    ]),
                ].some((value) => value?.toLowerCase().includes(normalizedNetworkSearch)),
        )
        .sort(([left], [right]) => left.localeCompare(right));

    return (
        <Card
            className={cn(
                radiusClass,
                'overflow-hidden gap-0 border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]',
            )}
        >
            <div className="flex flex-col gap-3 border-b border-border/70 bg-card/95 px-4 py-3.5 backdrop-blur sm:px-5 lg:flex-row lg:items-start lg:justify-between">
                <div
                    className={cn(
                        'flex w-full min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap lg:flex-1',
                        toolbarFiltersWrapperClass,
                    )}
                >
                    <FormField
                        label={t('packages.cg_net_catalog.search_label')}
                        htmlFor="network-search"
                        className="w-full shrink-0 sm:w-60"
                        labelClassName="text-[13px]"
                    >
                        <SearchInput
                            id="network-search"
                            value={networkSearch}
                            onChange={setNetworkSearch}
                            placeholder={t('packages.cg_net_catalog.network_search_placeholder')}
                            ariaLabel={t('packages.cg_net_catalog.network_search_placeholder')}
                            size="sm"
                        />
                    </FormField>
                    <div className="group/field mt-1 flex w-full min-w-0 flex-col sm:w-auto sm:max-w-full">
                        <span
                            id="line-type-filter-label"
                            className={cn(
                                formLabelClass,
                                'block text-[13px] font-medium',
                                locale === 'my' ? 'leading-[1.5]' : 'leading-none',
                            )}
                        >
                            {t('packages.cg_net_catalog.type_label')}
                        </span>
                        <div className={cn('mt-3 w-full max-w-full', locale === 'my' && '-translate-y-px')}>
                            <div
                                className="flex h-auto w-full flex-wrap gap-1 rounded-[8px] bg-muted/70 p-0.5 shadow-inner"
                                role="tablist"
                                aria-labelledby="line-type-filter-label"
                            >
                                {filteredTypeOptions.map((option) => (
                                    <TypeTab
                                        key={option.value}
                                        active={type === option.value}
                                        count={option.count}
                                        onClick={() => onTypeChange(option.value)}
                                    >
                                        {option.label}
                                    </TypeTab>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
                {canUpdate && dirtyRowCount > 0 ? (
                    <div
                        className={cn(
                            'flex items-center gap-2 self-end lg:self-start',
                            locale === 'my' ? 'lg:mt-[35px]' : 'lg:mt-[27px]',
                        )}
                    >
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="border-danger bg-danger/10 text-danger hover:bg-danger/20 hover:text-danger"
                            disabled={savingAll}
                            onClick={onDiscardAll}
                        >
                            <XIcon className="size-3.5" />
                            {t('packages.cg_net_catalog.discard_all')}
                        </Button>
                        <Button type="button" size="sm" disabled={savingAll} onClick={onSaveAll}>
                            {savingAll ? (
                                <LoaderCircleIcon className="size-3.5 animate-spin" />
                            ) : (
                                <SaveIcon className="size-3.5" />
                            )}
                            {t(savingAll ? 'packages.cg_net_catalog.saving' : 'packages.cg_net_catalog.save_all')}
                        </Button>
                    </div>
                ) : null}
            </div>
            {lineGroups.length === 0 ? (
                <div className="px-4 py-12 text-center text-sm text-muted-foreground">
                    {t(
                        normalizedNetworkSearch
                            ? 'packages.cg_net_catalog.network_search_empty'
                            : 'packages.cg_net_catalog.lines_empty',
                    )}
                </div>
            ) : (
                <div className="px-4 pb-3 sm:px-5">
                    <Table>
                        <TableHeader className="bg-transparent">
                            <TableRow className="border-b border-border hover:bg-transparent">
                                <CatalogTableHead
                                    label={t('common.no')}
                                    className="w-px text-center"
                                    labelClassName="justify-center"
                                />
                                <CatalogTableHead
                                    label={t('packages.network')}
                                    className="w-[300px] min-w-[180px] max-w-[300px]"
                                />
                                <CatalogTableHead
                                    label={t('packages.cg_net_catalog.product_line_en')}
                                    className="w-[300px] min-w-[180px] max-w-[300px]"
                                />
                                <CatalogTableHead
                                    label={t('packages.cg_net_catalog.product_line_my')}
                                    className="w-[300px] min-w-[180px] max-w-[300px]"
                                />
                                <CatalogTableHead
                                    label={t('packages.cg_net_catalog.product_line_zh')}
                                    className="w-[300px] min-w-[180px] max-w-[300px]"
                                />
                                <CatalogTableHead label={t('packages.cg_net_catalog.package_count')} />
                                {canUpdate ? (
                                    <CatalogTableHead
                                        label={t('common.actions')}
                                        className="w-16 min-w-16 text-center"
                                        labelClassName="justify-center"
                                    />
                                ) : null}
                            </TableRow>
                        </TableHeader>
                        <TableBody className="[&_td:first-child]:pl-3.5 [&_td:last-child]:pr-3.5">
                            {lineGroups.map(([line, lineProducts], index) => {
                                return (
                                    <TableRow key={line}>
                                        <TableCell className="tabular-nums text-center text-muted-foreground">
                                            {index + 1}
                                        </TableCell>
                                        <TableCell className="w-[300px] min-w-[180px] max-w-[300px] whitespace-normal font-medium text-foreground">
                                            <span className="block min-w-0 max-w-full break-words">{line}</span>
                                        </TableCell>
                                        <LineCustomizationEditor
                                            line={line}
                                            products={allProductsByName.get(line) ?? lineProducts}
                                            packageCount={lineProducts.length}
                                            canUpdate={canUpdate}
                                            savingAll={savingAll}
                                            onRowStateChange={onRowStateChange}
                                        />
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>
            )}
        </Card>
    );
}

function LineCustomizationEditor({
    line,
    products,
    packageCount,
    canUpdate,
    savingAll,
    onRowStateChange,
}: {
    line: string;
    products: Product[];
    packageCount: number;
    canUpdate: boolean;
    savingAll: boolean;
    onRowStateChange: ProductRowStateChange;
}) {
    const { t, locale } = useTranslation();
    const editorId = products[0].id;
    const form = useForm({
        line,
        product_line_en: products[0].product_line_en,
        product_line_my: products[0].product_line_my,
        product_line_zh: products[0].product_line_zh,
    });
    const [isEditing, setIsEditing] = useState(false);
    const validationLocale = useRef(locale);

    useEffect(() => {
        if (validationLocale.current === locale) {
            return;
        }

        validationLocale.current = locale;
        localizedLineFields.forEach(({ field, language }) => {
            if (!form.errors[field]) {
                return;
            }

            const error = validateCgNetNetworkName(form.data[field], language, t);

            if (error) {
                form.setError(field, error);
            }
        });
    }, [locale]);

    const validate = (): boolean => {
        let isValid = true;

        localizedLineFields.forEach(({ field, language }) => {
            const error = validateCgNetNetworkName(form.data[field], language, t);

            if (error) {
                form.setError(field, error);
                isValid = false;
            } else {
                form.clearErrors(field);
            }
        });

        return isValid;
    };
    const save = () => {
        if (!validate()) {
            return;
        }

        form.put('/packages/cg-net-products/line', {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults();
                setIsEditing(false);
            },
        });
    };
    const discard = () => {
        form.reset();
        form.clearErrors();
        setIsEditing(false);
    };
    const getUpdate = (): LineBulkUpdate => ({
        kind: 'line',
        line: form.data.line,
        product_line_en: trimLocalizedName(form.data.product_line_en),
        product_line_my: trimLocalizedName(form.data.product_line_my),
        product_line_zh: trimLocalizedName(form.data.product_line_zh),
    });
    const markSaved = () => {
        form.setDefaults();
        setIsEditing(false);
    };
    const rowActions = useRef<ProductRowActions>({ getUpdate, validate, markSaved, discard });
    rowActions.current = { getUpdate, validate, markSaved, discard };

    useEffect(() => {
        onRowStateChange(editorId, form.isDirty, rowActions.current);
    }, [editorId, form.data, form.isDirty, onRowStateChange]);

    useEffect(() => () => onRowStateChange(editorId, false, null), [editorId, onRowStateChange]);

    return (
        <>
            {localizedLineFields.map(({ language, field }) => {
                const value = form.data[field];
                const label = t(`packages.cg_net_catalog.name_${language}`);
                const input = (
                    <Input
                        id={`line-${language}-${editorId}`}
                        aria-label={`${line} ${label}`}
                        value={value ?? ''}
                        maxLength={CG_NET_NETWORK_NAME_MAX_LENGTH}
                        disabled={form.processing || savingAll}
                        aria-invalid={Boolean(form.errors[field])}
                        className="h-8"
                        onChange={(event) => {
                            const nextValue = event.target.value || null;
                            form.setData(field, nextValue);
                            const error = validateCgNetNetworkName(nextValue, language, t);

                            if (error) {
                                form.setError(field, error);
                            } else {
                                form.clearErrors(field);
                            }
                        }}
                        onBlur={(event) => {
                            const nextValue = trimLocalizedName(event.currentTarget.value);
                            form.setData(field, nextValue);

                            const error = validateCgNetNetworkName(nextValue, language, t);

                            if (error) {
                                form.setError(field, error);
                            } else {
                                form.clearErrors(field);
                            }
                        }}
                    />
                );

                return (
                    <TableCell key={field} className="w-[300px] min-w-[180px] max-w-[300px] whitespace-normal">
                        {canUpdate && isEditing ? (
                            <>
                                {form.errors[field] ? (
                                    <Tooltip>
                                        <TooltipTrigger asChild>{input}</TooltipTrigger>
                                        <TooltipContent
                                            side="bottom"
                                            sideOffset={4}
                                            arrowClassName="fill-danger"
                                            className="w-[var(--radix-tooltip-trigger-width)] max-w-[var(--radix-tooltip-trigger-width)] whitespace-normal break-words bg-danger text-left text-danger-foreground"
                                        >
                                            {form.errors[field]}
                                        </TooltipContent>
                                    </Tooltip>
                                ) : (
                                    input
                                )}
                            </>
                        ) : (
                            <span className="block min-w-0 max-w-full whitespace-normal break-words">
                                {value?.trim() || '-'}
                            </span>
                        )}
                    </TableCell>
                );
            })}
            <TableCell className="tabular-nums">{packageCount}</TableCell>
            {canUpdate ? (
                <TableCell className="relative w-16 min-w-16 text-center">
                    {form.errors.line ? (
                        <p role="alert" className="mb-1 text-xs text-danger">
                            {t(form.errors.line)}
                        </p>
                    ) : null}
                    <div className="flex h-7 w-16 items-center justify-end gap-1">
                        {form.isDirty ? (
                            <>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span className="inline-flex">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-danger/12 px-0 text-danger transition-all duration-200 ease-out hover:scale-105 hover:bg-danger hover:text-danger-foreground hover:shadow-sm active:scale-95"
                                                disabled={form.processing || savingAll}
                                                aria-label={t('packages.cg_net_catalog.discard_changes')}
                                                onClick={discard}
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
                                        {t('packages.cg_net_catalog.discard')}
                                    </TooltipContent>
                                </Tooltip>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span className="inline-flex">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-primary/12 px-0 text-primary transition-all duration-200 ease-out hover:scale-105 hover:bg-primary hover:text-primary-foreground hover:shadow-sm active:scale-95"
                                                disabled={form.processing || savingAll}
                                                aria-label={t(
                                                    form.processing
                                                        ? 'packages.cg_net_catalog.saving'
                                                        : 'packages.cg_net_catalog.save',
                                                )}
                                                onClick={() => save()}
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
                            </>
                        ) : isEditing ? (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <span className="inline-flex">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="size-7 min-h-7 min-w-7 rounded-[6px] bg-danger/12 px-0 text-danger transition-colors hover:bg-danger hover:text-danger-foreground"
                                            disabled={form.processing || savingAll}
                                            aria-label={t('common.cancel')}
                                            onClick={() => setIsEditing(false)}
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
                                    {t('common.cancel')}
                                </TooltipContent>
                            </Tooltip>
                        ) : (
                            <TableActionButton
                                label={t('common.edit')}
                                icon={SquarePenIcon}
                                tone="edit"
                                size="sm"
                                disabled={savingAll}
                                onClick={() => setIsEditing(true)}
                            />
                        )}
                    </div>
                </TableCell>
            ) : null}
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

function CatalogProductRow({
    product,
    canUpdate,
    savingAll,
    onRowStateChange,
}: {
    product: Product;
    canUpdate: boolean;
    savingAll: boolean;
    onRowStateChange: ProductRowStateChange;
}) {
    const { t, locale } = useTranslation();
    const [nameDialogOpen, setNameDialogOpen] = useState(false);
    const form = useForm({
        is_active: product.is_active,
        is_special: product.is_special,
        product_name_en: product.product_name_en,
        product_name_my: product.product_name_my,
        product_name_zh: product.product_name_zh,
        sort_order: product.sort_order,
        display_color: product.display_color ?? defaultDisplayColor,
    });
    const validationLocale = useRef(locale);

    useEffect(() => {
        if (validationLocale.current === locale) {
            return;
        }

        validationLocale.current = locale;
        localizedNameFields.forEach(({ field, language }) => {
            if (!form.errors[field]) {
                return;
            }

            const error = validateCgNetPackageName(form.data[field], language, t);

            if (error) {
                form.setError(field, error);
            }
        });
    }, [locale]);
    const customName =
        locale === 'my'
            ? form.data.product_name_my
            : locale === 'zh'
              ? form.data.product_name_zh
              : form.data.product_name_en;
    const localizedLine =
        locale === 'my' ? product.product_line_my : locale === 'zh' ? product.product_line_zh : product.product_line_en;

    const getUpdate = (): ProductBulkUpdate => ({
        kind: 'product',
        id: product.id,
        is_active: form.data.is_active,
        is_special: form.data.is_special,
        product_name_en: trimLocalizedName(form.data.product_name_en),
        product_name_my: trimLocalizedName(form.data.product_name_my),
        product_name_zh: trimLocalizedName(form.data.product_name_zh),
        sort_order: form.data.sort_order,
        display_color: form.data.display_color,
    });
    const validate = (): boolean => {
        let isValid = true;

        localizedNameFields.forEach(({ field, language }) => {
            const error = validateCgNetPackageName(form.data[field], language, t);

            if (error) {
                form.setError(field, error);
                isValid = false;
            } else {
                form.clearErrors(field);
            }
        });

        if (!isValid) {
            setNameDialogOpen(true);
        }

        return isValid;
    };
    const save = () => {
        if (!validate()) {
            return;
        }

        form.put(`/packages/cg-net-products/${product.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults();
                setNameDialogOpen(false);
            },
        });
    };
    const discard = () => {
        form.reset();
        form.clearErrors();
    };
    const markSaved = () => {
        form.setDefaults();
        setNameDialogOpen(false);
    };
    const rowActions = useRef<ProductRowActions>({ getUpdate, validate, markSaved, discard });
    rowActions.current = { getUpdate, validate, markSaved, discard };

    useEffect(() => {
        onRowStateChange(product.id, form.isDirty, rowActions.current);
    }, [form.data, form.isDirty, onRowStateChange, product.id]);

    useEffect(() => () => onRowStateChange(product.id, false, null), [onRowStateChange, product.id]);

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <TableRow className={!product.is_available ? 'bg-warning/20 hover:bg-warning/25' : undefined}>
                    <TableCell>{product.product_id}</TableCell>
                    <TableCell className="w-[240px] min-w-[220px] max-w-[240px] whitespace-normal">
                        <div className="flex min-w-0 items-start gap-1.5 font-medium text-foreground">
                            <span className="min-w-0 break-words">{product.product_name}</span>
                            {canUpdate ? (
                                <DropdownMenu open={nameDialogOpen} onOpenChange={setNameDialogOpen} modal={false}>
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <DropdownMenuTrigger asChild>
                                                <button
                                                    type="button"
                                                    aria-label={`${t('common.edit')} ${product.product_name}`}
                                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-[5px] text-primary transition-colors hover:bg-primary/10 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                >
                                                    <PencilIcon aria-hidden="true" className="size-3.5" />
                                                </button>
                                            </DropdownMenuTrigger>
                                        </TooltipTrigger>
                                        <TooltipContent
                                            side="top"
                                            sideOffset={6}
                                            className="rounded-[4px] px-1.5 py-0.5 text-[10px]"
                                        >
                                            {t('common.edit')}
                                        </TooltipContent>
                                    </Tooltip>
                                    <DropdownMenuContent
                                        side="right"
                                        align="start"
                                        sideOffset={8}
                                        className="w-[320px] min-w-0 space-y-3 border-border bg-card p-4 text-card-foreground shadow-lg"
                                    >
                                        <div className="border-b border-border/70 pb-2 text-sm font-bold text-foreground">
                                            {product.product_name}
                                        </div>
                                        {localizedNameFields.map(({ language, field }) => (
                                            <div key={field} className="space-y-1.5">
                                                <label
                                                    htmlFor={`localized-${field}-${product.id}`}
                                                    className="text-xs font-medium text-foreground"
                                                >
                                                    {t(`packages.cg_net_catalog.product_name_${language}`)}
                                                </label>
                                                <Input
                                                    id={`localized-${field}-${product.id}`}
                                                    placeholder={t(`packages.name_${language}_placeholder`)}
                                                    value={form.data[field] ?? ''}
                                                    maxLength={CG_NET_PACKAGE_NAME_MAX_LENGTH}
                                                    disabled={form.processing || savingAll}
                                                    aria-invalid={Boolean(form.errors[field])}
                                                    className="h-9"
                                                    onChange={(event) => {
                                                        const nextValue = event.target.value || null;
                                                        form.setData(field, nextValue);
                                                        const error = validateCgNetPackageName(nextValue, language, t);

                                                        if (error) {
                                                            form.setError(field, error);
                                                        } else {
                                                            form.clearErrors(field);
                                                        }
                                                    }}
                                                    onBlur={(event) => {
                                                        const nextValue = trimLocalizedName(event.currentTarget.value);
                                                        form.setData(field, nextValue);

                                                        const error = validateCgNetPackageName(nextValue, language, t);

                                                        if (error) {
                                                            form.setError(field, error);
                                                        } else {
                                                            form.clearErrors(field);
                                                        }
                                                    }}
                                                />
                                                {form.errors[field] ? (
                                                    <p role="alert" className="text-xs text-danger">
                                                        {form.errors[field]}
                                                    </p>
                                                ) : null}
                                            </div>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ) : null}
                        </div>
                        <div className="mt-1 break-words text-[11px] text-muted-foreground">
                            {customName?.trim() || '-'}
                        </div>
                    </TableCell>
                    <TableCell className="w-[200px] min-w-[180px] max-w-[200px] whitespace-normal">
                        <div className="break-words font-medium text-foreground">{product.product_line || '—'}</div>
                        <div className="mt-1 break-words text-[11px] text-muted-foreground">
                            {localizedLine?.trim() || '-'}
                        </div>
                    </TableCell>
                    <TableCell>{product.product_speed || '—'}</TableCell>
                    <TableCell>{product.total_data || '—'}</TableCell>
                    <TableCell>
                        {product.month_cycle} {product.month_cycle_unit}
                    </TableCell>
                    <TableCell>
                        <div className="flex flex-col items-start gap-1.5">
                            <Badge variant="outline" className={productTypeBadgeClass[product.type]}>
                                {t(productTypeTranslationKey(product.type))}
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
                            max={MAX_CG_NET_DISPLAY_ORDER}
                            step={1}
                            aria-label={`${t('packages.cg_net_catalog.order')} ${product.product_name}`}
                            value={form.data.sort_order}
                            disabled={!canUpdate || form.processing || savingAll}
                            className="h-9 w-20"
                            onChange={(event) => {
                                const enteredValue = Number(event.target.value);
                                const sortOrder = Number.isFinite(enteredValue)
                                    ? Math.min(enteredValue, MAX_CG_NET_DISPLAY_ORDER)
                                    : 0;
                                form.setData('sort_order', sortOrder);
                            }}
                        />
                    </TableCell>
                    <TableCell>
                        <ColorPicker
                            ariaLabel={`${t('packages.cg_net_catalog.color')} ${product.product_name}`}
                            value={form.data.display_color}
                            disabled={!canUpdate || form.processing || savingAll}
                            onChange={(color) => form.setData('display_color', color)}
                            onClear={() => form.setData('display_color', defaultDisplayColor)}
                            clearLabel={t('common.reset')}
                        />
                    </TableCell>
                    <TableCell>
                        <div className="w-28">
                            <button
                                type="button"
                                aria-label={`${t('packages.cg_net_catalog.visibility')} ${product.product_name}`}
                                aria-pressed={form.data.is_active}
                                disabled={!canUpdate || form.processing || savingAll}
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
                            disabled={!canUpdate || form.processing || savingAll}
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
                        <TableCell className="relative w-16 min-w-16 text-center">
                            <div className="flex h-7 w-16 items-center justify-end gap-1">
                                {form.isDirty ? (
                                    <>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <span className="inline-flex">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-danger/12 px-0 text-danger transition-all duration-200 ease-out hover:scale-105 hover:bg-danger hover:text-danger-foreground hover:shadow-sm active:scale-95"
                                                        disabled={form.processing || savingAll}
                                                        aria-label={t('packages.cg_net_catalog.discard_changes')}
                                                        onClick={discard}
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
                                                {t('packages.cg_net_catalog.discard')}
                                            </TooltipContent>
                                        </Tooltip>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <span className="inline-flex">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 min-h-7 min-w-7 gap-0.5 rounded-[6px] bg-primary/12 px-0 text-primary transition-all duration-200 ease-out hover:scale-105 hover:bg-primary hover:text-primary-foreground hover:shadow-sm active:scale-95"
                                                        disabled={form.processing || savingAll}
                                                        aria-label={t(
                                                            form.processing
                                                                ? 'packages.cg_net_catalog.saving'
                                                                : 'packages.cg_net_catalog.save',
                                                        )}
                                                        onClick={() => save()}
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
                                    </>
                                ) : null}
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
