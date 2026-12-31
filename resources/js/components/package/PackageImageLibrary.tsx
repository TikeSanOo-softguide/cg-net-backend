import {
    ImageIcon,
    ImagePlusIcon,
    RadioTowerIcon,
    RotateCcwIcon,
    RouterIcon,
    SearchIcon,
    Trash2Icon,
    WifiIcon,
} from 'lucide-react';
import { useRef, useState } from 'react';

import type { PackagePreviewCatalogs } from '@/components/package/PackageCardMobilePreview';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/useTranslation';
import { cn } from '@/lib/utils';

type Catalog = keyof PackagePreviewCatalogs;
type Product = { key: string; name: string };
type Group = { catalog: Catalog; label: string; products: Product[] };

const categoryStyles = {
    cgNet: { icon: RadioTowerIcon, tone: 'bg-blue-50 text-blue-700' },
    ftth: { icon: WifiIcon, tone: 'bg-emerald-50 text-emerald-700' },
    cg: { icon: RouterIcon, tone: 'bg-violet-50 text-violet-700' },
};

function ImageTile({
    product,
    src,
    status,
    error,
    disabled,
    onChange,
    onUndo,
}: {
    product: Product;
    src?: string;
    status: 'pending' | 'remove' | 'saved' | 'missing';
    error?: string;
    disabled: boolean;
    onChange: (file: File | null) => void;
    onUndo: () => void;
}) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const action = t(src ? 'packages.card_templates.image_replace' : 'packages.card_templates.image_upload');
    const removeAction = t('cms.remove_image');
    const undoAction = t('packages.card_templates.image_undo');

    return (
        <article
            className={cn(
                'min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-sm',
                error && 'border-danger',
            )}
        >
            <div className="relative m-2.5 aspect-[3/2] overflow-hidden rounded-lg bg-muted">
                {src ? (
                    <img
                        src={src}
                        alt={product.name}
                        loading="lazy"
                        decoding="async"
                        className="absolute inset-0 size-full object-cover"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center bg-linear-to-br from-slate-50 to-indigo-50 dark:from-slate-900 dark:to-indigo-950">
                        <span className="flex size-11 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-sm">
                            <ImageIcon className="size-5" aria-hidden="true" />
                        </span>
                    </div>
                )}
            </div>
            <div className="space-y-2.5 px-3 pb-3">
                <div>
                    <h3 className="truncate text-[13px] font-semibold" title={product.name}>
                        {product.name}
                    </h3>
                    <span
                        className={cn(
                            'mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-medium',
                            status === 'saved' && 'bg-emerald-50 text-emerald-800',
                            (status === 'pending' || status === 'remove') && 'bg-amber-50 text-amber-900',
                            status === 'missing' && 'bg-muted text-muted-foreground',
                        )}
                    >
                        {t(`packages.card_templates.image_status.${status}`)}
                    </span>
                </div>
                <div className="flex flex-wrap gap-1.5 border-t border-border/70 pt-2.5">
                    <input
                        ref={input}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,.jpeg,.jpg,.png,.webp"
                        hidden
                        disabled={disabled}
                        onChange={(event) => {
                            const file = event.currentTarget.files?.[0];
                            event.currentTarget.value = '';
                            if (file) onChange(file);
                        }}
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        aria-label={`${action}: ${product.name}`}
                        disabled={disabled}
                        onClick={() => input.current?.click()}
                    >
                        <ImagePlusIcon className="size-3.5" />
                        {action}
                    </Button>
                    {src ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            aria-label={`${removeAction}: ${product.name}`}
                            disabled={disabled}
                            onClick={() => onChange(null)}
                        >
                            <Trash2Icon className="size-3.5 text-danger" />
                        </Button>
                    ) : status === 'remove' ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            aria-label={`${undoAction}: ${product.name}`}
                            disabled={disabled}
                            onClick={onUndo}
                        >
                            <RotateCcwIcon className="size-3.5" />
                            {undoAction}
                        </Button>
                    ) : null}
                </div>
                {error ? (
                    <p role="alert" className="text-[11px] text-danger">
                        {error}
                    </p>
                ) : null}
            </div>
        </article>
    );
}

export function PackageImageLibrary({
    groups,
    activeCatalog,
    onCatalogChange,
    savedImages,
    stagedImages,
    removedKeys,
    errors,
    disabled,
    onChange,
    onUndo,
}: {
    groups: Group[];
    activeCatalog: Catalog;
    onCatalogChange: (catalog: Catalog) => void;
    savedImages: Record<string, string>;
    stagedImages: Record<string, string>;
    removedKeys: string[];
    errors: Record<string, string>;
    disabled: boolean;
    onChange: (key: string, file: File | null) => void;
    onUndo: (key: string) => void;
}) {
    const { t } = useTranslation();
    const [search, setSearch] = useState('');
    const group = groups.find(({ catalog }) => catalog === activeCatalog);
    const query = search.trim().toLocaleLowerCase();
    const removed = new Set(removedKeys);
    const imageFor = (key: string) => (removed.has(key) ? undefined : stagedImages[key] || savedImages[key]);
    const products =
        group?.products.filter(
            (product) =>
                !query ||
                product.name.toLocaleLowerCase().includes(query) ||
                product.key.toLocaleLowerCase().includes(query),
        ) ?? [];
    const searchLabel = t('packages.card_templates.image_search');

    return (
        <div className="space-y-4">
            <div
                role="group"
                aria-label={t('packages.card_templates.card_images')}
                className="grid gap-2 sm:grid-cols-3"
            >
                {groups.map(({ catalog, label, products: items }) => {
                    const { icon: Icon, tone } = categoryStyles[catalog];
                    const active = catalog === activeCatalog;
                    const withImage = items.filter(({ key }) => imageFor(key)).length;
                    const hasError = items.some(({ key }) => errors[`card_images.${key}`]);

                    return (
                        <button
                            key={catalog}
                            type="button"
                            aria-pressed={active}
                            onClick={() => {
                                setSearch('');
                                onCatalogChange(catalog);
                            }}
                            className={cn(
                                'flex min-w-0 items-center gap-2.5 rounded-xl border bg-card p-2.5 text-left shadow-sm transition-colors focus-visible:outline-2 focus-visible:outline-primary',
                                active
                                    ? 'border-primary/50 bg-primary/5 ring-1 ring-primary/20'
                                    : 'border-border hover:border-primary/30',
                                hasError && 'border-danger/60',
                            )}
                        >
                            <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', tone)}>
                                <Icon className="size-[17px]" aria-hidden="true" />
                            </span>
                            <span className="min-w-0">
                                <span className="block truncate text-[12px] font-semibold">{label}</span>
                                <span className="block text-[11px] text-muted-foreground">
                                    <span className="tabular-nums">
                                        {withImage}/{items.length}
                                    </span>{' '}
                                    {t('packages.card_templates.images_assigned')}
                                </span>
                            </span>
                        </button>
                    );
                })}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-[11px] text-muted-foreground">{t('packages.card_templates.image_formats')}</p>
                <div className="relative w-full sm:max-w-52">
                    <SearchIcon
                        aria-hidden="true"
                        className="pointer-events-none absolute start-2.5 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        aria-label={searchLabel}
                        placeholder={searchLabel}
                        className="h-8 ps-8 text-[12px]"
                    />
                </div>
            </div>
            {products.length ? (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                    {products.map((product) => (
                        <ImageTile
                            key={product.key}
                            product={product}
                            src={imageFor(product.key)}
                            status={
                                removed.has(product.key)
                                    ? 'remove'
                                    : stagedImages[product.key]
                                      ? 'pending'
                                      : savedImages[product.key]
                                        ? 'saved'
                                        : 'missing'
                            }
                            error={errors[`card_images.${product.key}`]}
                            disabled={disabled}
                            onChange={(file) => onChange(product.key, file)}
                            onUndo={() => onUndo(product.key)}
                        />
                    ))}
                </div>
            ) : (
                <p className="rounded-xl border border-dashed border-border bg-card p-6 text-center text-xs text-muted-foreground">
                    {t(group?.products.length ? 'common.no_results' : 'packages.card_templates.card_images_empty')}
                </p>
            )}
        </div>
    );
}
