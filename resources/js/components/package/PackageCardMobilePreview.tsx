import { type Ref, useEffect, useId, useRef, useState } from 'react';
import { Home, ImageIcon, LayoutGrid, Mail, MessageCircle, User } from 'lucide-react';
import { cn } from '@/lib/utils';

type PreviewLocale = 'en' | 'my' | 'zh';
type CatalogKey = 'cgNet' | 'ftth' | 'cg';

export type PackageCardDesign = {
    layout: {
        variant: 'classic' | 'highlight';
        radius: number;
        showBorder: boolean;
        borderStyle: 'solid' | 'dashed' | 'dotted';
        borderWidth: number;
        buyNowStyle: 'text' | 'button';
        buyButtonSize: 'sm' | 'md' | 'lg';
        buyButtonRadius: number;
        showShadow: boolean;
        shadowX: number;
        shadowY: number;
        shadowBlur: number;
        shadowSpread: number;
        shadowOpacity: number;
        columns: 1 | 2;
        cardWidth: number;
        cardHeight: number;
        showWave: boolean;
        showBuyNow: boolean;
        showFeatures: boolean;
        showPromo: boolean;
        promoPosition: 'top' | 'left-corner';
        showPageBackground: boolean;
        pageBackgroundUrl: string;
    };
    colors: {
        background: string;
        accent: string;
        title: string;
        price: string;
        period: string;
        badge: string;
        feature: string;
        buy: string;
        promoBg: string;
        promoText: string;
        border: string;
        shadow: string;
    };
    fonts: {
        title: number;
        price: number;
        period: number;
        badgeValue: number;
        badgeUnit: number;
        feature: number;
        buy: number;
        promo: number;
    };
    preview: {
        name: string;
        price: string;
        period: string;
        allowance: string;
        promo: {
            en: string;
            my: string;
            zh: string;
        };
    };
    features: Array<{
        en: string;
        my: string;
        zh: string;
    }>;
    tabs: {
        show: boolean;
        showBorder: boolean;
        borderWidth: number;
        height: number;
        radius: number;
        fontSize: number;
        background: string;
        border: string;
        text: string;
        activeBackground: string;
        activeText: string;
        items: Array<{
            catalog: CatalogKey;
            show: boolean;
            label: {
                en: string;
                my: string;
                zh: string;
            };
        }>;
    };
    promoProducts: string[];
    cardImages: Record<string, string>;
};

export type CatalogProduct = {
    productID?: string | number;
    productName?: string;
    productPrice?: string | number;
    monthCycle?: string | number | null;
    monthCycleUnit?: string;
    productLine?: string;
    productSpeed?: string;
    totalData?: string | null;
    productNameEn?: string;
    productNameMy?: string;
    productNameZh?: string;
    productLineEn?: string;
    productLineMy?: string;
    productLineZh?: string;
    displayColor?: string | null;
};

export type PackagePreviewCatalogs = Record<CatalogKey, CatalogProduct[]>;

type CatalogCard = {
    id: string;
    title: string;
    price: string;
    period: string;
    allowance: { value: string; unit: string } | null;
    accent: string | null;
};

const CARD_FONT = '"Plus Jakarta Sans", "Noto Sans Myanmar", "Noto Sans SC", sans-serif';

function formatCatalogPrice(productPrice: unknown): string {
    if (typeof productPrice === 'number' && Number.isFinite(productPrice)) {
        return String(productPrice);
    }

    const parsed = Number.parseFloat(String(productPrice ?? '').trim());
    return Number.isFinite(parsed) ? String(parsed) : '0';
}

function catalogTerm(monthCycle: unknown): string {
    const raw = catalogText(monthCycle);
    if (!raw || !/^-?\d+$/.test(raw)) {
        return '';
    }

    return String(Number.parseInt(raw, 10));
}

const previewCopy: Record<
    PreviewLocale,
    {
        title: string;
        buy: string;
        unlimited: string;
        speed: string;
        exampleCard: string;
        emptyTitle: string;
        emptyBody: string;
        error: string;
        retry: string;
        nav: [string, string, string, string, string];
    }
> = {
    en: {
        title: 'Packages',
        buy: 'BUY NOW',
        unlimited: 'Unlimited Data',
        speed: 'High Speed',
        exampleCard: 'Example card',
        emptyTitle: 'No packages available',
        emptyBody: 'Please check back later for available packages.',
        error: 'Something went wrong',
        retry: 'Retry',
        nav: ['Home', 'Packages', 'Message', 'Help', 'Account'],
    },
    my: {
        title: 'ပက်ကေ့ချ်များ',
        buy: 'ဝယ်မည်',
        unlimited: 'အကန့်အသတ်မဲ့ ဒေတာ',
        speed: 'မြန်နှုန်းမြင့်',
        exampleCard: 'နမူနာကတ်',
        emptyTitle: 'ပက်ကေ့ချ်မရှိပါ',
        emptyBody: 'ရရှိနိုင်သော ပက်ကေ့ချ်များအတွက် နောက်မှ ပြန်စစ်ပါ။',
        error: 'တစ်ခုခုမှားယွင်းနေသည်',
        retry: 'ထပ်ကြိုးစားရန်',
        nav: ['ပင်မ', 'ပက်ကေ့ချ်', 'မက်ဆေ့ချ်', 'အကူအညီ', 'အကောင့်'],
    },
    zh: {
        title: '套餐',
        buy: '立即购买',
        unlimited: '无限流量',
        speed: '高速',
        exampleCard: '示例卡片',
        emptyTitle: '暂无套餐',
        emptyBody: '请稍后再查看可用方案。',
        error: '出错了',
        retry: '重试',
        nav: ['首页', '套餐', '消息', '帮助', '我的'],
    },
};

const IPHONE_16_PRO = {
    screenWidth: 402,
    screenHeight: 874,
    bezel: 10,
} as const;

const TAB_FALLBACK_LABELS: Record<CatalogKey, string> = {
    cgNet: 'CG-NET',
    ftth: 'FTTH',
    cg: 'CG Router',
};
const NAV_ICONS = [Home, LayoutGrid, Mail, MessageCircle, User] as const;

function catalogText(value: unknown): string {
    return typeof value === 'string' ? value.trim() : value == null ? '' : String(value).trim();
}

function featureText(feature: PackageCardDesign['features'][number], locale: PreviewLocale): string {
    return (
        catalogText(feature[locale]) || catalogText(feature.en) || catalogText(feature.zh) || catalogText(feature.my)
    );
}

function textForLocale(
    locale: PreviewLocale,
    values: { en?: string; my?: string; zh?: string },
    fallback: string,
): string {
    const direct = catalogText(values[locale]);
    if (direct) {
        return direct;
    }

    for (const key of ['en', 'zh', 'my'] as const) {
        const value = catalogText(values[key]);
        if (value) {
            return value;
        }
    }

    return fallback;
}

function parseHexColor(raw: string | null | undefined): string | null {
    const value = catalogText(raw);
    if (!value) {
        return null;
    }

    const hex = value.startsWith('#') ? value.slice(1) : value;
    if (/^[0-9a-fA-F]{3}$/.test(hex) || /^[0-9a-fA-F]{6}$/.test(hex)) {
        return `#${hex}`;
    }

    return null;
}

function hexToRgb(hex: string): { r: number; g: number; b: number } | null {
    const parsed = parseHexColor(hex);
    if (!parsed) {
        return null;
    }

    const value = parsed.slice(1);
    const full =
        value.length === 3
            ? value
                  .split('')
                  .map((char) => `${char}${char}`)
                  .join('')
            : value;
    return {
        r: Number.parseInt(full.slice(0, 2), 16),
        g: Number.parseInt(full.slice(2, 4), 16),
        b: Number.parseInt(full.slice(4, 6), 16),
    };
}

function withAlpha(hex: string, alpha: number): string {
    const rgb = hexToRgb(hex);
    if (!rgb) {
        return hex;
    }

    return `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${alpha})`;
}

function lerpToWhite(hex: string, amount: number): string {
    const rgb = hexToRgb(hex);
    if (!rgb) {
        return hex;
    }

    const mix = (channel: number) => Math.round(channel + (255 - channel) * amount);
    return `rgb(${mix(rgb.r)}, ${mix(rgb.g)}, ${mix(rgb.b)})`;
}

function parseAllowance(raw: string): { value: string; unit: string } | null {
    const text = raw.trim();
    if (!text) {
        return null;
    }

    const match = text.match(/^(\d+(?:\.\d+)?)\s*(.*)$/);
    if (!match) {
        return { value: text, unit: '' };
    }

    return { value: match[1], unit: match[2].trim() };
}

function allowanceForProduct(totalData: string, speed: string): { value: string; unit: string } | null {
    const data = parseAllowance(totalData);
    if (data) {
        return data;
    }

    const text = speed.trim();
    if (!text) {
        return null;
    }

    if (text.toLowerCase().endsWith('mbps')) {
        const value = text.slice(0, -4).trim();
        return value ? { value, unit: 'Mbps' } : { value: 'Mbps', unit: '' };
    }

    return { value: text, unit: 'Mbps' };
}

function cardFromProduct(product: CatalogProduct, locale: PreviewLocale): CatalogCard {
    const fallbackName = catalogText(product.productName);
    const fallbackLine = catalogText(product.productLine);
    const name = textForLocale(
        locale,
        { en: product.productNameEn, my: product.productNameMy, zh: product.productNameZh },
        fallbackName,
    );
    const line = textForLocale(
        locale,
        { en: product.productLineEn, my: product.productLineMy, zh: product.productLineZh },
        fallbackLine,
    );
    const cycle = `${catalogTerm(product.monthCycle)}${catalogText(product.monthCycleUnit)}`;
    const price = formatCatalogPrice(product.productPrice);

    return {
        id: catalogText(product.productID) || `${name}-${price}`,
        title: line || name,
        price,
        period: cycle ? (cycle.startsWith('/') ? cycle : `/${cycle}`) : '',
        allowance: allowanceForProduct(catalogText(product.totalData), catalogText(product.productSpeed)),
        accent: parseHexColor(product.displayColor),
    };
}

function exampleCatalogCard(catalog: CatalogKey, locale: PreviewLocale, index: number): CatalogCard {
    const speeds = catalog === 'ftth' ? ['50', '100'] : ['12', '24'];

    return {
        id: `example-${catalog}-${index}`,
        title: `${TAB_FALLBACK_LABELS[catalog]} ${index === 0 ? 'Starter' : 'Plus'}`,
        price: index === 0 ? '10000' : '20000',
        period: { en: '/Month', my: '/လ', zh: '/月' }[locale],
        allowance: { value: speeds[index], unit: catalog === 'ftth' ? 'Mbps' : 'GB' },
        accent: null,
    };
}

function CardFonts() {
    return (
        <style>{`
            @font-face { font-family: "Plus Jakarta Sans"; src: url("/fonts/package-card/PlusJakartaSans-Regular.ttf") format("truetype"); font-weight: 400; font-style: normal; font-display: swap; }
            @font-face { font-family: "Plus Jakarta Sans"; src: url("/fonts/package-card/PlusJakartaSans-Medium.ttf") format("truetype"); font-weight: 500; font-style: normal; font-display: swap; }
            @font-face { font-family: "Plus Jakarta Sans"; src: url("/fonts/package-card/PlusJakartaSans-SemiBold.ttf") format("truetype"); font-weight: 600; font-style: normal; font-display: swap; }
            @font-face { font-family: "Plus Jakarta Sans"; src: url("/fonts/package-card/PlusJakartaSans-Bold.ttf") format("truetype"); font-weight: 700; font-style: normal; font-display: swap; }
            @font-face { font-family: "Plus Jakarta Sans"; src: url("/fonts/package-card/PlusJakartaSans-Bold.ttf") format("truetype"); font-weight: 800; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans Myanmar"; src: url("/fonts/package-card/NotoSansMyanmar-Regular.ttf") format("truetype"); font-weight: 400; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans Myanmar"; src: url("/fonts/package-card/NotoSansMyanmar-Medium.ttf") format("truetype"); font-weight: 500; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans Myanmar"; src: url("/fonts/package-card/NotoSansMyanmar-SemiBold.ttf") format("truetype"); font-weight: 600; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans Myanmar"; src: url("/fonts/package-card/NotoSansMyanmar-Bold.ttf") format("truetype"); font-weight: 700; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans Myanmar"; src: url("/fonts/package-card/NotoSansMyanmar-Bold.ttf") format("truetype"); font-weight: 800; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans SC"; src: url("/fonts/package-card/NotoSansSC-Regular.ttf") format("truetype"); font-weight: 400; font-style: normal; font-display: swap; }
            @font-face { font-family: "Noto Sans SC"; src: url("/fonts/package-card/NotoSansSC-Medium.ttf") format("truetype"); font-weight: 500; font-style: normal; font-display: swap; }
        `}</style>
    );
}

function HomeWave({ color }: { color: string }) {
    const hostRef = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });

    useEffect(() => {
        const host = hostRef.current;
        if (!host) {
            return;
        }

        const measure = () => {
            setSize({ width: host.clientWidth, height: host.clientHeight });
        };

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(host);
        return () => observer.disconnect();
    }, []);

    const { width, height } = size;

    return (
        <div ref={hostRef} className="pointer-events-none absolute inset-0">
            {width > 0 && height > 0 ? (
                <svg className="h-full w-full" viewBox={`0 0 ${width} ${height}`} aria-hidden="true">
                    <path
                        d={`M ${width * 0.38} ${height} A ${width * 0.72} ${height * 0.82} 0 0 0 ${width} ${height * 0.32} L ${width} ${height} Z`}
                        fill={color}
                    />
                </svg>
            ) : null}
        </div>
    );
}

function CardWave({ color }: { color: string }) {
    const hostRef = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });
    const gradientId = useId().replace(/:/g, '');

    useEffect(() => {
        const host = hostRef.current;
        if (!host) {
            return;
        }

        const measure = () => {
            setSize({ width: host.clientWidth, height: host.clientHeight });
        };

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(host);
        return () => observer.disconnect();
    }, []);

    const { width, height } = size;

    return (
        <div ref={hostRef} className="pointer-events-none absolute inset-0">
            {width > 0 && height > 0 ? (
                <svg className="h-full w-full" viewBox={`0 0 ${width} ${height}`} aria-hidden="true">
                    <defs>
                        <linearGradient
                            id={gradientId}
                            gradientUnits="userSpaceOnUse"
                            x1={width / 2}
                            y1={height}
                            x2={width}
                            y2={0}
                        >
                            <stop offset="0%" stopColor={color} />
                            <stop offset="100%" stopColor={lerpToWhite(color, 0.12)} />
                        </linearGradient>
                    </defs>
                    <path
                        d={`M ${width * 0.18} ${height} A ${width * 0.92} ${height * 0.58} 0 0 0 ${width} ${height * 0.48} L ${width} ${height} Z`}
                        fill={`url(#${gradientId})`}
                    />
                </svg>
            ) : null}
        </div>
    );
}

function SpeedBadge({
    value,
    unit,
    color,
    valueSize,
    unitSize,
    compact,
}: {
    value: string;
    unit: string;
    color: string;
    valueSize: number;
    unitSize: number;
    compact: boolean;
}) {
    const hostRef = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });

    useEffect(() => {
        const host = hostRef.current;
        if (!host) {
            return;
        }

        const measure = () => {
            setSize({ width: host.clientWidth, height: host.clientHeight });
        };

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(host);
        return () => observer.disconnect();
    }, [value, unit, valueSize, unitSize]);

    return (
        <div ref={hostRef} className={`relative inline-flex ${compact ? 'px-3 py-1.5' : 'px-4 py-2'}`}>
            {size.width > 0 && size.height > 0 ? (
                <svg className="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true">
                    <rect
                        x="0.5"
                        y="0.5"
                        width={Math.max(size.width - 1, 0)}
                        height={Math.max(size.height - 1, 0)}
                        rx="5.5"
                        ry="5.5"
                        fill="none"
                        stroke={withAlpha(color, 0.4)}
                        strokeWidth="1"
                        strokeDasharray="4 3"
                    />
                </svg>
            ) : null}
            <div className="relative flex items-baseline">
                <span className="leading-none" style={{ color, fontSize: valueSize, fontWeight: 800 }}>
                    {value}
                </span>
                {unit ? (
                    <span className="ml-1 leading-none" style={{ color, fontSize: unitSize, fontWeight: 700 }}>
                        {unit}
                    </span>
                ) : null}
            </div>
        </div>
    );
}

function PreviewPackageCard({
    design,
    copy,
    locale,
    card,
    promoEnabled,
    cardImage,
    cardRef,
}: {
    design: PackageCardDesign;
    copy: (typeof previewCopy)[PreviewLocale];
    locale: PreviewLocale;
    card: CatalogCard;
    promoEnabled: boolean;
    cardImage?: string | null;
    cardRef?: Ref<HTMLDivElement>;
}) {
    const promo = textForLocale(locale, design.preview.promo, '');
    const highlight = design.layout.variant === 'highlight';
    const showPromo = !highlight && promoEnabled && design.layout.showPromo && promo !== '';
    const [failedArtwork, setFailedArtwork] = useState<string | null>(null);
    const accent = card.accent ?? design.colors.accent;
    const facts = !highlight && design.layout.showFeatures
        ? (design.features ?? []).map((feature) => featureText(feature, locale)).filter((text) => text !== '')
        : [];
    const wide = design.layout.columns === 1;
    const cardWidth = design.layout.cardWidth || (wide ? 370 : 179);
    const cardHeight = design.layout.cardHeight || (wide ? 152 : 232);
    const topPromo = showPromo && design.layout.promoPosition === 'top';
    const cornerRibbon = showPromo && design.layout.promoPosition === 'left-corner';
    const ribbonLeg = Math.min(wide ? 96 : 64, cardWidth * 0.38);
    const ribbonWidth = ribbonLeg * Math.SQRT2 - 14;
    const ribbonCenter = Math.round(ribbonLeg * 0.34);
    const promoBg = design.colors.promoBg;
    const promoText = design.colors.promoText;
    const showBorder = design.layout.showBorder && design.layout.borderWidth > 0;
    const buyNowButton = design.layout.showBuyNow && design.layout.buyNowStyle === 'button';
    const buyButtonBg = accent;
    const buyButtonText = design.colors.buy;
    const buyButtonMetrics = {
        sm: { padLeft: 9, padY: 2, padRight: 2, gap: 4, circle: 13, icon: 8 },
        md: { padLeft: 11, padY: 3, padRight: 3, gap: 5, circle: 15, icon: 9 },
        lg: { padLeft: 14, padY: 4, padRight: 4, gap: 6, circle: 18, icon: 11 },
    }[design.layout.buyButtonSize ?? 'md'];
    const buyButtonBottomPadding = Math.max(38, Math.ceil(design.fonts.buy * 1.2 + buyButtonMetrics.padY * 2 + 20));
    const wideDetailsAside = cardWidth >= 250;
    const wideBuyAside = buyNowButton && cardWidth >= (facts.length > 0 ? 320 : 250);
    const wideColumns = ['minmax(0, 1fr)', wideDetailsAside && facts.length > 0 && 'minmax(0, 1.1fr)', wideBuyAside && 'auto']
        .filter(Boolean)
        .join(' ');
    const wideRows = [
        !wideDetailsAside && facts.length > 0 ? 'auto minmax(0, 1fr)' : 'minmax(0, 1fr)',
        buyNowButton && !wideBuyAside && 'auto',
    ]
        .filter(Boolean)
        .join(' ');
    const cardImageUrl = highlight ? cardImage?.trim() || null : null;
    const artworkSrc = cardImageUrl === failedArtwork ? null : cardImageUrl;
    const cardShadow =
        !highlight && design.layout.showShadow && design.layout.shadowOpacity > 0
            ? `${design.layout.shadowX}px ${design.layout.shadowY}px ${design.layout.shadowBlur}px ${design.layout.shadowSpread}px ${withAlpha(design.colors.shadow, design.layout.shadowOpacity / 100)}`
            : undefined;

    const topPromoBadge = topPromo ? (
        <div className="pointer-events-none absolute inset-x-0 top-0 z-30 flex -translate-y-1/2 justify-center px-3">
            <div
                className="max-w-full truncate px-[18px] py-[4px] text-center"
                style={{
                    backgroundColor: promoBg,
                    color: promoText,
                    fontSize: design.fonts.promo,
                    fontWeight: 700,
                    lineHeight: 1.2,
                    letterSpacing: 0.55,
                    textTransform: 'uppercase',
                    clipPath: 'polygon(0 0, 100% 0, calc(100% - 12px) 100%, 12px 100%)',
                }}
            >
                {promo}
            </div>
        </div>
    ) : null;

    const buyNowPill = !highlight && buyNowButton ? (
        <div
            className="inline-flex max-w-full items-center leading-none"
            style={{
                backgroundColor: buyButtonBg,
                color: buyButtonText,
                fontSize: design.fonts.buy,
                fontWeight: 800,
                letterSpacing: 0.6,
                fontFamily: CARD_FONT,
                borderRadius: design.layout.buyButtonRadius,
                gap: buyButtonMetrics.gap,
                paddingTop: buyButtonMetrics.padY,
                paddingBottom: buyButtonMetrics.padY,
                paddingLeft: buyButtonMetrics.padLeft,
                paddingRight: buyButtonMetrics.padRight,
            }}
        >
            <span className="truncate">{copy.buy}</span>
            <span
                className="inline-flex shrink-0 items-center justify-center rounded-full"
                style={{
                    width: buyButtonMetrics.circle,
                    height: buyButtonMetrics.circle,
                    backgroundColor: buyButtonText,
                    color: buyButtonBg,
                }}
            >
                <svg
                    viewBox="0 0 24 24"
                    style={{ width: buyButtonMetrics.icon, height: buyButtonMetrics.icon }}
                    fill="none"
                    stroke="currentColor"
                    strokeWidth={3.2}
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                >
                    <path d="M9 5l7 7-7 7" />
                </svg>
            </span>
        </div>
    ) : null;

    return (
        <div ref={cardRef} className="relative" style={{ width: cardWidth, height: cardHeight }}>
            {topPromoBadge}
            <div
                className="relative h-full w-full overflow-hidden"
                style={{
                    borderRadius: design.layout.radius,
                    backgroundColor: highlight ? '#111B3D' : design.colors.background,
                    fontFamily: CARD_FONT,
                    borderStyle: showBorder && !highlight ? design.layout.borderStyle : 'none',
                    borderWidth: showBorder && !highlight ? design.layout.borderWidth : 0,
                    borderColor: showBorder && !highlight ? design.colors.border : 'transparent',
                    boxShadow: cardShadow,
                }}
            >
                {!highlight && design.layout.showWave ? (
                    wide ? <HomeWave color={accent} /> : <CardWave color={accent} />
                ) : null}
                {highlight ? (
                    <>
                        {artworkSrc ? (
                            <img
                                src={artworkSrc}
                                alt=""
                                width={cardWidth}
                                height={cardHeight}
                                decoding="async"
                                className="absolute inset-0 size-full object-cover"
                                onError={() => setFailedArtwork(artworkSrc)}
                            />
                        ) : (
                            <div className="absolute inset-0 overflow-hidden bg-linear-to-br from-[#101936] via-indigo-800 to-sky-500">
                                <span aria-hidden="true" className="absolute -right-10 -top-20 size-52 rounded-full border border-white/25 bg-white/10" />
                                <span aria-hidden="true" className="absolute -right-16 -top-20 size-60 rounded-full border border-white/15" />
                                <div className="absolute inset-x-0 bottom-[45%] top-0 grid place-items-center">
                                    <span className="grid size-10 place-items-center rounded-xl border border-white/25 bg-white/15 text-white">
                                        <ImageIcon className="size-5" aria-hidden="true" />
                                    </span>
                                </div>
                                <span className="absolute left-2 top-2 max-w-[calc(100%-1rem)] truncate rounded-full bg-slate-950/70 px-2 py-1 text-[10px] font-semibold leading-none text-white">
                                    {copy.exampleCard}
                                </span>
                            </div>
                        )}
                        <div className="absolute inset-x-0 bottom-0 max-h-[72%] space-y-1 overflow-hidden bg-linear-to-t from-slate-950 via-slate-950/85 to-slate-950/65 px-3 py-2 text-white">
                            <div className={cn('min-w-0', wide && 'flex items-baseline justify-between gap-2')}>
                                <div
                                    className="truncate text-[12px] font-semibold leading-tight"
                                >
                                    {card.title}
                                </div>
                                <div className="flex min-w-0 items-baseline gap-1">
                                    <span
                                        className="min-w-0 truncate font-extrabold leading-none tracking-tight"
                                        style={{ fontSize: wide ? 24 : 36 }}
                                    >
                                        {card.price}
                                    </span>
                                    {card.period ? (
                                        <span
                                            className="shrink-0 text-[12px] font-semibold leading-none"
                                        >
                                            {card.period}
                                        </span>
                                    ) : null}
                                </div>
                            </div>
                            {card.allowance ? (
                                <div className="flex min-w-0 items-baseline gap-1 font-bold leading-none">
                                    <span className="truncate text-base">
                                        {card.allowance.value}
                                    </span>
                                    <span className="shrink-0 text-xs">
                                        {card.allowance.unit}
                                    </span>
                                </div>
                            ) : null}
                            <div className="truncate text-right text-[10px] font-extrabold leading-none tracking-wide">
                                {copy.buy}
                            </div>
                        </div>
                    </>
                ) : wide ? (
                    <div
                        className="relative grid h-full items-center gap-x-3 gap-y-1.5 px-3 py-3"
                        style={{
                            gridTemplateColumns: wideColumns,
                            gridTemplateRows: wideRows,
                            paddingTop: cornerRibbon ? Math.min(42, ribbonLeg * 0.55) : undefined,
                            paddingBottom: design.layout.showBuyNow && !buyNowButton ? 24 : undefined,
                        }}
                    >
                        <div className="flex min-w-0 flex-col items-start gap-1">
                            <span
                                className="max-w-full truncate rounded-[8px] px-2 py-[3px] leading-none"
                                style={{
                                    backgroundColor: withAlpha(accent, 0.12),
                                    color: accent,
                                    fontSize: design.fonts.title,
                                    fontWeight: 600,
                                }}
                            >
                                {card.title}
                            </span>
                            <div className="flex min-w-0 max-w-full items-baseline gap-1">
                                <span
                                    className="min-w-0 truncate leading-none"
                                    style={{
                                        color: accent,
                                        fontSize: design.fonts.price,
                                        fontWeight: 800,
                                        letterSpacing: -0.5,
                                    }}
                                >
                                    {card.price}
                                </span>
                                {card.period ? (
                                    <span
                                        className="shrink-0 leading-none"
                                        style={{ color: accent, fontSize: design.fonts.period, fontWeight: 700 }}
                                    >
                                        {card.period}
                                    </span>
                                ) : null}
                            </div>
                            {card.allowance ? (
                                <div
                                    className="inline-flex min-w-0 max-w-full items-baseline rounded-md border border-dashed px-1.5 py-0.5"
                                    style={{ borderColor: withAlpha(accent, 0.4), color: accent }}
                                >
                                    <span
                                        className="truncate leading-none"
                                        style={{ fontSize: design.fonts.badgeValue, fontWeight: 800 }}
                                    >
                                        {card.allowance.value}
                                    </span>
                                    {card.allowance.unit ? (
                                        <span
                                            className="ml-1 shrink-0 leading-none"
                                            style={{ fontSize: design.fonts.badgeUnit, fontWeight: 700 }}
                                        >
                                            {card.allowance.unit}
                                        </span>
                                    ) : null}
                                </div>
                            ) : null}
                        </div>
                        {facts.length > 0 ? (
                            <div
                                className={cn(
                                    'flex min-h-0 min-w-0 flex-col justify-center-safe gap-0.5 self-stretch overflow-hidden',
                                    wideDetailsAside ? 'border-l border-solid pl-3' : 'col-span-full',
                                )}
                                style={{ borderColor: withAlpha(accent, 0.2) }}
                            >
                                {facts.map((fact, index) => (
                                    <div key={`${index}:${fact}`} className="flex items-center gap-1.5">
                                        <span className="size-1 shrink-0 rounded-full" style={{ backgroundColor: accent }} />
                                        <span
                                            className="truncate"
                                            title={fact}
                                            style={{
                                                color: design.colors.feature,
                                                fontSize: design.fonts.feature,
                                                fontWeight: 500,
                                                lineHeight: 1.2,
                                            }}
                                        >
                                            {fact}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        ) : null}
                        {buyNowPill ? (
                            <div className={cn('min-w-0 max-w-full justify-self-end', !wideBuyAside && 'col-span-full')}>
                                {buyNowPill}
                            </div>
                        ) : null}
                    </div>
                ) : (
                    <div
                        className="relative flex h-full flex-col"
                        style={{
                            padding: cornerRibbon
                                ? facts.length === 0
                                    ? `${Math.max(24, ribbonLeg - 12)}px 14px ${buyNowButton ? buyButtonBottomPadding : 20}px`
                                    : `${Math.max(30, ribbonLeg - 12)}px 14px ${buyNowButton ? buyButtonBottomPadding : 26}px`
                                : facts.length === 0
                                    ? `18px 14px ${buyNowButton ? buyButtonBottomPadding : 22}px`
                                    : `24px 14px ${buyNowButton ? buyButtonBottomPadding : 30}px`,
                        }}
                    >
                        <div className="flex justify-center">
                            <span
                                className="max-w-full truncate rounded-[8px] px-2 py-[3px] text-center leading-none"
                                style={{
                                    backgroundColor: withAlpha(accent, 0.12),
                                    color: accent,
                                    fontSize: design.fonts.title,
                                    fontWeight: 600,
                                }}
                            >
                                {card.title}
                            </span>
                        </div>
                        <div className="mt-2.5 flex items-baseline justify-center">
                            <span
                                className="min-w-0 truncate leading-none"
                                style={{
                                    color: accent,
                                    fontSize: design.fonts.price,
                                    fontWeight: 800,
                                    letterSpacing: -0.8,
                                }}
                            >
                                {card.price}
                            </span>
                            {card.period ? (
                                <span
                                    className="shrink-0 leading-none"
                                    style={{
                                        color: accent,
                                        fontSize: design.fonts.period,
                                        fontWeight: 600,
                                    }}
                                >
                                    {card.period}
                                </span>
                            ) : null}
                        </div>
                        {card.allowance ? (
                            <div className={`flex justify-center ${facts.length === 0 ? 'mt-3' : 'mt-[18px]'}`}>
                                <SpeedBadge
                                    value={card.allowance.value}
                                    unit={card.allowance.unit}
                                    color={accent}
                                    valueSize={design.fonts.badgeValue}
                                    unitSize={design.fonts.badgeUnit}
                                    compact
                                />
                            </div>
                        ) : null}
                        {facts.length > 0 ? (
                            <div className="mt-5">
                                {facts.map((fact, index) => (
                                    <div key={fact} className={`flex items-center ${index > 0 ? 'mt-1.5' : ''}`}>
                                        <span
                                            className="size-1.5 shrink-0 rounded-full"
                                            style={{ backgroundColor: accent }}
                                        />
                                        <span
                                            className="ml-1.5 truncate"
                                            style={{
                                                color: design.colors.feature,
                                                fontSize: design.fonts.feature,
                                                fontWeight: 500,
                                                lineHeight: 1.2,
                                            }}
                                        >
                                            {fact}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        ) : null}
                    </div>
                )}
                {!wide && buyNowPill ? (
                    <div className="pointer-events-none absolute inset-x-0 bottom-[9px] z-10 flex justify-center px-3">
                        {buyNowPill}
                    </div>
                ) : !highlight && design.layout.showBuyNow && !buyNowButton ? (
                    <div
                        className="absolute leading-none"
                        style={{
                            right: wide ? 12 : 10,
                            bottom: wide ? 12 : 10,
                            color: design.colors.buy,
                            fontSize: design.fonts.buy,
                            fontWeight: 800,
                            letterSpacing: 0.7,
                            fontFamily: CARD_FONT,
                        }}
                    >
                        {copy.buy}
                    </div>
                ) : null}
                {cornerRibbon ? (
                    <div
                        className="pointer-events-none absolute left-0 top-0 z-20 overflow-hidden"
                        style={{
                            width: ribbonLeg,
                            height: ribbonLeg,
                            backgroundColor: promoBg,
                            clipPath: 'polygon(0 0, 100% 0, 0 100%)',
                        }}
                    >
                        <span
                            className="absolute block truncate text-center"
                            style={{
                                left: ribbonCenter,
                                top: ribbonCenter,
                                width: ribbonWidth,
                                transform: 'translate(-50%, -50%) rotate(-45deg)',
                                color: promoText,
                                fontSize: design.fonts.promo,
                                fontWeight: 700,
                                lineHeight: 1.2,
                                letterSpacing: 0.15,
                            }}
                        >
                            {promo}
                        </span>
                    </div>
                ) : null}
            </div>
        </div>
    );
}

export function PackageCardMobilePreview({
    design,
    locale,
    catalogs,
    onLocaleChange,
    pageBackgroundSrc,
    previewCatalog,
    onPreviewCatalogChange,
    focusedProductKey,
}: {
    design: PackageCardDesign;
    locale: PreviewLocale;
    catalogs: PackagePreviewCatalogs;
    onLocaleChange?: (locale: PreviewLocale) => void;
    pageBackgroundSrc?: string | null;
    previewCatalog?: CatalogKey;
    onPreviewCatalogChange?: (catalog: CatalogKey) => void;
    focusedProductKey?: string | null;
}) {
    const copy = previewCopy[locale];
    const frameWidth = IPHONE_16_PRO.screenWidth + IPHONE_16_PRO.bezel * 2;
    const [activeTabIndex, setActiveTabIndex] = useState(0);
    const cardList = useRef<HTMLDivElement>(null);
    const focusedCard = useRef<HTMLDivElement>(null);
    const tabs = design.tabs;
    const tabItems = Array.isArray(tabs.items) ? tabs.items : [];
    const visibleTabs = tabs.show
        ? tabItems.map((item, index) => ({ ...item, index })).filter((item) => item.show)
        : [];
    const activeVisibleTab = previewCatalog
        ? visibleTabs.find((tab) => tab.index === activeTabIndex && tab.catalog === previewCatalog)
            ?? visibleTabs.find((tab) => tab.catalog === previewCatalog)
        : visibleTabs.find((tab) => tab.index === activeTabIndex) ?? visibleTabs[0];
    const activeCatalog = previewCatalog ?? activeVisibleTab?.catalog ?? 'cgNet';
    const products = catalogs[activeCatalog];
    const promoProducts = design.promoProducts ?? [];
    const columns = design.layout.columns === 1 ? 1 : 2;
    const productCards = (Array.isArray(products) ? products : []).map((product) => {
        const card = cardFromProduct(product, locale);
        const productKey = `${activeCatalog}:${catalogText(product.productID)}`;

        return {
            card,
            productKey,
            promoEnabled: promoProducts.includes(productKey),
            cardImage: design.cardImages?.[productKey] ?? null,
        };
    });
    const cards = productCards.length === 0 && design.layout.variant === 'highlight'
        ? Array.from({ length: columns }, (_, index) => {
              const card = exampleCatalogCard(activeCatalog, locale, index);

              return { card, productKey: card.id, promoEnabled: false, cardImage: null };
          })
        : productCards;
    const cardWidth = design.layout.cardWidth || (columns === 1 ? 370 : 179);
    const cardHeight = design.layout.cardHeight;
    const pageBackground =
        design.layout.showPageBackground && pageBackgroundSrc && pageBackgroundSrc.trim() !== ''
            ? pageBackgroundSrc
            : null;

    useEffect(() => {
        const list = cardList.current;
        const card = focusedCard.current;

        if (!focusedProductKey || !list || !card) return;

        const viewport = list.getBoundingClientRect();
        const target = card.getBoundingClientRect();
        if (target.top < viewport.top || target.bottom > viewport.bottom) {
            list.scrollTop += target.top - viewport.top - 16;
        }
    }, [activeCatalog, cardHeight, cardWidth, columns, focusedProductKey]);

    return (
        <div className="mx-auto max-w-full" style={{ width: frameWidth }}>
            <CardFonts />
            <div
                className="relative rounded-[54px] bg-[#1C1C1E] shadow-[0_16px_40px_rgb(15_23_42/0.18)]"
                style={{ padding: IPHONE_16_PRO.bezel }}
            >
                <div
                    className="relative flex flex-col overflow-hidden rounded-[44px] bg-[#EDF1F7]"
                    style={{
                        width: IPHONE_16_PRO.screenWidth,
                        height: IPHONE_16_PRO.screenHeight,
                    }}
                >
                    <div className="relative bg-[#0100CA] text-white">
                        <div className="relative flex h-[54px] items-end justify-between px-6 pb-2 text-[12px] font-medium">
                            <span>9:41</span>
                            <span
                                className="absolute left-1/2 top-[11px] h-[28px] w-[96px] -translate-x-1/2 rounded-full bg-black"
                                aria-hidden="true"
                            />
                            <span className="tracking-tight">●●●</span>
                        </div>
                        <div className="flex h-10 items-center gap-2 px-3 pb-3 pt-1">
                            <div className="w-[86px] shrink-0" />
                            <div className="min-w-0 flex-1 truncate text-center text-[15px] font-semibold tracking-[0.15px]">
                                {copy.title}
                            </div>
                            {onLocaleChange ? (
                                <div className="flex w-[86px] shrink-0 justify-end">
                                    <div className="flex items-center rounded-full bg-white/15 p-0.5">
                                        {(['en', 'my', 'zh'] as const).map((code) => (
                                            <button
                                                key={code}
                                                type="button"
                                                onClick={() => onLocaleChange(code)}
                                                className={cn(
                                                    'flex h-6 min-w-7 items-center justify-center rounded-full px-1.5 text-[10px] font-semibold uppercase tracking-[0.08em]',
                                                    locale === code
                                                        ? 'bg-white text-[#0100CA]'
                                                        : 'text-white/80 hover:text-white',
                                                )}
                                                aria-label={code.toUpperCase()}
                                                aria-pressed={locale === code}
                                            >
                                                {code}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <div className="w-[86px] shrink-0" />
                            )}
                        </div>
                        <div className="h-6" />
                    </div>

                    <div className="relative -mt-6 flex min-h-0 flex-1 flex-col">
                        <div
                            className="relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-t-[24px] bg-[#EDF1F7] bg-cover bg-center bg-no-repeat"
                            style={pageBackground ? { backgroundImage: `url("${pageBackground}")` } : undefined}
                        >
                            {visibleTabs.length > 0 ? (
                                <div className="px-4 pt-2">
                                    <div
                                        className="flex p-1"
                                        style={{
                                            height: tabs.height,
                                            borderRadius: tabs.radius,
                                            backgroundColor: tabs.background,
                                            borderStyle: tabs.showBorder ? 'solid' : 'none',
                                            borderWidth: tabs.showBorder ? tabs.borderWidth : 0,
                                            borderColor: tabs.border,
                                        }}
                                    >
                                        {visibleTabs.map((tab) => {
                                            const selected = activeVisibleTab?.index === tab.index;
                                            const label = textForLocale(
                                                locale,
                                                tab.label,
                                                TAB_FALLBACK_LABELS[tab.catalog],
                                            );

                                            return (
                                                <button
                                                    key={`${tab.index}-${tab.catalog}`}
                                                    type="button"
                                                    aria-pressed={selected}
                                                    onClick={() => {
                                                        setActiveTabIndex(tab.index);
                                                        onPreviewCatalogChange?.(tab.catalog);
                                                    }}
                                                    className="flex min-w-0 flex-1 items-center justify-center px-1 font-medium"
                                                    style={{
                                                        borderRadius: tabs.radius,
                                                        backgroundColor: selected
                                                            ? tabs.activeBackground
                                                            : 'transparent',
                                                        color: selected ? tabs.activeText : tabs.text,
                                                        fontSize: tabs.fontSize,
                                                        lineHeight: 1.2,
                                                    }}
                                                >
                                                    <span className="truncate">{label}</span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            ) : null}

                            <div ref={cardList} key={activeCatalog} className="min-h-0 flex-1 overflow-y-auto px-4 pb-4 pt-4">
                                {cards.length > 0 ? (
                                    <div
                                        className="grid justify-center gap-x-3 gap-y-5"
                                        style={{
                                            gridTemplateColumns: `repeat(${columns}, ${cardWidth}px)`,
                                        }}
                                    >
                                        {cards.map(({ card, promoEnabled, cardImage, productKey }, index) => (
                                            <PreviewPackageCard
                                                key={`${card.id}-${index}`}
                                                design={design}
                                                copy={copy}
                                                locale={locale}
                                                card={card}
                                                promoEnabled={promoEnabled}
                                                cardImage={cardImage}
                                                cardRef={productKey === focusedProductKey ? focusedCard : undefined}
                                            />
                                        ))}
                                    </div>
                                ) : (
                                    <div className="flex h-full flex-col items-center justify-center px-6 text-center">
                                        <div className="text-[15px] font-semibold text-[#0B1220]">
                                            {copy.emptyTitle}
                                        </div>
                                        <div className="mt-1 text-[12px] text-[#616A78]">{copy.emptyBody}</div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="relative bg-white pb-5 pt-0 shadow-[0_-2px_10px_rgb(0_0_0/0.04)]">
                        <div className="absolute inset-x-0 top-0 h-px bg-[#E2E8F0]" />
                        <div className="relative mx-auto flex h-[68px] items-center">
                            <div
                                className="absolute top-[10px] h-7 w-[52px] rounded-[14px] border border-white/20 bg-[#EBEBFB]/70"
                                style={{ left: `calc((100% / 5) * 1 + ((100% / 5) - 52px) / 2)` }}
                            />
                            {NAV_ICONS.map((Icon, index) => {
                                const selected = index === 1;

                                return (
                                    <div
                                        key={copy.nav[index]}
                                        className="relative z-10 flex flex-1 flex-col items-center justify-center"
                                    >
                                        <Icon
                                            className="size-[22px]"
                                            color={selected ? '#0100CA' : '#616A78'}
                                            strokeWidth={selected ? 2.2 : 1.8}
                                        />
                                        <span
                                            className="mt-1 max-w-full truncate px-0.5 text-[12px]"
                                            style={{
                                                color: selected ? '#0100CA' : '#616A78',
                                                fontWeight: selected ? 600 : 500,
                                            }}
                                        >
                                            {copy.nav[index]}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                        <div
                            className="pointer-events-none absolute bottom-1.5 left-1/2 h-[5px] w-[108px] -translate-x-1/2 rounded-full bg-black/25"
                            aria-hidden="true"
                        />
                    </div>
                </div>
            </div>
            <p className="mt-2 text-center text-[12px] text-muted-foreground">iPhone 16 Pro · 402 × 874</p>
        </div>
    );
}
