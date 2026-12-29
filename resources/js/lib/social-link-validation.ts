import type { SocialLinkFormData } from '@/components/cms/contact/SocialLinkForm';

type Translate = (key: string) => string;

export const SOCIAL_LINK_URL_MAX_LENGTH = 2048;

export function getSocialLinkValidationError(
    error: string | undefined,
    field: keyof SocialLinkFormData,
    t: Translate,
): string | undefined {
    if (!error) {
        return undefined;
    }

    const message = error.toLowerCase();
    let rule: string | undefined;

    if (message.includes('required')) {
        rule = 'required';
    } else if (
        field === 'platform' &&
        (message.includes('unique') || message.includes('already been taken') || message.includes('already been added'))
    ) {
        rule = 'unique';
    } else if (field !== 'platform' && message.includes('string')) {
        rule = 'string';
    } else if (field === 'platform' && message.includes('invalid')) {
        rule = 'invalid';
    } else if (field !== 'platform' && (
        message.includes('may not be greater than') ||
        message.includes('must not be greater than') ||
        message.includes('maximum')
    )) {
        rule = 'max';
    } else if (field === 'url' && message.includes('valid url')) {
        rule = 'invalid';
    }

    return rule ? t(`cms.contact.validation.${field}_${rule}`) : error;
}

export function validateSocialLinkField(
    field: keyof SocialLinkFormData,
    data: SocialLinkFormData,
    t: Translate,
): string | undefined {
    const value = data[field].trim();

    if (value === '') {
        return t(`cms.contact.validation.${field}_required`);
    }

    if (field === 'platform') {
        return undefined;
    }
    if (data[field].length > SOCIAL_LINK_URL_MAX_LENGTH) {
        return t(`cms.contact.validation.${field}_max`).replace(':max', String(SOCIAL_LINK_URL_MAX_LENGTH));
    }

    if (field === 'url') {
        try {
            const parsedUrl = new URL(value);
            if (!['http:', 'https:'].includes(parsedUrl.protocol) || !parsedUrl.hostname) {
                return t('cms.contact.validation.url_invalid');
            }
        } catch {
            return t('cms.contact.validation.url_invalid');
        }
    }

    return undefined;
}

export function validateSocialLink(
    data: SocialLinkFormData,
    t: Translate,
): Partial<Record<keyof SocialLinkFormData, string>> {
    const errors: Partial<Record<keyof SocialLinkFormData, string>> = {};

    (Object.keys(data) as (keyof SocialLinkFormData)[]).forEach((field) => {
        const message = validateSocialLinkField(field, data, t);

        if (message) {
            errors[field] = message;
        }
    });

    return errors;
}
