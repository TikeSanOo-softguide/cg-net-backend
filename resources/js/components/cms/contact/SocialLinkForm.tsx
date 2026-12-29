import { useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { LinkIcon } from 'lucide-react';

import { CmsFormShell } from '@/components/cms/shared/CmsFormShell';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/useTranslation';
import { cmsModalVisit } from '@/lib/cms-modal';
import {
    getSocialLinkValidationError,
    validateSocialLink,
    validateSocialLinkField,
} from '@/lib/social-link-validation';

export type SocialLinkItem = {
    id: number;
    platform: string;
    url: string;
    is_active: boolean;
    created_at: string | null;
    updated_at: string | null;
};

type SocialLinkFormProps = {
    item: SocialLinkItem | null;
    platforms: string[];
    onClose: () => void;
};

export type SocialLinkFormData = Pick<SocialLinkItem, 'platform' | 'url'>;

export function SocialLinkForm({ item, platforms, onClose }: SocialLinkFormProps) {
    const { t } = useTranslation();
    const form = useForm<SocialLinkFormData>({
        platform: item?.platform ?? '',
        url: item?.url ?? '',
    });
    const [submitted, setSubmitted] = useState(false);
    const [touched, setTouched] = useState<Record<keyof SocialLinkFormData, boolean>>({
        platform: false,
        url: false,
    });
    const platformOptions = item && !platforms.includes(item.platform) ? [...platforms, item.platform] : platforms;

    const markTouched = (field: keyof SocialLinkFormData) => {
        setTouched((current) => ({ ...current, [field]: true }));
    };

    const setField = (field: keyof SocialLinkFormData, value: string) => {
        form.setData(field, value);
        form.clearErrors(field);
    };

    const fieldError = (field: keyof SocialLinkFormData): string | undefined => {
        if (!touched[field] && !submitted) {
            return undefined;
        }

        return (
            getSocialLinkValidationError(form.errors[field], field, t) || validateSocialLinkField(field, form.data, t)
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitted(true);
        setTouched({ platform: true, url: true });

        const errors = validateSocialLink(form.data, t);
        if (Object.keys(errors).length > 0) {
            form.setError(errors);

            return;
        }

        form.clearErrors();

        const options = {
            ...cmsModalVisit,
            onSuccess: onClose,
        };

        if (item) {
            form.put(`/cms/social-links/${item.id}`, options);
            return;
        }

        form.post('/cms/social-links', options);
    };

    return (
        <CmsFormShell
            onSubmit={submit}
            onCancel={onClose}
            processing={form.processing}
            mode={item ? 'edit' : 'create'}
            createdAt={item?.created_at}
            updatedAt={item?.updated_at}
        >
            <FormField
                label={t('cms.contact.platform')}
                htmlFor="social-platform"
                error={fieldError('platform')}
                icon={LinkIcon}
                required
                className="sm:col-span-2"
            >
                <Select
                    value={form.data.platform}
                    onValueChange={(value) => {
                        markTouched('platform');
                        setField('platform', value);
                    }}
                >
                    <SelectTrigger id="social-platform" aria-invalid={Boolean(fieldError('platform'))}>
                        <SelectValue placeholder={t('cms.contact.select_platform')} />
                    </SelectTrigger>
                    <SelectContent>
                        {platformOptions.map((platform) => (
                            <SelectItem key={platform} value={platform}>
                                {platform}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>
            <FormField
                label={t('cms.contact.url')}
                htmlFor="social-url"
                error={fieldError('url')}
                icon={LinkIcon}
                required
                className="sm:col-span-2"
            >
                <Input
                    id="social-url"
                    type="text"
                    value={form.data.url}
                    aria-invalid={Boolean(fieldError('url'))}
                    maxLength={2048}
                    placeholder="https://example.com"
                    onBlur={() => markTouched('url')}
                    onChange={(event) => {
                        const value = event.target.value;
                        markTouched('url');
                        setField('url', value);
                    }}
                />
            </FormField>
        </CmsFormShell>
    );
}
