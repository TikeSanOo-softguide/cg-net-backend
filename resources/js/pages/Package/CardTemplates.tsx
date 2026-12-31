import { useEffect, useMemo, useState, type ComponentProps, type ReactNode } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ChevronLeftIcon,
    ChevronRightIcon,
    LayersIcon,
    ImageIcon,
    LayoutGridIcon,
    MegaphoneIcon,
    MinusIcon,
    PercentIcon,
    PaletteIcon,
    PanelTopIcon,
    PlusIcon,
    RectangleHorizontalIcon,
    SaveIcon,
    SparklesIcon,
    Trash2Icon,
    TypeIcon,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import {
    PackageCardMobilePreview,
    type PackageCardDesign,
    type PackagePreviewCatalogs,
} from '@/components/package/PackageCardMobilePreview';
import { PackageImageLibrary } from '@/components/package/PackageImageLibrary';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ColorPicker } from '@/components/ui/color-picker';
import { FormField as AdminFormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { SquareImageUpload } from '@/components/ui/square-image-upload';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { cn } from '@/lib/utils';

type PreviewLocale = 'en' | 'my' | 'zh';

type ImagePackageCardDesign = Pick<PackageCardDesign, 'tabs'> & {
    layout: Pick<
        PackageCardDesign['layout'],
        'radius' | 'columns' | 'cardWidth' | 'cardHeight' | 'showPageBackground' | 'pageBackgroundUrl'
    > & { variant: 'highlight' };
    cardImages?: PackageCardDesign['cardImages'];
};

type Template = {
    id: number;
    key: string;
    name: string;
    is_active: boolean;
    is_default: boolean;
    design: PackageCardDesign | ImagePackageCardDesign;
};

type FontLimits = Record<keyof PackageCardDesign['fonts'], { min: number; max: number }>;

type LayoutLimits = {
    cardWidth: { min: number; max: number };
    cardHeight: { min: number; max: number };
    oneColumnCardHeight: { min: number; max: number };
};

type Props = {
    templates: Template[];
    fontLimits: FontLimits;
    layoutLimits: LayoutLimits;
    variants: Array<PackageCardDesign['layout']['variant']>;
    defaults: { classic: PackageCardDesign; highlight: ImagePackageCardDesign };
    catalogs: PackagePreviewCatalogs;
};

type FormData = {
    name: string;
    key: string;
    is_active: boolean;
    is_default: boolean;
    design: PackageCardDesign;
    page_background: File | null;
    remove_page_background: boolean;
    card_images: Record<string, File>;
    remove_card_images: string[];
};

const colorGroups: Array<{
    key: 'card' | 'text';
    fields: Array<keyof PackageCardDesign['colors']>;
}> = [
    { key: 'card', fields: ['background', 'accent'] },
    { key: 'text', fields: ['title', 'price', 'period', 'badge', 'feature', 'buy'] },
];

const BORDER_STYLES: Array<PackageCardDesign['layout']['borderStyle']> = ['solid', 'dashed', 'dotted'];

const BUY_NOW_STYLES: Array<PackageCardDesign['layout']['buyNowStyle']> = ['text', 'button'];

const BUY_BUTTON_SIZES: Array<PackageCardDesign['layout']['buyButtonSize']> = ['sm', 'md', 'lg'];

const primaryFontFields: Array<keyof PackageCardDesign['fonts']> = [
    'title',
    'price',
    'period',
    'badgeValue',
    'badgeUnit',
];

const extraFontFields: Array<keyof PackageCardDesign['fonts']> = ['feature', 'buy'];

const MAX_FEATURES = 6;

const MAX_TABS = 6;

const PROMO_CATALOGS = [
    { key: 'cgNet', label: 'CG-NET' },
    { key: 'ftth', label: 'FTTH' },
    { key: 'cg', label: 'CG Router' },
] as const;

type TabCatalogKey = PackageCardDesign['tabs']['items'][number]['catalog'];

const TAB_DEFAULT_LABELS: Record<TabCatalogKey, string> = {
    cgNet: 'CG-NET',
    ftth: 'FTTH',
    cg: 'CG Router',
};

const COMPACT_FONTS: PackageCardDesign['fonts'] = {
    title: 12,
    price: 36,
    period: 13,
    badgeValue: 22,
    badgeUnit: 12,
    feature: 12,
    buy: 10,
    promo: 11,
};

const WIDE_FONTS: PackageCardDesign['fonts'] = {
    title: 12,
    price: 24,
    period: 12,
    badgeValue: 28,
    badgeUnit: 14,
    feature: 14,
    buy: 10,
    promo: 11,
};

const PREVIOUS_WIDE_FONTS: PackageCardDesign['fonts'] = {
    title: 16,
    price: 46,
    period: 16,
    badgeValue: 28,
    badgeUnit: 14,
    feature: 14,
    buy: 12,
    promo: 12,
};

function sameFonts(left: PackageCardDesign['fonts'], right: PackageCardDesign['fonts']): boolean {
    return (Object.keys(COMPACT_FONTS) as Array<keyof PackageCardDesign['fonts']>).every(
        (key) => left[key] === right[key],
    );
}

function cloneDesign<T extends PackageCardDesign | ImagePackageCardDesign>(design: T): T {
    return JSON.parse(JSON.stringify(design)) as T;
}

function editableDesign(design: Template['design'], classicDefaults: PackageCardDesign): PackageCardDesign {
    return cloneDesign({
        ...classicDefaults,
        ...design,
        layout: { ...classicDefaults.layout, ...design.layout },
        cardImages: design.cardImages ?? {},
    });
}

function imageDesignForSave(design: PackageCardDesign): ImagePackageCardDesign {
    const { radius, columns, cardWidth, cardHeight, showPageBackground, pageBackgroundUrl } = design.layout;

    return {
        layout: { variant: 'highlight', radius, columns, cardWidth, cardHeight, showPageBackground, pageBackgroundUrl },
        tabs: design.tabs,
    };
}

function emptyFeature(): PackageCardDesign['features'][number] {
    return { en: '', my: '', zh: '' };
}

function formFromTemplate(template: Template, classicDefaults: PackageCardDesign): FormData {
    return {
        name: template.name,
        key: template.key,
        is_active: template.is_active,
        is_default: template.is_default,
        design: editableDesign(template.design, classicDefaults),
        page_background: null,
        remove_page_background: false,
        card_images: {},
        remove_card_images: [],
    };
}

function hasFormError(errors: Record<string, string>, prefixes: string[]): boolean {
    return Object.keys(errors).some((key) =>
        prefixes.some((prefix) => key === prefix || key.startsWith(`${prefix}.`) || key.startsWith(prefix)),
    );
}

function clampNumber(value: number, min: number, max: number): number {
    if (!Number.isFinite(value)) {
        return min;
    }

    return Math.min(max, Math.max(min, value));
}

const compactControlClass = 'h-8 min-h-8 py-0 text-[12px]';
const compactButtonClass = 'h-8 gap-1 px-2.5 text-[12px]';
const fieldGridClass = 'grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3';

function FormField({ className, labelClassName, ...props }: ComponentProps<typeof AdminFormField>) {
    return (
        <AdminFormField
            {...props}
            reserveMessageSpace={false}
            className={cn('[&>div:first-of-type]:mt-1.5', className)}
            labelClassName={cn('!text-[11px] font-medium leading-4 text-muted-foreground', labelClassName)}
        />
    );
}

function StepPanel({ children }: { children: ReactNode }) {
    return <div className="space-y-3 rounded-[12px] border border-border/70 bg-[#FCFCFD] p-3">{children}</div>;
}

function SubSection({
    title,
    hint,
    actions,
    children,
}: {
    title: ReactNode;
    hint?: ReactNode;
    actions?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <section className="space-y-2.5">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-[12px] font-semibold text-foreground">{title}</h2>
                    {hint ? <p className="mt-0.5 text-[11px] leading-4 text-muted-foreground">{hint}</p> : null}
                </div>
                {actions}
            </div>
            {children}
        </section>
    );
}

function HiddenHint({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-[8px] border border-dashed border-border/80 bg-white px-2.5 py-2 text-[11px] leading-4 text-muted-foreground">
            {children}
        </p>
    );
}

function EmptyHint({ children }: { children: ReactNode }) {
    return (
        <div className="rounded-[10px] border border-dashed border-border bg-white px-3 py-4 text-center text-[12px] text-muted-foreground">
            {children}
        </div>
    );
}

const STEP_DEFINITIONS = [
    {
        id: 'template',
        icon: LayersIcon,
        tone: 'bg-sky-50 text-sky-700',
        prefixes: ['name', 'key', 'is_active', 'is_default', 'design.layout.variant'],
        titleKey: 'section_class_design',
        hintKey: 'section_class_design_hint',
    },
    {
        id: 'layout',
        icon: LayoutGridIcon,
        tone: 'bg-indigo-50 text-indigo-700',
        prefixes: [
            'design.layout.columns',
            'design.layout.cardWidth',
            'design.layout.cardHeight',
            'design.layout.radius',
            'design.layout.showPageBackground',
            'design.layout.pageBackgroundUrl',
            'page_background',
        ],
        titleKey: 'card_layout',
        hintKey: 'section_layout_hint',
    },
    {
        id: 'package_image',
        icon: ImageIcon,
        tone: 'bg-teal-50 text-teal-700',
        prefixes: ['design.cardImages', 'card_images', 'remove_card_images'],
        titleKey: 'package_image',
        hintKey: 'package_image_hint',
    },
    {
        id: 'tabs',
        icon: PanelTopIcon,
        tone: 'bg-violet-50 text-violet-700',
        prefixes: ['design.tabs'],
        titleKey: 'category_tabs',
        hintKey: 'category_tabs_hint',
    },
    {
        id: 'appearance',
        icon: RectangleHorizontalIcon,
        tone: 'bg-amber-50 text-amber-700',
        prefixes: [
            'design.layout.showBorder',
            'design.layout.borderStyle',
            'design.layout.borderWidth',
            'design.layout.showShadow',
            'design.layout.shadowX',
            'design.layout.shadowY',
            'design.layout.shadowBlur',
            'design.layout.shadowSpread',
            'design.layout.shadowOpacity',
            'design.colors.border',
            'design.colors.shadow',
        ],
        titleKey: 'section_appearance',
        hintKey: 'section_appearance_hint',
    },
    {
        id: 'content',
        icon: SparklesIcon,
        tone: 'bg-emerald-50 text-emerald-700',
        prefixes: [
            'design.layout.showWave',
            'design.layout.showBuyNow',
            'design.layout.showFeatures',
            'design.layout.buyNowStyle',
            'design.layout.buyButtonSize',
            'design.layout.buyButtonRadius',
            'design.features',
            'design.preview',
        ],
        titleKey: 'section_content',
        hintKey: 'section_content_hint',
    },
    {
        id: 'fonts',
        icon: TypeIcon,
        tone: 'bg-rose-50 text-rose-700',
        prefixes: ['design.fonts'],
        titleKey: 'fonts',
        hintKey: 'section_fonts_hint',
    },
    {
        id: 'colors',
        icon: PaletteIcon,
        tone: 'bg-cyan-50 text-cyan-700',
        prefixes: [
            'design.colors.background',
            'design.colors.accent',
            'design.colors.title',
            'design.colors.price',
            'design.colors.period',
            'design.colors.badge',
            'design.colors.feature',
            'design.colors.buy',
            'design.colors.promoBg',
            'design.colors.promoText',
        ],
        titleKey: 'colors',
        hintKey: 'section_colors_hint',
    },
    {
        id: 'promotion',
        icon: MegaphoneIcon,
        tone: 'bg-orange-50 text-orange-700',
        prefixes: [
            'design.layout.showPromo',
            'design.layout.promoPosition',
            'design.preview.promo',
            'design.promoProducts',
            'design.colors.promoBg',
            'design.colors.promoText',
            'design.fonts.promo',
        ],
        titleKey: 'promotion',
        hintKey: 'section_promotion_hint',
    },
    {
        id: 'discount',
        icon: PercentIcon,
        tone: 'bg-pink-50 text-pink-700',
        prefixes: ['discount'],
        titleKey: 'discount',
        hintKey: 'section_discount_hint',
    },
] as const;

type FormStepId = (typeof STEP_DEFINITIONS)[number]['id'];

function ToggleChip({
    checked,
    disabled,
    onChange,
    children,
}: {
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
    children: ReactNode;
}) {
    return (
        <label
            className={cn(
                'inline-flex h-8 max-w-full cursor-pointer items-center gap-2 rounded-[8px] border px-2.5 text-[12px] font-medium transition-colors',
                checked
                    ? 'border-primary/30 bg-primary/8 text-primary'
                    : 'border-border bg-white text-foreground hover:border-primary/30',
                disabled && 'pointer-events-none cursor-not-allowed opacity-60',
            )}
        >
            <input
                type="checkbox"
                className="size-3.5 shrink-0 accent-primary"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
            />
            <span className="truncate">{children}</span>
        </label>
    );
}

function NumberStepper({
    id,
    label,
    value,
    min,
    max,
    disabled,
    error,
    onChange,
}: {
    id: string;
    label: string;
    value: number;
    min: number;
    max: number;
    disabled: boolean;
    error?: string;
    onChange: (value: number) => void;
}) {
    return (
        <FormField label={`${label} (${min}–${max})`} htmlFor={id} error={error}>
            <div className="flex h-8 items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="size-8 min-h-8 min-w-8 shrink-0 px-0"
                    disabled={disabled || value <= min}
                    onClick={() => onChange(clampNumber(value - 1, min, max))}
                >
                    <MinusIcon className="size-3.5" />
                </Button>
                <Input
                    id={id}
                    className={cn(compactControlClass, 'text-center')}
                    type="number"
                    min={min}
                    max={max}
                    value={value}
                    disabled={disabled}
                    onChange={(event) => onChange(clampNumber(Number(event.target.value), min, max))}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="size-8 min-h-8 min-w-8 shrink-0 px-0"
                    disabled={disabled || value >= max}
                    onClick={() => onChange(clampNumber(value + 1, min, max))}
                >
                    <PlusIcon className="size-3.5" />
                </Button>
            </div>
        </FormField>
    );
}

export default function CardTemplates({
    templates: allTemplates,
    fontLimits,
    layoutLimits,
    variants,
    defaults,
    catalogs,
}: Props) {
    const { t } = useTranslation();
    const can = useCan();
    const canCreate = can('packages.create');
    const canUpdate = can('packages.update');
    const canDelete = can('packages.delete');
    const page = usePage();
    const templates = allTemplates;
    const availableVariants = variants;
    const requestedId = Number(new URLSearchParams(page.url.split('?')[1] ?? '').get('template'));
    const initialTemplate = templates.find((template) => template.id === requestedId) ?? templates[0] ?? null;
    const [selectedId, setSelectedId] = useState<number | 'new'>(initialTemplate?.id ?? 'new');
    const [previewLocale, setPreviewLocale] = useState<PreviewLocale>('en');
    const [formStep, setFormStep] = useState<FormStepId>('template');
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [imageCatalog, setImageCatalog] = useState<TabCatalogKey>(
        () => PROMO_CATALOGS.find(({ key }) => (catalogs[key]?.length ?? 0) > 0)?.key ?? 'cgNet',
    );
    const [focusedImageKey, setFocusedImageKey] = useState<string | null>(null);
    const [promotionPreview, setPromotionPreview] = useState<{
        catalog: TabCatalogKey;
        productKey: string | null;
    } | null>(null);
    const selectedTemplate = templates.find((template) => template.id === selectedId) ?? null;
    const form = useForm<FormData>(
        initialTemplate
            ? formFromTemplate(initialTemplate, defaults.classic)
            : {
                  name: '',
                  key: '',
                  is_active: true,
                  is_default: templates.length === 0,
                  design: cloneDesign(defaults.classic),
                  page_background: null,
                  remove_page_background: false,
                  card_images: {},
                  remove_card_images: [],
              },
    );
    const formDisabled = form.processing || (selectedId === 'new' ? !canCreate : !canUpdate);
    const features = form.data.design.features ?? [];
    const tabItems = form.data.design.tabs.items ?? [];
    const isImageDesign = form.data.design.layout.variant === 'highlight';
    const formSteps = useMemo(() => {
        const stepById = (id: FormStepId) => STEP_DEFINITIONS.find((step) => step.id === id) ?? STEP_DEFINITIONS[0];

        if (isImageDesign) {
            return [
                {
                    ...stepById('template'),
                    titleKey: 'section_template',
                    hintKey: 'section_template_hint',
                },
                {
                    ...stepById('layout'),
                    titleKey: 'card_design',
                    hintKey: 'section_card_design_hint',
                },
                stepById('package_image'),
            ];
        }

        return [
            stepById('template'),
            stepById('layout'),
            stepById('tabs'),
            stepById('appearance'),
            stepById('content'),
            stepById('fonts'),
            stepById('colors'),
            stepById('promotion'),
            stepById('discount'),
        ];
    }, [isImageDesign]);
    const stepIndex = formSteps.findIndex((step) => step.id === formStep);
    const activeStepIndex = stepIndex >= 0 ? stepIndex : 0;
    const currentStep = formSteps[activeStepIndex] ?? formSteps[0];
    const CurrentStepIcon = currentStep.icon;
    const [pageBackgroundPreview, setPageBackgroundPreview] = useState<string | null>(null);
    const [cardImagePreviews, setCardImagePreviews] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!form.data.page_background) {
            setPageBackgroundPreview(null);
            return;
        }

        const objectUrl = URL.createObjectURL(form.data.page_background);
        setPageBackgroundPreview(objectUrl);

        return () => {
            URL.revokeObjectURL(objectUrl);
        };
    }, [form.data.page_background]);

    useEffect(() => {
        const entries = Object.entries(form.data.card_images);

        if (entries.length === 0) {
            setCardImagePreviews({});
            return;
        }

        const next: Record<string, string> = {};
        entries.forEach(([key, file]) => {
            next[key] = URL.createObjectURL(file);
        });
        setCardImagePreviews(next);

        return () => {
            Object.values(next).forEach((url) => URL.revokeObjectURL(url));
        };
    }, [form.data.card_images]);

    const catalogProducts = useMemo(
        () =>
            PROMO_CATALOGS.map((catalog) => ({
                catalog: catalog.key,
                label: catalog.label,
                products: (catalogs[catalog.key] ?? [])
                    .map((product) => {
                        const productId = String(product.productID ?? '').trim();

                        if (productId === '') {
                            return null;
                        }

                        const localizedName =
                            previewLocale === 'my'
                                ? product.productNameMy
                                : previewLocale === 'zh'
                                  ? product.productNameZh
                                  : product.productNameEn;

                        return {
                            key: `${catalog.key}:${productId}`,
                            name:
                                localizedName ||
                                product.productName ||
                                product.productLineEn ||
                                product.productLine ||
                                productId,
                        };
                    })
                    .filter((product): product is { key: string; name: string } => product !== null),
            })),
        [catalogs, previewLocale],
    );
    const selectedPromoKeys = new Set(form.data.design.promoProducts);
    const hasPromotionProducts = catalogProducts.some(({ products }) => products.length > 0);
    const isPromotionPreview = !isImageDesign && formStep === 'promotion' && form.data.design.layout.showPromo;
    const firstPromotedGroup = isPromotionPreview
        ? catalogProducts.find(({ products }) => products.some(({ key }) => selectedPromoKeys.has(key)))
        : undefined;
    const promotionTarget = isPromotionPreview
        ? promotionPreview ??
            (firstPromotedGroup
                ? {
                      catalog: firstPromotedGroup.catalog,
                      productKey: firstPromotedGroup.products.find(({ key }) => selectedPromoKeys.has(key))?.key,
                  }
                : null)
        : null;

    useEffect(() => {
        if (!formSteps.some((step) => step.id === formStep)) {
            setFormStep(formSteps[0].id);
            return;
        }

        const currentHasError = hasFormError(form.errors, [...currentStep.prefixes]);

        if (currentHasError) {
            return;
        }

        const errorStep = formSteps.find((step) => hasFormError(form.errors, [...step.prefixes]));

        if (errorStep) {
            setFormStep(errorStep.id);
        }
    }, [currentStep.prefixes, form.errors, formStep, formSteps]);

    const selectedLabel = useMemo(() => {
        if (selectedId === 'new') {
            return t('packages.card_templates.new_template');
        }

        const key = selectedTemplate?.key;
        if (key === 'classic') {
            return t('packages.card_templates.variants.classic');
        }
        if (key === 'highlight') {
            return t('packages.card_templates.variants.highlight');
        }

        return selectedTemplate?.name ?? t('packages.card_templates.new_template');
    }, [selectedId, selectedTemplate?.key, selectedTemplate?.name, t]);

    function selectTemplate(template: Template) {
        setSelectedId(template.id);
        setFocusedImageKey(null);
        setPromotionPreview(null);
        setFormStep('template');
        form.setData(formFromTemplate(template, defaults.classic));
        form.clearErrors();
    }

    function startCreate() {
        setSelectedId('new');
        setFocusedImageKey(null);
        setPromotionPreview(null);
        setFormStep('template');
        form.setData({
            name: '',
            key: '',
            is_active: true,
            is_default: templates.length === 0,
            design: cloneDesign(defaults.classic),
            page_background: null,
            remove_page_background: false,
            card_images: {},
            remove_card_images: [],
        });
        form.clearErrors();
    }

    function applyVariant(variant: PackageCardDesign['layout']['variant']) {
        const current = cloneDesign(form.data.design);
        const next = editableDesign(defaults[variant], defaults.classic);
        next.preview = current.preview;
        next.features = current.features;
        next.layout.columns = current.layout.columns;
        next.layout.cardWidth = current.layout.cardWidth;
        next.layout.cardHeight = current.layout.cardHeight;
        next.layout.showPageBackground = current.layout.showPageBackground;
        next.layout.pageBackgroundUrl = current.layout.pageBackgroundUrl;
        next.fonts = current.fonts;
        next.tabs = current.tabs;
        next.promoProducts = current.promoProducts ?? [];
        const keepCardImages = variant === 'highlight';
        next.cardImages = keepCardImages ? (current.cardImages ?? {}) : {};

        if (keepCardImages) {
            form.setData('design', next);
            return;
        }

        form.setData({
            ...form.data,
            design: next,
            card_images: {},
            remove_card_images: [],
        });
    }

    function setPageBackground(file: File | null) {
        if (file) {
            form.setData({
                ...form.data,
                page_background: file,
                remove_page_background: false,
            });
            return;
        }

        const hasSavedBackground = form.data.design.layout.pageBackgroundUrl.trim() !== '';
        form.setData({
            ...form.data,
            page_background: null,
            remove_page_background: hasSavedBackground || form.data.remove_page_background,
            design: hasSavedBackground
                ? {
                      ...form.data.design,
                      layout: {
                          ...form.data.design.layout,
                          pageBackgroundUrl: '',
                      },
                  }
                : form.data.design,
        });
    }

    function applyColumns(columns: 1 | 2) {
        if (form.data.design.layout.columns === columns) {
            return;
        }

        const current = cloneDesign(form.data.design);
        const nextFonts =
            columns === 1 && sameFonts(current.fonts, COMPACT_FONTS)
                ? WIDE_FONTS
                : columns === 2 &&
                    (sameFonts(current.fonts, WIDE_FONTS) || sameFonts(current.fonts, PREVIOUS_WIDE_FONTS))
                  ? COMPACT_FONTS
                  : current.fonts;

        form.setData('design', {
            ...current,
            layout: {
                ...current.layout,
                columns,
                radius: columns === 1 ? 10 : current.layout.radius,
                cardWidth: columns === 1 ? 370 : 179,
                cardHeight:
                    columns === 1
                        ? current.layout.showPromo && current.layout.promoPosition !== 'left-corner'
                            ? 176
                            : 152
                        : 232,
            },
            fonts: nextFonts,
        });
    }

    function maxCardWidth(columns: 1 | 2): number {
        return columns === 2 ? 179 : layoutLimits.cardWidth.max;
    }

    function maxCardHeight(columns: 1 | 2, width: number): number {
        if (columns !== 1) {
            return layoutLimits.cardHeight.max;
        }

        return Math.min(
            layoutLimits.oneColumnCardHeight.max,
            Math.max(layoutLimits.oneColumnCardHeight.min, width - 1),
        );
    }

    function minCardHeight(columns: 1 | 2): number {
        return columns === 1 ? layoutLimits.oneColumnCardHeight.min : layoutLimits.cardHeight.min;
    }

    function updateDesign<K extends keyof PackageCardDesign>(section: K, value: PackageCardDesign[K]) {
        form.setData('design', {
            ...form.data.design,
            [section]: value,
        });
    }

    function updateFeature(index: number, locale: PreviewLocale, value: string) {
        updateDesign(
            'features',
            features.map((feature, featureIndex) =>
                featureIndex === index ? { ...feature, [locale]: value } : feature,
            ),
        );
    }

    function addFeature() {
        if (features.length >= MAX_FEATURES) {
            return;
        }

        form.setData('design', {
            ...form.data.design,
            layout: {
                ...form.data.design.layout,
                showFeatures: true,
            },
            features: [...features, emptyFeature()],
        });
    }

    function removeFeature(index: number) {
        form.setData('design', {
            ...form.data.design,
            features: features.filter((_, featureIndex) => featureIndex !== index),
        });
    }

    function updateTabItem(index: number, patch: Partial<PackageCardDesign['tabs']['items'][number]>) {
        updateDesign('tabs', {
            ...form.data.design.tabs,
            items: form.data.design.tabs.items.map((item, itemIndex) =>
                itemIndex === index ? { ...item, ...patch } : item,
            ),
        });
    }

    function addTabItem() {
        const tabs = form.data.design.tabs;

        if (tabs.items.length >= MAX_TABS) {
            return;
        }

        const catalog =
            PROMO_CATALOGS.map(({ key }) => key).find((key) => !tabs.items.some((item) => item.catalog === key)) ??
            'cgNet';
        const label = TAB_DEFAULT_LABELS[catalog];

        updateDesign('tabs', {
            ...tabs,
            show: true,
            items: [...tabs.items, { catalog, show: true, label: { en: label, my: label, zh: label } }],
        });
    }

    function removeTabItem(index: number) {
        updateDesign('tabs', {
            ...form.data.design.tabs,
            items: form.data.design.tabs.items.filter((_, itemIndex) => itemIndex !== index),
        });
    }

    function setCardImage(key: string, file: File | null) {
        form.clearErrors(`card_images.${key}`);

        if (file) {
            setFocusedImageKey(key);
            form.setData({
                ...form.data,
                card_images: { ...form.data.card_images, [key]: file },
                remove_card_images: form.data.remove_card_images.filter((item) => item !== key),
            });
            return;
        }

        const hadExisting = Boolean(form.data.design.cardImages?.[key]);
        const nextFiles = { ...form.data.card_images };
        delete nextFiles[key];

        form.setData({
            ...form.data,
            card_images: nextFiles,
            remove_card_images:
                hadExisting && !form.data.remove_card_images.includes(key)
                    ? [...form.data.remove_card_images, key]
                    : form.data.remove_card_images,
        });
    }

    function togglePromoProduct(catalog: TabCatalogKey, key: string, checked: boolean) {
        const current = form.data.design.promoProducts ?? [];

        updateDesign(
            'promoProducts',
            checked ? Array.from(new Set([...current, key])) : current.filter((item) => item !== key),
        );
        setPromotionPreview({ catalog, productKey: key });
    }

    function changeFont(field: keyof PackageCardDesign['fonts'], next: number) {
        const limit = fontLimits[field];
        updateDesign('fonts', {
            ...form.data.design.fonts,
            [field]: Math.min(limit.max, Math.max(limit.min, next)),
        });
    }

    function save() {
        const creating = selectedId === 'new';
        form.transform((data) => ({
            ...data,
            design: data.design.layout.variant === 'highlight' ? imageDesignForSave(data.design) : data.design,
            ...(!creating && { _method: 'PUT' }),
        }));
        form.post(creating ? '/packages/card-templates' : `/packages/card-templates/${selectedId}`, {
            preserveScroll: true,
            forceFormData: true,
            queryStringArrayFormat: 'indices',
            onSuccess: (nextPage) => {
                const id = creating
                    ? Number(new URLSearchParams(nextPage.url.split('?')[1] ?? '').get('template'))
                    : selectedId;
                const saved = (nextPage.props.templates as Template[] | undefined)?.find((template) => template.id === id);

                if (saved) {
                    const data = formFromTemplate(saved, defaults.classic);
                    setSelectedId(saved.id);
                    form.setData(data);
                    form.setDefaults(data);
                }
            },
            onError: (errors) => {
                const group = catalogProducts.find(({ products }) =>
                    products.some(({ key }) => errors[`card_images.${key}`]),
                );
                if (group) setImageCatalog(group.catalog);
            },
        });
    }

    return (
        <>
            <Head title={t('menu.package_card_templates')} />
            <PageContent>
                <PageHeader
                    actions={
                        canCreate ? (
                            <Button type="button" size="sm" className="gap-1.5" disabled={form.processing} onClick={startCreate}>
                                <PlusIcon className="size-3.5" />
                                {t('packages.card_templates.create')}
                            </Button>
                        ) : null
                    }
                />

                <section className="rounded-[14px] bg-white p-3 shadow-[0_4px_16px_rgb(23_50_54/0.06)]">
                    <div className="mb-2.5 flex items-center justify-between gap-3">
                        <div>
                            <div className="text-[13px] font-semibold">{t('packages.card_templates.list')}</div>
                            <div className="text-[12px] text-muted-foreground">
                                {t('packages.card_templates.select_hint')}
                            </div>
                        </div>
                    </div>
                    <div className="flex gap-2 overflow-x-auto pb-0.5">
                        {templates.map((template) => {
                            const selected = selectedId === template.id;

                            return (
                                <button
                                    key={template.id}
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => selectTemplate(template)}
                                    className={cn(
                                        'min-w-[148px] rounded-[10px] border px-3 py-2 text-left transition-colors',
                                        selected
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-[#F7F8FC] hover:border-primary/40',
                                    )}
                                >
                                    <div className="text-[13px] font-semibold">
                                        {template.key === 'classic'
                                            ? t('packages.card_templates.variants.classic')
                                            : template.key === 'highlight'
                                              ? t('packages.card_templates.variants.highlight')
                                              : template.name}
                                    </div>
                                    <div
                                        className={cn(
                                            'mt-0.5 text-[11px]',
                                            selected ? 'text-primary-foreground/80' : 'text-muted-foreground',
                                        )}
                                    >
                                        {template.key}
                                        {template.is_default ? ` · ${t('packages.card_templates.default')}` : ''}
                                        {!template.is_active ? ` · ${t('packages.card_templates.inactive')}` : ''}
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </section>

                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_420px]">
                    <Card className="gap-0 overflow-hidden border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)]">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 px-4 py-3">
                            <div className="flex min-w-0 items-center gap-2.5">
                                <span
                                    className={cn(
                                        'flex size-8 shrink-0 items-center justify-center rounded-[10px]',
                                        currentStep.tone,
                                    )}
                                >
                                    <CurrentStepIcon className="size-4" />
                                </span>
                                <div className="min-w-0">
                                    <div className="text-[14px] font-semibold">{selectedLabel}</div>
                                    <div className="truncate text-[11px] text-muted-foreground">
                                        {t(`packages.card_templates.${currentStep.titleKey}`)}
                                    </div>
                                </div>
                            </div>
                            <div className="flex gap-2">
                                {selectedTemplate && canDelete && !selectedTemplate.is_default ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className={compactButtonClass}
                                        onClick={() => setDeleteOpen(true)}
                                    >
                                        <Trash2Icon className="size-3.5" />
                                        {t('common.delete')}
                                    </Button>
                                ) : null}
                                {(selectedId === 'new' ? canCreate : canUpdate) ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className={compactButtonClass}
                                        disabled={form.processing}
                                        onClick={save}
                                    >
                                        <SaveIcon className="size-3.5" />
                                        {t('common.save')}
                                    </Button>
                                ) : null}
                            </div>
                        </div>
                        <div
                            className="grid gap-1 border-b border-border/60 bg-[#F8FAFC] px-2 py-2"
                            style={{ gridTemplateColumns: `repeat(${formSteps.length}, minmax(0, 1fr))` }}
                        >
                            {formSteps.map((step, index) => {
                                const Icon = step.icon;
                                const active = step.id === formStep;
                                const hasError = hasFormError(form.errors, [...step.prefixes]);

                                return (
                                    <button
                                        key={step.id}
                                        type="button"
                                        onClick={() => setFormStep(step.id)}
                                        className={cn(
                                            'flex flex-col items-center gap-1 rounded-[10px] px-1 py-1.5 text-center transition-colors',
                                            active
                                                ? 'bg-white shadow-[0_2px_8px_rgb(23_50_54/0.08)]'
                                                : 'hover:bg-white/70',
                                            hasError && 'ring-1 ring-danger/40',
                                        )}
                                        aria-current={active ? 'step' : undefined}
                                    >
                                        <span
                                            className={cn(
                                                'flex size-7 items-center justify-center rounded-full',
                                                active ? step.tone : 'bg-white text-muted-foreground',
                                            )}
                                        >
                                            <Icon className="size-3.5" />
                                        </span>
                                        <span
                                            className={cn(
                                                'hidden text-[10px] font-semibold leading-3 lg:block',
                                                active ? 'text-foreground' : 'text-muted-foreground',
                                            )}
                                        >
                                            {index + 1}. {t(`packages.card_templates.${step.titleKey}`)}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="space-y-2.5 p-3">
                            <div className="px-0.5">
                                <div className="text-[13px] font-semibold">
                                    {t(`packages.card_templates.${currentStep.titleKey}`)}
                                </div>
                                <p className="mt-0.5 text-[11px] leading-4 text-muted-foreground">
                                    {t(`packages.card_templates.${currentStep.hintKey}`)}
                                </p>
                            </div>
                            {formStep === 'template' ? (
                                <StepPanel>
                                    <div className={fieldGridClass}>
                                        <FormField
                                            label={t('packages.card_templates.name')}
                                            htmlFor="template-name"
                                            error={form.errors.name}
                                        >
                                            <Input
                                                id="template-name"
                                                className={compactControlClass}
                                                value={form.data.name}
                                                disabled={formDisabled}
                                                onChange={(event) => form.setData('name', event.target.value)}
                                            />
                                        </FormField>
                                        <FormField
                                            label={t('packages.card_templates.key')}
                                            htmlFor="template-key"
                                            error={form.errors.key}
                                        >
                                            <Input
                                                id="template-key"
                                                className={compactControlClass}
                                                value={form.data.key}
                                                disabled={formDisabled}
                                                onChange={(event) => form.setData('key', event.target.value)}
                                            />
                                        </FormField>
                                        <FormField
                                            label={t('packages.card_templates.variant')}
                                            htmlFor="template-variant"
                                            error={form.errors['design.layout.variant']}
                                        >
                                            <Select
                                                value={form.data.design.layout.variant}
                                                onValueChange={(value) =>
                                                    applyVariant(value as PackageCardDesign['layout']['variant'])
                                                }
                                                disabled={formDisabled}
                                            >
                                                <SelectTrigger id="template-variant" className={compactControlClass}>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {availableVariants.map((variant) => (
                                                        <SelectItem key={variant} value={variant}>
                                                            {t(`packages.card_templates.variants.${variant}`)}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </FormField>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <ToggleChip
                                            checked={form.data.is_active}
                                            disabled={formDisabled}
                                            onChange={(checked) => form.setData('is_active', checked)}
                                        >
                                            {t('packages.card_templates.active')}
                                        </ToggleChip>
                                        <ToggleChip
                                            checked={form.data.is_default}
                                            disabled={formDisabled || selectedTemplate?.is_default}
                                            onChange={(checked) => form.setData('is_default', checked)}
                                        >
                                            {t('packages.card_templates.default')}
                                        </ToggleChip>
                                    </div>
                                </StepPanel>
                            ) : null}

                            {formStep === 'layout' ? (
                                <StepPanel>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {(
                                            [
                                                [2, t('packages.card_templates.two_cards')],
                                                [1, t('packages.card_templates.one_card')],
                                            ] as const
                                        ).map(([columns, label]) => {
                                            const selected =
                                                (form.data.design.layout.columns === 1 ? 1 : 2) === columns;

                                            return (
                                                <button
                                                    key={columns}
                                                    type="button"
                                                    disabled={formDisabled}
                                                    onClick={() => applyColumns(columns)}
                                                    className={cn(
                                                        'rounded-[10px] border px-3 py-2.5 text-left transition-colors',
                                                        selected
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border bg-[#F7F8FC] hover:border-primary/40',
                                                    )}
                                                >
                                                    <div className="text-[13px] font-semibold">{label}</div>
                                                    <div
                                                        className={cn(
                                                            'mt-0.5 text-[11px] leading-4',
                                                            selected
                                                                ? 'text-primary-foreground/80'
                                                                : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {columns === 2
                                                            ? t('packages.card_templates.two_cards_hint')
                                                            : t('packages.card_templates.one_card_hint')}
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                    <div className={fieldGridClass}>
                                        <NumberStepper
                                            id="template-radius"
                                            label={t('packages.card_templates.radius')}
                                            value={form.data.design.layout.radius}
                                            min={4}
                                            max={20}
                                            disabled={formDisabled}
                                            error={form.errors['design.layout.radius']}
                                            onChange={(value) =>
                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    radius: value,
                                                })
                                            }
                                        />
                                        <NumberStepper
                                            id="card-width"
                                            label={t('packages.card_templates.card_width')}
                                            value={form.data.design.layout.cardWidth}
                                            min={layoutLimits.cardWidth.min}
                                            max={maxCardWidth(form.data.design.layout.columns)}
                                            disabled={formDisabled}
                                            error={form.errors['design.layout.cardWidth']}
                                            onChange={(value) => {
                                                const columns = form.data.design.layout.columns === 1 ? 1 : 2;
                                                const cardWidth = value;

                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    cardWidth,
                                                    cardHeight: clampNumber(
                                                        form.data.design.layout.cardHeight,
                                                        minCardHeight(columns),
                                                        maxCardHeight(columns, cardWidth),
                                                    ),
                                                });
                                            }}
                                        />
                                        <NumberStepper
                                            id="card-height"
                                            label={t('packages.card_templates.card_height')}
                                            value={form.data.design.layout.cardHeight}
                                            min={minCardHeight(form.data.design.layout.columns === 1 ? 1 : 2)}
                                            max={maxCardHeight(
                                                form.data.design.layout.columns === 1 ? 1 : 2,
                                                form.data.design.layout.cardWidth,
                                            )}
                                            disabled={formDisabled}
                                            error={form.errors['design.layout.cardHeight']}
                                            onChange={(value) =>
                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    cardHeight: value,
                                                })
                                            }
                                        />
                                    </div>
                                    <SubSection
                                        title={t('packages.card_templates.page_background')}
                                        hint={t('packages.card_templates.page_background_hint')}
                                    >
                                        <div className="flex flex-wrap gap-2">
                                            <ToggleChip
                                                checked={form.data.design.layout.showPageBackground}
                                                disabled={formDisabled}
                                                onChange={(checked) =>
                                                    updateDesign('layout', {
                                                        ...form.data.design.layout,
                                                        showPageBackground: checked,
                                                    })
                                                }
                                            >
                                                {t('packages.card_templates.show_page_background')}
                                            </ToggleChip>
                                        </div>
                                        {form.data.design.layout.showPageBackground ? (
                                            <FormField
                                                label={t('packages.card_templates.page_background')}
                                                htmlFor="page-background-upload"
                                                error={
                                                    form.errors.page_background ??
                                                    form.errors['design.layout.pageBackgroundUrl']
                                                }
                                            >
                                                <SquareImageUpload
                                                    id="page-background-upload"
                                                    accept="image/jpeg,image/jpg,image/png,image/webp"
                                                    disabled={formDisabled}
                                                    invalid={Boolean(
                                                        form.errors.page_background ??
                                                        form.errors['design.layout.pageBackgroundUrl'],
                                                    )}
                                                    value={form.data.page_background}
                                                    existingUrl={form.data.design.layout.pageBackgroundUrl || null}
                                                    aspectRatio="9 / 16"
                                                    width="100%"
                                                    onChange={setPageBackground}
                                                />
                                            </FormField>
                                        ) : (
                                            <HiddenHint>
                                                {t('packages.card_templates.page_background_hidden_hint')}
                                            </HiddenHint>
                                        )}
                                    </SubSection>
                                </StepPanel>
                            ) : null}

                            {formStep === 'package_image' ? (
                                <StepPanel>
                                    <PackageImageLibrary
                                        key={`${selectedId}:${imageCatalog}`}
                                        groups={catalogProducts}
                                        activeCatalog={imageCatalog}
                                        onCatalogChange={setImageCatalog}
                                        savedImages={form.data.design.cardImages}
                                        stagedImages={cardImagePreviews}
                                        removedKeys={form.data.remove_card_images}
                                        errors={form.errors}
                                        disabled={formDisabled}
                                        onChange={setCardImage}
                                        onUndo={(key) =>
                                            form.setData('remove_card_images', form.data.remove_card_images.filter((item) => item !== key))
                                        }
                                    />
                                </StepPanel>
                            ) : null}

                            {formStep === 'tabs' ? (
                                <StepPanel>
                                    <div className="flex flex-wrap gap-2">
                                        <ToggleChip
                                            checked={form.data.design.tabs.show}
                                            disabled={formDisabled}
                                            onChange={(checked) =>
                                                updateDesign('tabs', {
                                                    ...form.data.design.tabs,
                                                    show: checked,
                                                })
                                            }
                                        >
                                            {t('packages.card_templates.show_tabs')}
                                        </ToggleChip>
                                        {form.data.design.tabs.show ? (
                                            <ToggleChip
                                                checked={form.data.design.tabs.showBorder}
                                                disabled={formDisabled}
                                                onChange={(checked) =>
                                                    updateDesign('tabs', {
                                                        ...form.data.design.tabs,
                                                        showBorder: checked,
                                                    })
                                                }
                                            >
                                                {t('packages.card_templates.show_tabs_border')}
                                            </ToggleChip>
                                        ) : null}
                                    </div>
                                    {form.data.design.tabs.show ? (
                                        <>
                                            <SubSection
                                                title={t('packages.card_templates.tab_bar_design')}
                                                hint={t('packages.card_templates.tab_bar_design_hint')}
                                            >
                                                <div className="space-y-3 rounded-[10px] border border-border bg-white p-3">
                                                    <div>
                                                        <div className="mb-2 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
                                                            {t('packages.card_templates.tab_bar_shape')}
                                                        </div>
                                                        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                                                            <NumberStepper
                                                                id="tab-bar-height"
                                                                label={t('packages.card_templates.tab_bar_height')}
                                                                value={form.data.design.tabs.height}
                                                                min={36}
                                                                max={72}
                                                                disabled={formDisabled}
                                                                error={form.errors['design.tabs.height']}
                                                                onChange={(value) =>
                                                                    updateDesign('tabs', {
                                                                        ...form.data.design.tabs,
                                                                        height: Math.min(72, Math.max(36, value)),
                                                                    })
                                                                }
                                                            />
                                                            <NumberStepper
                                                                id="tab-bar-radius"
                                                                label={t('packages.card_templates.tab_bar_radius')}
                                                                value={form.data.design.tabs.radius}
                                                                min={0}
                                                                max={24}
                                                                disabled={formDisabled}
                                                                error={form.errors['design.tabs.radius']}
                                                                onChange={(value) =>
                                                                    updateDesign('tabs', {
                                                                        ...form.data.design.tabs,
                                                                        radius: Math.min(24, Math.max(0, value)),
                                                                    })
                                                                }
                                                            />
                                                            <NumberStepper
                                                                id="tab-bar-font-size"
                                                                label={t('packages.card_templates.tab_bar_font_size')}
                                                                value={form.data.design.tabs.fontSize}
                                                                min={10}
                                                                max={20}
                                                                disabled={formDisabled}
                                                                error={form.errors['design.tabs.fontSize']}
                                                                onChange={(value) =>
                                                                    updateDesign('tabs', {
                                                                        ...form.data.design.tabs,
                                                                        fontSize: Math.min(20, Math.max(10, value)),
                                                                    })
                                                                }
                                                            />
                                                            <NumberStepper
                                                                id="tab-bar-border-width"
                                                                label={t(
                                                                    'packages.card_templates.tab_bar_border_width',
                                                                )}
                                                                value={form.data.design.tabs.borderWidth}
                                                                min={1}
                                                                max={4}
                                                                disabled={formDisabled}
                                                                error={form.errors['design.tabs.borderWidth']}
                                                                onChange={(value) =>
                                                                    updateDesign('tabs', {
                                                                        ...form.data.design.tabs,
                                                                        borderWidth: Math.min(4, Math.max(1, value)),
                                                                    })
                                                                }
                                                            />
                                                        </div>
                                                    </div>
                                                    <div className="border-t border-border/60 pt-3">
                                                        <div className="mb-2 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
                                                            {t('packages.card_templates.tab_bar_colors')}
                                                        </div>
                                                        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
                                                            <FormField
                                                                label={t('packages.card_templates.tab_bar_background')}
                                                                htmlFor="tab-color-background"
                                                                error={form.errors['design.tabs.background']}
                                                            >
                                                                <ColorPicker
                                                                    ariaLabel={t(
                                                                        'packages.card_templates.tab_bar_background',
                                                                    )}
                                                                    value={form.data.design.tabs.background}
                                                                    disabled={formDisabled}
                                                                    onChange={(color) =>
                                                                        updateDesign('tabs', {
                                                                            ...form.data.design.tabs,
                                                                            background: color,
                                                                        })
                                                                    }
                                                                />
                                                            </FormField>
                                                            <FormField
                                                                label={t(
                                                                    'packages.card_templates.tab_bar_border_color',
                                                                )}
                                                                htmlFor="tab-color-border"
                                                                error={form.errors['design.tabs.border']}
                                                            >
                                                                <ColorPicker
                                                                    ariaLabel={t(
                                                                        'packages.card_templates.tab_bar_border_color',
                                                                    )}
                                                                    value={form.data.design.tabs.border}
                                                                    disabled={formDisabled}
                                                                    onChange={(color) =>
                                                                        updateDesign('tabs', {
                                                                            ...form.data.design.tabs,
                                                                            border: color,
                                                                        })
                                                                    }
                                                                />
                                                            </FormField>
                                                            <FormField
                                                                label={t('packages.card_templates.tab_text_color')}
                                                                htmlFor="tab-color-text"
                                                                error={form.errors['design.tabs.text']}
                                                            >
                                                                <ColorPicker
                                                                    ariaLabel={t(
                                                                        'packages.card_templates.tab_text_color',
                                                                    )}
                                                                    value={form.data.design.tabs.text}
                                                                    disabled={formDisabled}
                                                                    onChange={(color) =>
                                                                        updateDesign('tabs', {
                                                                            ...form.data.design.tabs,
                                                                            text: color,
                                                                        })
                                                                    }
                                                                />
                                                            </FormField>
                                                            <FormField
                                                                label={t(
                                                                    'packages.card_templates.tab_active_background',
                                                                )}
                                                                htmlFor="tab-color-active-background"
                                                                error={form.errors['design.tabs.activeBackground']}
                                                            >
                                                                <ColorPicker
                                                                    ariaLabel={t(
                                                                        'packages.card_templates.tab_active_background',
                                                                    )}
                                                                    value={form.data.design.tabs.activeBackground}
                                                                    disabled={formDisabled}
                                                                    onChange={(color) =>
                                                                        updateDesign('tabs', {
                                                                            ...form.data.design.tabs,
                                                                            activeBackground: color,
                                                                        })
                                                                    }
                                                                />
                                                            </FormField>
                                                            <FormField
                                                                label={t('packages.card_templates.tab_active_text')}
                                                                htmlFor="tab-color-active-text"
                                                                error={form.errors['design.tabs.activeText']}
                                                            >
                                                                <ColorPicker
                                                                    ariaLabel={t(
                                                                        'packages.card_templates.tab_active_text',
                                                                    )}
                                                                    value={form.data.design.tabs.activeText}
                                                                    disabled={formDisabled}
                                                                    onChange={(color) =>
                                                                        updateDesign('tabs', {
                                                                            ...form.data.design.tabs,
                                                                            activeText: color,
                                                                        })
                                                                    }
                                                                />
                                                            </FormField>
                                                        </div>
                                                    </div>
                                                </div>
                                            </SubSection>
                                            <SubSection
                                                title={t('packages.card_templates.tab_items')}
                                                hint={t('packages.card_templates.tab_items_hint')}
                                                actions={
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        className={compactButtonClass}
                                                        disabled={formDisabled || tabItems.length >= MAX_TABS}
                                                        onClick={addTabItem}
                                                    >
                                                        <PlusIcon className="size-3.5" />
                                                        {t('packages.card_templates.add_tab')}
                                                    </Button>
                                                }
                                            >
                                                <div className="space-y-2.5">
                                                    {tabItems.map((item, index) => (
                                                        <div
                                                            key={`tab-${index}-${item.catalog}`}
                                                            className="rounded-[10px] border border-border bg-white p-3"
                                                        >
                                                            <div className="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                                                <div className="flex min-w-0 items-center gap-2">
                                                                    <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-violet-50 text-[11px] font-semibold text-violet-700">
                                                                        {index + 1}
                                                                    </span>
                                                                    <span className="text-[12px] font-semibold">
                                                                        {t('packages.card_templates.tab_item')}{' '}
                                                                        {index + 1}
                                                                    </span>
                                                                    <span className="truncate rounded-full bg-[#F1F4F8] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] text-muted-foreground">
                                                                        {t(
                                                                            `packages.card_templates.tab_names.${item.catalog}`,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                                <div className="flex items-center gap-2">
                                                                    <ToggleChip
                                                                        checked={item.show}
                                                                        disabled={formDisabled}
                                                                        onChange={(checked) =>
                                                                            updateTabItem(index, { show: checked })
                                                                        }
                                                                    >
                                                                        {t('packages.card_templates.show_tab')}
                                                                    </ToggleChip>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        className="size-8 min-h-8 min-w-8 px-0 text-muted-foreground hover:bg-danger/10 hover:text-danger"
                                                                        disabled={formDisabled}
                                                                        aria-label={t(
                                                                            'packages.card_templates.remove_tab',
                                                                        )}
                                                                        title={t('packages.card_templates.remove_tab')}
                                                                        onClick={() => removeTabItem(index)}
                                                                    >
                                                                        <Trash2Icon className="size-3.5" />
                                                                    </Button>
                                                                </div>
                                                            </div>
                                                            <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                                                                <FormField
                                                                    label={t('packages.card_templates.tab_catalog')}
                                                                    htmlFor={`tab-catalog-${index}`}
                                                                    error={
                                                                        form.errors[
                                                                            `design.tabs.items.${index}.catalog`
                                                                        ]
                                                                    }
                                                                >
                                                                    <Select
                                                                        value={item.catalog}
                                                                        disabled={formDisabled}
                                                                        onValueChange={(value) =>
                                                                            updateTabItem(index, {
                                                                                catalog: value as TabCatalogKey,
                                                                            })
                                                                        }
                                                                    >
                                                                        <SelectTrigger
                                                                            id={`tab-catalog-${index}`}
                                                                            className={compactControlClass}
                                                                        >
                                                                            <SelectValue />
                                                                        </SelectTrigger>
                                                                        <SelectContent>
                                                                            {PROMO_CATALOGS.map((catalog) => (
                                                                                <SelectItem
                                                                                    key={catalog.key}
                                                                                    value={catalog.key}
                                                                                >
                                                                                    {t(
                                                                                        `packages.card_templates.tab_names.${catalog.key}`,
                                                                                    )}
                                                                                </SelectItem>
                                                                            ))}
                                                                        </SelectContent>
                                                                    </Select>
                                                                </FormField>
                                                                {(['en', 'my', 'zh'] as const).map((locale) => (
                                                                    <FormField
                                                                        key={locale}
                                                                        label={`${t('packages.card_templates.tab_label')} ${locale.toUpperCase()}`}
                                                                        htmlFor={`tab-${index}-${locale}`}
                                                                        error={
                                                                            form.errors[
                                                                                `design.tabs.items.${index}.label.${locale}`
                                                                            ]
                                                                        }
                                                                    >
                                                                        <Input
                                                                            id={`tab-${index}-${locale}`}
                                                                            className={compactControlClass}
                                                                            value={item.label[locale]}
                                                                            disabled={formDisabled}
                                                                            onChange={(event) =>
                                                                                updateTabItem(index, {
                                                                                    label: {
                                                                                        ...item.label,
                                                                                        [locale]: event.target.value,
                                                                                    },
                                                                                })
                                                                            }
                                                                        />
                                                                    </FormField>
                                                                ))}
                                                            </div>
                                                        </div>
                                                    ))}
                                                    {tabItems.length === 0 ? (
                                                        <EmptyHint>{t('packages.card_templates.tabs_empty')}</EmptyHint>
                                                    ) : null}
                                                </div>
                                            </SubSection>
                                        </>
                                    ) : (
                                        <HiddenHint>{t('packages.card_templates.tabs_details_hidden')}</HiddenHint>
                                    )}
                                </StepPanel>
                            ) : null}

                            {formStep === 'appearance' ? (
                                <StepPanel>
                                    <SubSection
                                        title={t('packages.card_templates.card_border')}
                                        hint={t('packages.card_templates.card_border_hint')}
                                    >
                                        <ToggleChip
                                            checked={form.data.design.layout.showBorder}
                                            disabled={formDisabled}
                                            onChange={(checked) =>
                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    showBorder: checked,
                                                })
                                            }
                                        >
                                            {t('packages.card_templates.show_border')}
                                        </ToggleChip>
                                        {form.data.design.layout.showBorder ? (
                                            <div className={fieldGridClass}>
                                                <FormField
                                                    label={t('packages.card_templates.border_style')}
                                                    htmlFor="template-border-style"
                                                    error={form.errors['design.layout.borderStyle']}
                                                >
                                                    <Select
                                                        value={form.data.design.layout.borderStyle}
                                                        onValueChange={(value) =>
                                                            updateDesign('layout', {
                                                                ...form.data.design.layout,
                                                                borderStyle:
                                                                    value as PackageCardDesign['layout']['borderStyle'],
                                                            })
                                                        }
                                                        disabled={formDisabled}
                                                    >
                                                        <SelectTrigger
                                                            id="template-border-style"
                                                            className={compactControlClass}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {BORDER_STYLES.map((style) => (
                                                                <SelectItem key={style} value={style}>
                                                                    {t(
                                                                        `packages.card_templates.border_styles.${style}`,
                                                                    )}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </FormField>
                                                <NumberStepper
                                                    id="template-border-width"
                                                    label={t('packages.card_templates.border_width')}
                                                    value={form.data.design.layout.borderWidth}
                                                    min={1}
                                                    max={8}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.borderWidth']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            borderWidth: Math.min(8, Math.max(1, value)),
                                                        })
                                                    }
                                                />
                                                <FormField
                                                    label={t('packages.card_templates.color_fields.border')}
                                                    htmlFor="color-border"
                                                    error={form.errors['design.colors.border']}
                                                >
                                                    <ColorPicker
                                                        ariaLabel={t('packages.card_templates.color_fields.border')}
                                                        value={form.data.design.colors.border}
                                                        disabled={formDisabled}
                                                        onChange={(color) =>
                                                            updateDesign('colors', {
                                                                ...form.data.design.colors,
                                                                border: color,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                            </div>
                                        ) : (
                                            <HiddenHint>
                                                {t('packages.card_templates.border_details_hidden')}
                                            </HiddenHint>
                                        )}
                                    </SubSection>

                                    <SubSection
                                        title={t('packages.card_templates.card_shadow')}
                                        hint={t('packages.card_templates.card_shadow_hint')}
                                    >
                                        <ToggleChip
                                            checked={form.data.design.layout.showShadow}
                                            disabled={formDisabled}
                                            onChange={(checked) =>
                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    showShadow: checked,
                                                })
                                            }
                                        >
                                            {t('packages.card_templates.show_shadow')}
                                        </ToggleChip>
                                        {form.data.design.layout.showShadow ? (
                                            <div className={fieldGridClass}>
                                                <NumberStepper
                                                    id="template-shadow-x"
                                                    label={t('packages.card_templates.shadow_x')}
                                                    value={form.data.design.layout.shadowX}
                                                    min={-20}
                                                    max={20}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.shadowX']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            shadowX: Math.min(20, Math.max(-20, value)),
                                                        })
                                                    }
                                                />
                                                <NumberStepper
                                                    id="template-shadow-y"
                                                    label={t('packages.card_templates.shadow_y')}
                                                    value={form.data.design.layout.shadowY}
                                                    min={-20}
                                                    max={20}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.shadowY']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            shadowY: Math.min(20, Math.max(-20, value)),
                                                        })
                                                    }
                                                />
                                                <NumberStepper
                                                    id="template-shadow-blur"
                                                    label={t('packages.card_templates.shadow_blur')}
                                                    value={form.data.design.layout.shadowBlur}
                                                    min={0}
                                                    max={40}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.shadowBlur']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            shadowBlur: Math.min(40, Math.max(0, value)),
                                                        })
                                                    }
                                                />
                                                <NumberStepper
                                                    id="template-shadow-spread"
                                                    label={t('packages.card_templates.shadow_spread')}
                                                    value={form.data.design.layout.shadowSpread}
                                                    min={-10}
                                                    max={20}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.shadowSpread']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            shadowSpread: Math.min(20, Math.max(-10, value)),
                                                        })
                                                    }
                                                />
                                                <NumberStepper
                                                    id="template-shadow-opacity"
                                                    label={t('packages.card_templates.shadow_opacity')}
                                                    value={form.data.design.layout.shadowOpacity}
                                                    min={0}
                                                    max={100}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.shadowOpacity']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            shadowOpacity: Math.min(100, Math.max(0, value)),
                                                        })
                                                    }
                                                />
                                                <FormField
                                                    label={t('packages.card_templates.color_fields.shadow')}
                                                    htmlFor="color-shadow"
                                                    error={form.errors['design.colors.shadow']}
                                                >
                                                    <ColorPicker
                                                        ariaLabel={t('packages.card_templates.color_fields.shadow')}
                                                        value={form.data.design.colors.shadow}
                                                        disabled={formDisabled}
                                                        onChange={(color) =>
                                                            updateDesign('colors', {
                                                                ...form.data.design.colors,
                                                                shadow: color,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                            </div>
                                        ) : (
                                            <HiddenHint>
                                                {t('packages.card_templates.shadow_details_hidden')}
                                            </HiddenHint>
                                        )}
                                    </SubSection>
                                </StepPanel>
                            ) : null}

                            {formStep === 'content' ? (
                                <StepPanel>
                                    <div className="flex flex-wrap gap-2">
                                        {(
                                            [
                                                ['showWave', t('packages.card_templates.show_wave')],
                                                ['showBuyNow', t('packages.card_templates.show_buy_now')],
                                                ['showFeatures', t('packages.card_templates.show_features')],
                                            ] as const
                                        ).map(([field, label]) => (
                                            <ToggleChip
                                                key={field}
                                                checked={form.data.design.layout[field]}
                                                disabled={formDisabled}
                                                onChange={(checked) =>
                                                    updateDesign('layout', {
                                                        ...form.data.design.layout,
                                                        [field]: checked,
                                                    })
                                                }
                                            >
                                                {label}
                                            </ToggleChip>
                                        ))}
                                    </div>

                                    {form.data.design.layout.showBuyNow ? (
                                        <SubSection
                                            title={t('packages.card_templates.buy_now_button')}
                                            hint={t('packages.card_templates.buy_now_button_hint')}
                                        >
                                            <div className={fieldGridClass}>
                                                <FormField
                                                    label={t('packages.card_templates.buy_now_style')}
                                                    htmlFor="template-buy-now-style"
                                                    error={form.errors['design.layout.buyNowStyle']}
                                                >
                                                    <Select
                                                        value={form.data.design.layout.buyNowStyle}
                                                        onValueChange={(value) =>
                                                            updateDesign('layout', {
                                                                ...form.data.design.layout,
                                                                buyNowStyle:
                                                                    value as PackageCardDesign['layout']['buyNowStyle'],
                                                            })
                                                        }
                                                        disabled={formDisabled}
                                                    >
                                                        <SelectTrigger
                                                            id="template-buy-now-style"
                                                            className={compactControlClass}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {BUY_NOW_STYLES.map((style) => (
                                                                <SelectItem key={style} value={style}>
                                                                    {t(
                                                                        `packages.card_templates.buy_now_styles.${style}`,
                                                                    )}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </FormField>
                                                <FormField
                                                    label={t('packages.card_templates.buy_button_size')}
                                                    htmlFor="template-buy-button-size"
                                                    error={form.errors['design.layout.buyButtonSize']}
                                                >
                                                    <Select
                                                        value={form.data.design.layout.buyButtonSize}
                                                        onValueChange={(value) =>
                                                            updateDesign('layout', {
                                                                ...form.data.design.layout,
                                                                buyButtonSize:
                                                                    value as PackageCardDesign['layout']['buyButtonSize'],
                                                            })
                                                        }
                                                        disabled={formDisabled}
                                                    >
                                                        <SelectTrigger
                                                            id="template-buy-button-size"
                                                            className={compactControlClass}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {BUY_BUTTON_SIZES.map((size) => (
                                                                <SelectItem key={size} value={size}>
                                                                    {t(
                                                                        `packages.card_templates.buy_button_sizes.${size}`,
                                                                    )}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </FormField>
                                                <NumberStepper
                                                    id="template-buy-button-radius"
                                                    label={t('packages.card_templates.buy_button_radius')}
                                                    value={form.data.design.layout.buyButtonRadius}
                                                    min={0}
                                                    max={30}
                                                    disabled={formDisabled}
                                                    error={form.errors['design.layout.buyButtonRadius']}
                                                    onChange={(value) =>
                                                        updateDesign('layout', {
                                                            ...form.data.design.layout,
                                                            buyButtonRadius: Math.min(30, Math.max(0, value)),
                                                        })
                                                    }
                                                />
                                            </div>
                                        </SubSection>
                                    ) : (
                                        <HiddenHint>{t('packages.card_templates.buy_details_hidden')}</HiddenHint>
                                    )}

                                    {form.data.design.layout.showFeatures ? (
                                        <SubSection
                                            title={t('packages.card_templates.features')}
                                            hint={t('packages.card_templates.features_hint')}
                                            actions={
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className={compactButtonClass}
                                                    disabled={formDisabled || features.length >= MAX_FEATURES}
                                                    onClick={addFeature}
                                                >
                                                    <PlusIcon className="size-3.5" />
                                                    {t('packages.card_templates.add_feature')}
                                                </Button>
                                            }
                                        >
                                            <div className="space-y-2.5">
                                                {features.map((feature, index) => (
                                                    <div
                                                        key={`feature-${index}`}
                                                        className="space-y-2 rounded-[10px] border border-border bg-white p-2.5"
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <div className="text-[12px] font-semibold">
                                                                {t('packages.card_templates.feature_item')} {index + 1}
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className={compactButtonClass}
                                                                disabled={formDisabled}
                                                                onClick={() => removeFeature(index)}
                                                            >
                                                                <Trash2Icon className="size-3.5" />
                                                                {t('packages.card_templates.remove_feature')}
                                                            </Button>
                                                        </div>
                                                        <div className={fieldGridClass}>
                                                            {(['en', 'my', 'zh'] as const).map((locale) => (
                                                                <FormField
                                                                    key={locale}
                                                                    label={locale.toUpperCase()}
                                                                    htmlFor={`feature-${index}-${locale}`}
                                                                    error={
                                                                        form.errors[
                                                                            `design.features.${index}.${locale}`
                                                                        ]
                                                                    }
                                                                >
                                                                    <Input
                                                                        id={`feature-${index}-${locale}`}
                                                                        className={compactControlClass}
                                                                        value={feature[locale]}
                                                                        disabled={formDisabled}
                                                                        onChange={(event) =>
                                                                            updateFeature(
                                                                                index,
                                                                                locale,
                                                                                event.target.value,
                                                                            )
                                                                        }
                                                                    />
                                                                </FormField>
                                                            ))}
                                                        </div>
                                                    </div>
                                                ))}
                                                {features.length === 0 ? (
                                                    <EmptyHint>{t('packages.card_templates.features_empty')}</EmptyHint>
                                                ) : null}
                                            </div>
                                        </SubSection>
                                    ) : (
                                        <HiddenHint>{t('packages.card_templates.features_details_hidden')}</HiddenHint>
                                    )}
                                </StepPanel>
                            ) : null}

                            {formStep === 'fonts' ? (
                                <StepPanel>
                                    <div className={fieldGridClass}>
                                        {[...primaryFontFields, ...extraFontFields].map((field) => (
                                            <NumberStepper
                                                key={field}
                                                id={`font-${field}`}
                                                label={t(`packages.card_templates.font_fields.${field}`)}
                                                value={form.data.design.fonts[field]}
                                                min={fontLimits[field].min}
                                                max={fontLimits[field].max}
                                                disabled={formDisabled}
                                                error={form.errors[`design.fonts.${field}`]}
                                                onChange={(value) => changeFont(field, value)}
                                            />
                                        ))}
                                    </div>
                                </StepPanel>
                            ) : null}

                            {formStep === 'colors' ? (
                                <StepPanel>
                                    {colorGroups.map((group) => (
                                        <SubSection
                                            key={group.key}
                                            title={t(`packages.card_templates.colors_${group.key}`)}
                                        >
                                            <div className={fieldGridClass}>
                                                {group.fields.map((field) => (
                                                    <FormField
                                                        key={field}
                                                        label={t(`packages.card_templates.color_fields.${field}`)}
                                                        htmlFor={`color-${field}`}
                                                        error={form.errors[`design.colors.${field}`]}
                                                    >
                                                        <ColorPicker
                                                            ariaLabel={t(
                                                                `packages.card_templates.color_fields.${field}`,
                                                            )}
                                                            value={form.data.design.colors[field]}
                                                            disabled={formDisabled}
                                                            onChange={(color) =>
                                                                updateDesign('colors', {
                                                                    ...form.data.design.colors,
                                                                    [field]: color,
                                                                })
                                                            }
                                                        />
                                                    </FormField>
                                                ))}
                                            </div>
                                        </SubSection>
                                    ))}
                                </StepPanel>
                            ) : null}

                            {formStep === 'promotion' ? (
                                <StepPanel>
                                    <div className="flex flex-wrap gap-2">
                                        <ToggleChip
                                            checked={form.data.design.layout.showPromo}
                                            disabled={formDisabled}
                                            onChange={(checked) =>
                                                updateDesign('layout', {
                                                    ...form.data.design.layout,
                                                    showPromo: checked,
                                                })
                                            }
                                        >
                                            {t('packages.card_templates.show_promo')}
                                        </ToggleChip>
                                    </div>
                                    {form.data.design.layout.showPromo ? (
                                        <>
                                            <SubSection
                                                title={t('packages.card_templates.promo_appearance')}
                                                hint={t('packages.card_templates.section_promotion_hint')}
                                            >
                                                <div className={fieldGridClass}>
                                                    <FormField
                                                        label={t('packages.card_templates.promo_position')}
                                                        htmlFor="promo-position"
                                                        error={form.errors['design.layout.promoPosition']}
                                                    >
                                                        <Select
                                                            value={form.data.design.layout.promoPosition}
                                                            disabled={formDisabled}
                                                            onValueChange={(value) =>
                                                                updateDesign('layout', {
                                                                    ...form.data.design.layout,
                                                                    promoPosition:
                                                                        value as PackageCardDesign['layout']['promoPosition'],
                                                                })
                                                            }
                                                        >
                                                            <SelectTrigger
                                                                id="promo-position"
                                                                className={compactControlClass}
                                                            >
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {(['top', 'left-corner'] as const).map((position) => (
                                                                    <SelectItem key={position} value={position}>
                                                                        {t(
                                                                            `packages.card_templates.promo_positions.${
                                                                                position === 'left-corner'
                                                                                    ? 'left_corner'
                                                                                    : position
                                                                            }`,
                                                                        )}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    </FormField>
                                                    <NumberStepper
                                                        id="promo-font-size"
                                                        label={t('packages.card_templates.font_fields.promo')}
                                                        value={form.data.design.fonts.promo}
                                                        min={fontLimits.promo.min}
                                                        max={fontLimits.promo.max}
                                                        disabled={formDisabled}
                                                        error={form.errors['design.fonts.promo']}
                                                        onChange={(value) => changeFont('promo', value)}
                                                    />
                                                    <FormField
                                                        label={t('packages.card_templates.color_fields.promoBg')}
                                                        htmlFor="promo-bg-color"
                                                        error={form.errors['design.colors.promoBg']}
                                                    >
                                                        <ColorPicker
                                                            ariaLabel={t(
                                                                'packages.card_templates.color_fields.promoBg',
                                                            )}
                                                            value={form.data.design.colors.promoBg}
                                                            disabled={formDisabled}
                                                            onChange={(color) =>
                                                                updateDesign('colors', {
                                                                    ...form.data.design.colors,
                                                                    promoBg: color,
                                                                })
                                                            }
                                                        />
                                                    </FormField>
                                                    <FormField
                                                        label={t('packages.card_templates.color_fields.promoText')}
                                                        htmlFor="promo-text-color"
                                                        error={form.errors['design.colors.promoText']}
                                                    >
                                                        <ColorPicker
                                                            ariaLabel={t(
                                                                'packages.card_templates.color_fields.promoText',
                                                            )}
                                                            value={form.data.design.colors.promoText}
                                                            disabled={formDisabled}
                                                            onChange={(color) =>
                                                                updateDesign('colors', {
                                                                    ...form.data.design.colors,
                                                                    promoText: color,
                                                                })
                                                            }
                                                        />
                                                    </FormField>
                                                </div>
                                            </SubSection>
                                            <SubSection title={t('packages.card_templates.promo_text')}>
                                                <div className={fieldGridClass}>
                                                    {(['en', 'my', 'zh'] as const).map((locale) => (
                                                        <FormField
                                                            key={locale}
                                                            label={`${t('packages.card_templates.promo_text')} ${locale.toUpperCase()}`}
                                                            htmlFor={`promo-text-${locale}`}
                                                            error={form.errors[`design.preview.promo.${locale}`]}
                                                        >
                                                            <Input
                                                                id={`promo-text-${locale}`}
                                                                className={compactControlClass}
                                                                value={form.data.design.preview.promo[locale] ?? ''}
                                                                disabled={formDisabled}
                                                                onChange={(event) =>
                                                                    updateDesign('preview', {
                                                                        ...form.data.design.preview,
                                                                        promo: {
                                                                            ...form.data.design.preview.promo,
                                                                            [locale]: event.target.value,
                                                                        },
                                                                    })
                                                                }
                                                            />
                                                        </FormField>
                                                    ))}
                                                </div>
                                            </SubSection>
                                            <SubSection
                                                title={t('packages.card_templates.promo_products')}
                                                hint={t('packages.card_templates.promo_products_hint')}
                                            >
                                                {hasPromotionProducts && selectedPromoKeys.size === 0 ? (
                                                    <HiddenHint>
                                                        {t('packages.card_templates.promo_products_unselected')}
                                                    </HiddenHint>
                                                ) : null}
                                                {hasPromotionProducts ? (
                                                    <div className="space-y-2.5">
                                                        {catalogProducts.map((group) =>
                                                            group.products.length > 0 ? (
                                                                <div
                                                                    key={group.catalog}
                                                                    className="rounded-[10px] border border-border bg-white p-2.5"
                                                                >
                                                                    <div className="mb-2 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
                                                                        {group.label}
                                                                    </div>
                                                                    <div className="flex flex-wrap gap-2">
                                                                        {group.products.map((product) => (
                                                                            <ToggleChip
                                                                                key={product.key}
                                                                                checked={selectedPromoKeys.has(
                                                                                    product.key,
                                                                                )}
                                                                                disabled={formDisabled}
                                                                                onChange={(checked) =>
                                                                                    togglePromoProduct(
                                                                                        group.catalog,
                                                                                        product.key,
                                                                                        checked,
                                                                                    )
                                                                                }
                                                                            >
                                                                                {product.name}
                                                                            </ToggleChip>
                                                                        ))}
                                                                    </div>
                                                                </div>
                                                            ) : null,
                                                        )}
                                                    </div>
                                                ) : (
                                                    <EmptyHint>
                                                        {t('packages.card_templates.promo_products_empty')}
                                                    </EmptyHint>
                                                )}
                                                {form.errors['design.promoProducts'] ? (
                                                    <p className="text-[11px] text-danger">
                                                        {form.errors['design.promoProducts']}
                                                    </p>
                                                ) : null}
                                            </SubSection>
                                        </>
                                    ) : (
                                        <HiddenHint>{t('packages.card_templates.promo_details_hidden')}</HiddenHint>
                                    )}
                                </StepPanel>
                            ) : null}

                            {formStep === 'discount' ? (
                                <StepPanel>
                                    <SubSection
                                        title={t('packages.card_templates.discount')}
                                        hint={t('packages.card_templates.section_discount_hint')}
                                    >
                                        <div className="rounded-[10px] border border-dashed border-border bg-white p-3">
                                            <FormField
                                                label={t('packages.card_templates.discount')}
                                                htmlFor="discount-empty"
                                            >
                                                <Input
                                                    id="discount-empty"
                                                    className={compactControlClass}
                                                    value=""
                                                    placeholder={t(
                                                        'packages.card_templates.discount_empty_placeholder',
                                                    )}
                                                    disabled
                                                    readOnly
                                                />
                                            </FormField>
                                        </div>
                                    </SubSection>
                                </StepPanel>
                            ) : null}

                            <div className="flex items-center justify-between gap-2 border-t border-border/60 pt-2.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className={compactButtonClass}
                                    disabled={activeStepIndex <= 0}
                                    onClick={() => setFormStep(formSteps[activeStepIndex - 1].id)}
                                >
                                    <ChevronLeftIcon className="size-3.5" />
                                    {t('common.previous_page')}
                                </Button>
                                <div className="text-[11px] font-medium text-muted-foreground">
                                    {`${activeStepIndex + 1} / ${formSteps.length}`}
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    className={compactButtonClass}
                                    disabled={activeStepIndex >= formSteps.length - 1}
                                    onClick={() => setFormStep(formSteps[activeStepIndex + 1].id)}
                                >
                                    {t('common.next_page')}
                                    <ChevronRightIcon className="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <div className="xl:sticky xl:top-4 xl:max-h-[calc(100vh-1.5rem)] xl:overflow-y-auto">
                        <PackageCardMobilePreview
                            design={{
                                ...form.data.design,
                                cardImages: Object.fromEntries(
                                    Object.entries({ ...form.data.design.cardImages, ...cardImagePreviews }).filter(
                                        ([key]) => !form.data.remove_card_images.includes(key),
                                    ),
                                ),
                            }}
                            locale={previewLocale}
                            catalogs={catalogs}
                            onLocaleChange={setPreviewLocale}
                            pageBackgroundSrc={pageBackgroundPreview ?? form.data.design.layout.pageBackgroundUrl}
                            previewCatalog={isImageDesign ? imageCatalog : promotionTarget?.catalog}
                            onPreviewCatalogChange={
                                isImageDesign
                                    ? setImageCatalog
                                    : isPromotionPreview
                                      ? (catalog) => setPromotionPreview({ catalog, productKey: null })
                                      : undefined
                            }
                            focusedProductKey={isImageDesign ? focusedImageKey : promotionTarget?.productKey}
                        />
                    </div>
                </div>
            </PageContent>

            <ConfirmDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                title={t('packages.card_templates.delete_title')}
                description={t('packages.card_templates.delete_description')}
                destructive
                onConfirm={() => {
                    if (!selectedTemplate) {
                        return;
                    }

                    router.delete(`/packages/card-templates/${selectedTemplate.id}`);
                }}
            />
        </>
    );
}
