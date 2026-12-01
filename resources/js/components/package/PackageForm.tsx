import { FormEvent } from 'react';
import type { InertiaFormProps } from '@inertiajs/react';
import { DollarSignIcon, NetworkIcon, PackageIcon, PercentIcon, RouterIcon, StarIcon, ZapIcon } from 'lucide-react';

import { FormActionBar } from '@/components/FormActionBar';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/useTranslation';
import { SquareImageUpload } from '../ui/square-image-upload';
import { useState } from 'react';
import {
    PACKAGE_IMAGE_WIDTH,
    PACKAGE_IMAGE_HEIGHT,
    validatePackageField,
    validatePackage,
} from '@/lib/package-validation';
import { cn } from '@/lib/utils';
import { formControlStateClass } from '@/lib/form-control';
import { StaffStatusSwitch } from '../staff/StaffStatusSwitch';

export type PackageOption = {
    id: number;
    name: string;
    name_en: string;
    name_zh: string;
    name_my: string;
    mbps: number;
    months: number;
};

export type PackageFormValues = {
    network_id: number | '';
    speed_id: number | '';
    term_id: number | '';
    price: number | string;
    image_url: File | null;
    installation_fee: number | string;
    includes_free_iptv: boolean;
    is_active: boolean;
    sort_order: number | '';
    recommended: boolean;
};

export function emptyPackageForm(): PackageFormValues {
    return {
        network_id: '',
        speed_id: '',
        term_id: '',
        price: 0,
        image_url: null,
        installation_fee: 0,
        includes_free_iptv: false,
        is_active: true,
        sort_order: 0,
        recommended: false,
    };
}

type PackageImageAction = 'keep' | 'replace' | 'remove';

type PackageFormProps = {
    form: InertiaFormProps<PackageFormValues>;
    networks: PackageOption[];
    speeds: PackageOption[];
    terms: PackageOption[];
    mode?: 'create' | 'edit';
    submitLabel?: string;
    existingImageUrl?: string | null;
    onSubmit: (event: FormEvent, imageAction?: PackageImageAction) => void;
    onCancel?: () => void;
};

export function PackageForm({
    form,
    networks,
    speeds,
    terms,
    onSubmit,
    mode = 'create',
    submitLabel,
    onCancel,
    existingImageUrl,
}: PackageFormProps) {
    const { t, locale } = useTranslation();
    const [image, setImage] = useState<File | null>(null);
    const [imageAction, setImageAction] = useState<PackageImageAction>(
        mode === 'edit' && existingImageUrl ? 'keep' : 'replace',
    );
    const [touched, setTouched] = useState<Record<keyof PackageFormValues, boolean>>({
        network_id: false,
        speed_id: false,
        term_id: false,
        price: false,
        image_url: false,
        installation_fee: false,
        includes_free_iptv: false,
        is_active: false,
        sort_order: false,
        recommended: false,
    });
    const [submitted, setSubmitted] = useState(false);
    const hasUniqueError = form.errors.network_id === 'packages.unique';

    const markTouched = (field: keyof PackageFormValues) => {
        setTouched((current) => ({ ...current, [field]: true }));
    };

    const setField = <K extends keyof PackageFormValues>(field: K, value: PackageFormValues[K]) => {
        form.setData(field, value as never);
        form.clearErrors(field);

        if (field === 'network_id' || field === 'speed_id' || field === 'term_id') {
            form.clearErrors('network_id');
        }
    };

    const fieldState = (field: keyof PackageFormValues): 'idle' | 'error' | 'success' => {
        if (!touched[field] && !submitted) {
            return 'idle';
        }
        if (field === 'image_url' && mode === 'edit' && existingImageUrl && !form.data.image_url) {
            return form.errors.image_url ? 'error' : 'success';
        }
        return form.errors[field] || validatePackageField(field, form.data, t) ? 'error' : 'success';
    };

    const fieldError = (error: string | undefined, field: keyof PackageFormValues): string | undefined => {
        if (!touched[field] && !submitted) {
            return undefined;
        }

        if (field === 'image_url' && mode === 'edit' && existingImageUrl && !form.data.image_url) {
            return form.errors.image_url;
        }

        if (field === 'price' && (String(form.data.price).length > 9 || error?.includes('999999999'))) {
            return t(`packages.validation.max`);
        }

        if (
            field === 'installation_fee' &&
            (String(form.data.installation_fee).length > 9 || error?.includes('999999999'))
        ) {
            return t('packages.validation.max');
        }

        if (field === 'sort_order' && (String(form.data.sort_order).length > 9 || error?.includes('999999999'))) {
            return t('packages.validation.max');
        }

        return form.errors[field] || validatePackageField(field, form.data, t);
    };

    const preventInvalidNumberKeys = (event: React.KeyboardEvent<HTMLInputElement>, decimal = false) => {
        if (['e', 'E', '+', '-'].includes(event.key) || (!decimal && event.key === '.')) {
            event.preventDefault();
        }
    };

    const handleNumberChange = (field: 'price' | 'installation_fee' | 'sort_order', value: string) => {
        const decimal = field === 'price' || field === 'installation_fee';
        const pattern = decimal ? /^\d*(\.\d{0,2})?$/ : /^\d*$/;

        if (!pattern.test(value)) {
            return;
        }

        const normalizedValue = value.replace(/^0+(?=\d)/, '');

        setTouched((prev) => ({
            ...prev,
            [field]: true,
        }));

        form.setData(field, normalizedValue === '' ? '' : decimal ? normalizedValue : Number(normalizedValue));
        form.clearErrors(field);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitted(true);
        setTouched({
            network_id: true,
            speed_id: true,
            term_id: true,
            price: true,
            image_url: true,
            installation_fee: true,
            includes_free_iptv: true,
            is_active: true,
            sort_order: true,
            recommended: true,
        });

        const errors = validatePackage(form.data, t);

        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }

        form.clearErrors();
        onSubmit(event, imageAction);
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5 sm:py-5">
                {form.errors.network_id === 'packages.unique' && (
                    <div className="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-600">
                        {t('packages.validation.unique')}
                    </div>
                )}
                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <FormField
                        label={t('packages.network')}
                        htmlFor="network_id"
                        error={
                            form.errors.network_id === 'packages.unique'
                                ? undefined
                                : fieldError(form.errors.network_id, 'network_id')
                        }
                        required
                        icon={NetworkIcon}
                    >
                        <Select
                            value={form.data.network_id === '' ? '' : String(form.data.network_id)}
                            onValueChange={(value) => {
                                setField('network_id', Number(value));
                                markTouched('network_id');
                            }}
                        >
                            <SelectTrigger
                                id="network_id"
                                className={cn('w-full', formControlStateClass(fieldState('network_id')))}
                                aria-invalid={Boolean(form.errors.network_id) || hasUniqueError}
                            >
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                {networks.map((network) => (
                                    <SelectItem key={network.id} value={String(network.id)}>
                                        {network[`name_${locale}`] ?? '—'}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label={t('packages.speed')}
                        htmlFor="speed_id"
                        error={fieldError(form.errors.speed_id, 'speed_id')}
                        required
                        icon={ZapIcon}
                    >
                        <Select
                            value={form.data.speed_id === '' ? '' : String(form.data.speed_id)}
                            onValueChange={(value) => {
                                setField('speed_id', Number(value));
                                markTouched('speed_id');
                            }}
                        >
                            <SelectTrigger
                                id="speed_id"
                                className={cn('w-full', formControlStateClass(fieldState('speed_id')))}
                                aria-invalid={Boolean(form.errors.speed_id) || hasUniqueError}
                            >
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                {speeds.map((speed) => (
                                    <SelectItem key={speed.id} value={String(speed.id)}>
                                        {speed.mbps} Mbps
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <div className="mb-3 grid grid-cols-2 gap-3">
                        <FormField
                            label={t('packages.term')}
                            htmlFor="term_id"
                            error={fieldError(form.errors.term_id, 'term_id')}
                            required
                            icon={RouterIcon}
                            className="sm:col-span-2"
                        >
                            <Select
                                value={form.data.term_id === '' ? '' : String(form.data.term_id)}
                                onValueChange={(value) => {
                                    setField('term_id', Number(value));
                                    markTouched('term_id');
                                }}
                            >
                                <SelectTrigger
                                    id="term_id"
                                    className={cn('w-full', formControlStateClass(fieldState('term_id')))}
                                    aria-invalid={Boolean(form.errors.term_id) || hasUniqueError}
                                >
                                    <SelectValue />
                                </SelectTrigger>

                                <SelectContent>
                                    {terms.map((term) => (
                                        <SelectItem key={term.id} value={String(term.id)}>
                                            {term.months} {t('packages.months')}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('packages.price')}
                            htmlFor="price"
                            error={fieldError(form.errors.price, 'price')}
                            required
                            icon={DollarSignIcon}
                        >
                            <Input
                                id="price"
                                type="number"
                                step="0.01"
                                value={String(form.data.price ?? '')}
                                className={cn('w-full', formControlStateClass(fieldState('price')))}
                                onKeyDown={(event) => preventInvalidNumberKeys(event, true)}
                                onChange={(event) => handleNumberChange('price', event.target.value)}
                                aria-invalid={Boolean(form.errors.price)}
                            />
                        </FormField>
                        <FormField
                            label={t('packages.installation_fee')}
                            htmlFor="installation_fee"
                            error={fieldError(form.errors.installation_fee, 'installation_fee')}
                            required
                            icon={DollarSignIcon}
                        >
                            <Input
                                id="installation_fee"
                                type="number"
                                step="0.01"
                                value={String(form.data.installation_fee ?? '')}
                                className={cn('w-full', formControlStateClass(fieldState('installation_fee')))}
                                onKeyDown={(event) => preventInvalidNumberKeys(event, true)}
                                onChange={(event) => handleNumberChange('installation_fee', event.target.value)}
                                aria-invalid={Boolean(form.errors.installation_fee)}
                            />
                        </FormField>
                        <FormField
                            label={t('cms.sort_order')}
                            htmlFor="sort_order"
                            error={fieldError(form.errors.sort_order, 'sort_order')}
                            required
                            icon={PercentIcon}
                        >
                            <Input
                                id="sort_order"
                                type="number"
                                value={String(form.data.sort_order ?? '')}
                                className={cn('w-full', formControlStateClass(fieldState('sort_order')))}
                                onKeyDown={preventInvalidNumberKeys}
                                onChange={(event) => handleNumberChange('sort_order', event.target.value)}
                                aria-invalid={Boolean(form.errors.sort_order)}
                            />
                        </FormField>
                        <FormField
                            label={t('packages.free_iptv')}
                            htmlFor="includes_free_iptv"
                            error={fieldError(form.errors.includes_free_iptv, 'includes_free_iptv')}
                            icon={PackageIcon}
                        >
                            <Select
                                value={form.data.includes_free_iptv ? 'yes' : 'no'}
                                onValueChange={(value) => {
                                    markTouched('includes_free_iptv');
                                    setField('includes_free_iptv', value === 'yes');
                                }}
                            >
                                <SelectTrigger
                                    id="includes_free_iptv"
                                    className={cn('w-full', formControlStateClass(fieldState('includes_free_iptv')))}
                                    aria-invalid={Boolean(form.errors.includes_free_iptv)}
                                >
                                    <SelectValue />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="yes">{t('packages.free')}</SelectItem>
                                    <SelectItem value="no">{t('packages.paid')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('packages.recommended')}
                            htmlFor="recommended"
                            error={fieldError(form.errors.recommended, 'recommended')}
                            icon={StarIcon}
                        >
                            <Select
                                value={form.data.recommended ? 'yes' : 'no'}
                                onValueChange={(value) => {
                                    markTouched('recommended');
                                    setField('recommended', value === 'yes');
                                }}
                            >
                                <SelectTrigger
                                    id="recommended"
                                    className={cn('w-full', formControlStateClass(fieldState('recommended')))}
                                    aria-invalid={Boolean(form.errors.recommended)}
                                >
                                    <SelectValue />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="yes">{t('packages.yes')}</SelectItem>
                                    <SelectItem value="no">{t('packages.no')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('common.status')}
                            htmlFor="staff-create-status"
                            error={fieldError(form.errors.is_active, 'is_active')}
                        >
                            <StaffStatusSwitch
                                id="staff-create-status"
                                value={form.data.is_active ? 'active' : 'inactive'}
                                onChange={(status) => {
                                    setField('is_active', status === 'active');
                                    markTouched('is_active');
                                }}
                            />
                        </FormField>
                    </div>
                    <div className="mb-3 grid grid-cols-1 gap-3">
                        <FormField
                            label={
                                <div className="flex w-full items-center justify-between border-b border-border/40 pb-3">
                                    <span>{t('cms.image')}</span>
                                    <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                        {t('cms.news.image_size')} : {PACKAGE_IMAGE_WIDTH} × {PACKAGE_IMAGE_HEIGHT} px
                                    </span>
                                </div>
                            }
                            htmlFor="package-image"
                            error={fieldError(form.errors.image_url, 'image_url')}
                            className="sm:col-span-2"
                        >
                            <div className="flex justify-center">
                                <SquareImageUpload
                                    id="package-image"
                                    width={PACKAGE_IMAGE_WIDTH}
                                    height={PACKAGE_IMAGE_HEIGHT}
                                    value={image}
                                    existingUrl={existingImageUrl}
                                    className={cn(formControlStateClass(fieldState('image_url')))}
                                    onChange={(file) => {
                                        setImage(file);
                                        setImageAction(file ? 'replace' : existingImageUrl ? 'remove' : 'replace');
                                        setField('image_url', file);
                                        markTouched('image_url');
                                    }}
                                />
                            </div>
                        </FormField>
                    </div>
                </div>
            </div>

            <FormActionBar mode={mode} onCancel={onCancel} processing={form.processing} submitLabel={submitLabel} />
        </form>
    );
}
