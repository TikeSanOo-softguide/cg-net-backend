export type OfficeFormValues = {
    name_en: string;
    name_mm: string;
    name_zh: string;
    cd: string;
    address_en: string;
    address_mm: string;
    address_zh: string;
    latitude: string;
    longitude: string;
    phone_num1: string;
    phone_num2: string;
    phone_num3: string;
    telegram_link: string;
    wechat_link: string;
    viber_link: string;
};

type OfficeField = keyof OfficeFormValues;
type Translate = (key: string) => string;

const officePhonePattern = /^(?:\+?95-?9|09)-?[2-9](?:-?[0-9]){7,10}$/;

const fields: OfficeField[] = [
    'name_en',
    'name_mm',
    'name_zh',
    'cd',
    'address_en',
    'address_mm',
    'address_zh',
    'latitude',
    'longitude',
    'phone_num1',
    'phone_num2',
    'phone_num3',
    'telegram_link',
    'wechat_link',
    'viber_link',
];

export function validateOfficeField(field: OfficeField, data: OfficeFormValues, t: Translate): string | undefined {
    const value = data[field].trim();

    if (field === 'latitude' || field === 'longitude') {
        if (value === '') {
            return undefined;
        }

        if (!/^-?(?:\d+\.?\d*|\.\d+)$/.test(value)) {
            return t(`regions.validation.${field}_between`);
        }

        const coordinate = Number(value);
        const min = field === 'latitude' ? -90 : -180;
        const max = field === 'latitude' ? 90 : 180;
        if (!Number.isFinite(coordinate) || coordinate < min || coordinate > max) {
            return t(`regions.validation.${field}_between`);
        }

        if ((value.split('.')[1]?.length ?? 0) > 7) {
            return t(`regions.validation.${field}_decimal`);
        }

        return undefined;
    }

    if (field === 'cd') {
        if (value === '') {
            return t('top_up_cards.validation.office_cd_required');
        }
        if (!/^\d{2}$/.test(data.cd)) {
            return t('top_up_cards.validation.office_cd_invalid');
        }
        return undefined;
    }

    const isName = field.startsWith('name_');
    const isAddress = field.startsWith('address_');
    const isRequired = isName || isAddress || field === 'phone_num1';

    if (isRequired && value === '') {
        if (isName) {
            return t(`top_up_cards.validation.office_${field}_required`);
        }
        if (isAddress) {
            return t(`top_up_cards.validation.office_${field}_required`);
        }
        return t('top_up_cards.validation.office_phone_required');
    }
    if (isName && value.length > 50) {
        return t(`top_up_cards.validation.office_${field}_max`);
    }
    if (isAddress && value.length > 255) {
        return t(`top_up_cards.validation.office_${field}_max`);
    }
    if (field.startsWith('phone_num') && value.length > 16) {
        return t('top_up_cards.validation.office_phone_max');
    }
    if (field.startsWith('phone_num') && value !== '' && !officePhonePattern.test(value)) {
        return t('top_up_cards.validation.office_phone_invalid');
    }
    if (field.endsWith('_link') && value.length > 255) {
        return t('top_up_cards.validation.office_link_max');
    }

    return undefined;
}

export function validateOffice(data: OfficeFormValues, t: Translate): Partial<Record<OfficeField, string>> {
    const errors: Partial<Record<OfficeField, string>> = {};

    fields.forEach((field) => {
        const error = validateOfficeField(field, data, t);

        if (error) {
            errors[field] = error;
        }
    });

    return errors;
}
