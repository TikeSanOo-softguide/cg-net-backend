import { FormEvent, useState, useEffect } from 'react';
import type { InertiaFormProps } from '@inertiajs/react';
import { FileTextIcon, CalendarClockIcon, CalendarIcon, CircleDotIcon, TypeIcon, Link2Icon } from 'lucide-react';

import { FormField } from '@/components/ui/form-field';
import { CmsFormShell } from '@/components/cms/shared/CmsFormShell';
import { SquareImageUpload } from '@/components/ui/square-image-upload';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { validatePromotion, validatePromotionField } from '@/lib/promotion-validation';
import { cn } from '@/lib/utils';

export type PromotionFormValues = {
    title_en: string;
    title_my: string;
    title_zh: string;
    description_en: string;
    description_my: string;
    description_zh: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
    slug: string;
    image: File | null;
    image_url: string | null;
};

type PromotionFormProps = {
    form: InertiaFormProps<PromotionFormValues>;
    onSubmit: (event: FormEvent) => void;
    onCancel?: () => void;
    mode?: 'create' | 'edit';
    imageUrl?: string | null;
    createdAt?: string | null;
    updatedAt?: string | null;
};

type TouchedFields = Record<keyof PromotionFormValues, boolean>;

const untouched: TouchedFields = {
    title_en: false,
    title_my: false,
    title_zh: false,
    description_en: false,
    description_my: false,
    description_zh: false,
    start_date: false,
    end_date: false,
    is_active: false,
    slug: false,
    image: false,
    image_url: false,
};

function toSlug(value: string): string {
    return value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

export function PromotionForm({
    form,
    onSubmit,
    onCancel,
    mode = 'create',
    imageUrl,
    createdAt,
    updatedAt,
}: PromotionFormProps) {
    const { t } = useTranslation();

    const [touched, setTouched] = useState<TouchedFields>(untouched);
    const [slugTouched, setSlugTouched] = useState(form.data.slug !== '');
    const [submitted, setSubmitted] = useState(false);
    const [image, setImage] = useState<File | null>(null);
    const [existingImageUrl, setExistingImageUrl] = useState(imageUrl ?? null);
    const [imageDimensions, setImageDimensions] = useState<{
        width: number;
        height: number;
    } | null>(null);

    useEffect(() => {
        if (!existingImageUrl) {
            setImageDimensions(null);
            return;
        }

        const image = new Image();
        image.onload = () => {
            setImageDimensions({
                width: image.naturalWidth,
                height: image.naturalHeight,
            });
        };

        image.src = existingImageUrl;
    }, [existingImageUrl]);

    const markTouched = (field: keyof PromotionFormValues) => {
        setTouched((current) => ({
            ...current,
            [field]: true,
        }));
    };

    const setField = <K extends keyof PromotionFormValues>(field: K, value: PromotionFormValues[K]) => {
        form.setData(field, value as never);
        form.clearErrors(field);
    };

    const fieldState = (field: keyof PromotionFormValues): 'idle' | 'error' | 'success' => {
        if (!touched[field] && !submitted) {
            return 'idle';
        }

        return form.errors[field] || validatePromotionField(field, form.data, t) ? 'error' : 'success';
    };

    const fieldError = (field: keyof PromotionFormValues): string | undefined => {
        if (!touched[field] && !submitted) {
            return undefined;
        }

        return form.errors[field] || validatePromotionField(field, form.data, t);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitted(true);
        setTouched({
            title_en: true,
            title_my: true,
            title_zh: true,
            description_en: true,
            description_my: true,
            description_zh: true,
            start_date: true,
            end_date: true,
            is_active: true,
            slug: true,
            image: true,
            image_url: true,
        });

        const errors = validatePromotion(form.data, t);
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }
        form.clearErrors();
        onSubmit(event);
    };

    const handleImageChange = (file: File | null) => {
        setImage(file);
        setField('image', file);
        markTouched('image');
        handleImageDelete(file);
    };

    const handleImageDelete = (file: File | null) => {
        if (!file) {
            setExistingImageUrl(null);
            setField('image_url', null);
        }
    };

    return (
        <CmsFormShell
            onSubmit={submit}
            onCancel={onCancel}
            processing={form.processing}
            mode={mode}
            createdAt={createdAt}
            updatedAt={updatedAt}
        >
            <div>
                <FormField
                    label={t('cms.news.title_en')}
                    htmlFor="title_en"
                    error={fieldError('title_en')}
                    required
                    icon={TypeIcon}
                    className="mb-3"
                >
                    <Input
                        id="title_en"
                        value={form.data.title_en}
                        aria-invalid={fieldState('title_en') === 'error'}
                        className={formControlStateClass(fieldState('title_en'))}
                        onBlur={() => markTouched('title_en')}
                        onChange={(event) => {
                            setField('title_en', event.target.value);
                            markTouched('title_en');
                            if (!slugTouched) {
                                setField('slug', toSlug(event.target.value));
                            }
                        }}
                    />
                </FormField>
                <FormField
                    label={t('cms.news.description_en')}
                    htmlFor="description_en"
                    error={fieldError('description_en')}
                    required
                    icon={FileTextIcon}
                    className="mb-3"
                >
                    <Textarea
                        id="description_en"
                        className={cn('h-40', formControlStateClass(fieldState('description_en')))}
                        value={form.data.description_en}
                        aria-invalid={fieldState('description_en') === 'error'}
                        onBlur={() => markTouched('description_en')}
                        onChange={(event) => {
                            setField('description_en', event.target.value);
                            markTouched('description_en');
                        }}
                    />
                </FormField>
                <FormField
                    label={t('cms.news.title_zh')}
                    htmlFor="title_zh"
                    error={fieldError('title_zh')}
                    required
                    icon={TypeIcon}
                    className="mb-3"
                >
                    <Input
                        id="title_zh"
                        value={form.data.title_zh}
                        aria-invalid={fieldState('title_zh') === 'error'}
                        className={formControlStateClass(fieldState('title_zh'))}
                        onBlur={() => markTouched('title_zh')}
                        onChange={(event) => {
                            setField('title_zh', event.target.value);
                            markTouched('title_zh');
                        }}
                    />
                </FormField>
                <FormField
                    label={t('cms.news.description_zh')}
                    htmlFor="description_zh"
                    error={fieldError('description_zh')}
                    required
                    icon={FileTextIcon}
                    className="mb-3"
                >
                    <Textarea
                        id="description_zh"
                        className={cn('h-40', formControlStateClass(fieldState('description_zh')))}
                        value={form.data.description_zh}
                        aria-invalid={fieldState('description_zh') === 'error'}
                        onBlur={() => markTouched('description_zh')}
                        onChange={(event) => {
                            setField('description_zh', event.target.value);
                            markTouched('description_zh');
                        }}
                    />
                </FormField>
                <FormField
                    label={t('cms.slug')}
                    htmlFor="slug"
                    error={fieldError('slug')}
                    icon={Link2Icon}
                    className="mb-3"
                    required
                >
                    <Input
                        id="slug"
                        value={form.data.slug ?? ''}
                        aria-invalid={fieldState('slug') === 'error'}
                        className={formControlStateClass(fieldState('slug'))}
                        onBlur={() => markTouched('slug')}
                        onChange={(event) => {
                            setField('slug', event.target.value);
                            markTouched('slug');
                        }}
                    />
                </FormField>
            </div>
            <div className="ml-3">
                <FormField
                    label={
                        <div className="flex w-full items-center justify-between border-b border-border/40 pb-3">
                            <span>{t('cms.image')}</span>
                            <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                {t('cms.news.image_size')} : 925 × 390 px
                            </span>
                        </div>
                    }
                    htmlFor="image"
                    error={fieldError('image')}
                >
                    <SquareImageUpload
                        id="image"
                        width={925}
                        aspectRatio="925 / 390"
                        value={image}
                        existingUrl={existingImageUrl}
                        className={cn('w-full', formControlStateClass(fieldState('image')))}
                        onChange={handleImageChange}
                    />
                </FormField>
                <FormField
                    label={t('cms.news.title_my')}
                    htmlFor="title_my"
                    error={fieldError('title_my')}
                    required
                    icon={TypeIcon}
                    className="mt-3"
                >
                    <Input
                        id="title_my"
                        value={form.data.title_my}
                        aria-invalid={fieldState('title_my') === 'error'}
                        className={formControlStateClass(fieldState('title_my'))}
                        onBlur={() => markTouched('title_my')}
                        onChange={(event) => {
                            setField('title_my', event.target.value);
                            markTouched('title_my');
                        }}
                    />
                </FormField>
                <FormField
                    label={t('cms.news.description_my')}
                    htmlFor="description_my"
                    error={fieldError('description_my')}
                    required
                    icon={FileTextIcon}
                    className="mt-3"
                >
                    <Textarea
                        id="description_my"
                        className={cn('h-40', formControlStateClass(fieldState('description_my')))}
                        value={form.data.description_my}
                        aria-invalid={fieldState('description_my') === 'error'}
                        onBlur={() => markTouched('description_my')}
                        onChange={(event) => {
                            setField('description_my', event.target.value);
                            markTouched('description_my');
                        }}
                    />
                </FormField>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <FormField
                        label={t('common.status')}
                        htmlFor="is_active"
                        error={fieldError('is_active')}
                        icon={CircleDotIcon}
                        className="mt-3"
                        required
                    >
                        <Select
                            value={form.data.is_active ? '1' : '0'}
                            onValueChange={(value) => {
                                setField('is_active', value === '1');
                                markTouched('is_active');
                            }}
                        >
                            <SelectTrigger
                                id="is_active"
                                className={formControlStateClass(fieldState('is_active'))}
                                aria-invalid={fieldState('is_active') === 'error'}
                            >
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value="1">{t('status.active')}</SelectItem>
                                <SelectItem value="0">{t('status.inactive')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label={t('cms.start_date')}
                        htmlFor="start_date"
                        error={fieldError('start_date')}
                        icon={CalendarIcon}
                        className="mt-3"
                    >
                        <DatePicker
                            id="start_date"
                            value={form.data.start_date ?? ''}
                            max={form.data.end_date || undefined}
                            disabled={!form.data.is_active}
                            aria-invalid={fieldState('start_date') === 'error'}
                            className={formControlStateClass(fieldState('start_date'))}
                            onBlur={() => markTouched('start_date')}
                            onChange={(value) => {
                                setField('start_date', value);
                                markTouched('start_date');
                            }}
                        />
                    </FormField>
                    <FormField
                        label={t('cms.end_date')}
                        htmlFor="end_date"
                        error={fieldError('end_date')}
                        icon={CalendarClockIcon}
                        className="mt-3"
                    >
                        <DatePicker
                            id="end_date"
                            value={form.data.end_date ?? ''}
                            min={form.data.start_date || undefined}
                            disabled={!form.data.is_active}
                            aria-invalid={fieldState('end_date') === 'error'}
                            className={formControlStateClass(fieldState('end_date'))}
                            onBlur={() => markTouched('end_date')}
                            onChange={(value) => {
                                setField('end_date', value);
                                markTouched('end_date');
                            }}
                        />
                    </FormField>
                </div>
            </div>
        </CmsFormShell>
    );
}
