export const addonNameFields = ['name_en', 'name_my', 'name_zh'] as const;

export type AddonNameField = (typeof addonNameFields)[number];

export function validateAddonName(field: AddonNameField, value: string): string | undefined {
    if (!value.trim()) {
        return `packages.validation.${field}_required`;
    }

    if (value.length > 255) {
        return `packages.validation.${field}_max`;
    }

    return undefined;
}

export function validateAddonPrice(value: number | string): string | undefined {
    const price = String(value).trim();

    if (!price) {
        return 'packages.validation.price_required';
    }

    if (!/^-?\d+(\.\d{1,2})?$/.test(price)) {
        return 'packages.validation.price_numeric';
    }

    const numericPrice = Number(price);

    if (numericPrice < 0) {
        return 'packages.validation.price_min';
    }

    if (numericPrice > 999999999.99) {
        return 'packages.validation.price_max';
    }

    return undefined;
}

export function getAddonNameError(
    field: AddonNameField,
    value: string,
    serverError?: string,
    shouldValidate = false,
): string | undefined {
    if (serverError) {
        if (serverError.startsWith('packages.validation.')) {
            return serverError;
        }

        const normalizedError = serverError.toLowerCase();

        if (normalizedError.includes('unique') || normalizedError.includes('already been taken')) {
            return `packages.validation.${field}_unique`;
        }

        if (normalizedError.includes('required')) {
            return `packages.validation.${field}_required`;
        }

        if (normalizedError.includes('255') || normalizedError.includes('max')) {
            return `packages.validation.${field}_max`;
        }

        return serverError;
    }

    return shouldValidate ? validateAddonName(field, value) : undefined;
}

export function getAddonPriceError(
    value: number | string,
    serverError?: string,
    shouldValidate = false,
): string | undefined {
    const validationError = validateAddonPrice(value);

    if (shouldValidate && validationError) {
        return validationError;
    }

    if (serverError) {
        if (serverError.startsWith('packages.validation.')) {
            return serverError;
        }

        const normalizedError = serverError.toLowerCase();

        if (normalizedError.includes('required')) {
            return 'packages.validation.price_required';
        }

        if (normalizedError.includes('numeric') || normalizedError.includes('number')) {
            return 'packages.validation.price_numeric';
        }

        if (normalizedError.includes('min') || normalizedError.includes('at least 0')) {
            return 'packages.validation.price_min';
        }

        if (normalizedError.includes('max') || normalizedError.includes('999999999')) {
            return 'packages.validation.price_max';
        }

        return serverError;
    }

    return undefined;
}
