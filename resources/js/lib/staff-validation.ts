import type { StaffFormValues } from '@/components/staff/StaffForm';

type Translate = (key: string) => string;

const usernamePattern = /^\p{L}[\p{L}\p{M}\p{N}]*(?:[ ._-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*$/u;

type StaffValidationOptions = {
    passwordRequired?: boolean;
};

export function validateStaffField(
    field: keyof StaffFormValues,
    data: StaffFormValues,
    t: Translate,
    { passwordRequired = true }: StaffValidationOptions = {},
): string | undefined {
    const username = data.username.trim();

    switch (field) {
        case 'username':
            if (username === '') {
                return t('staff.validation.username_required');
            }

            if (username.length < 3) {
                return t('staff.validation.username_min');
            }

            if (username.length > 30) {
                return t('staff.validation.name_max');
            }

            if (!usernamePattern.test(username)) {
                return t('staff.validation.username_invalid');
            }

            return undefined;
        case 'status':
            if (data.status !== 'active' && data.status !== 'inactive') {
                return t('staff.validation.status_required');
            }

            return undefined;
        case 'password':
            if (data.password === '') {
                return passwordRequired ? t('staff.validation.password_required') : undefined;
            }

            if (data.password.length < 8) {
                return t('staff.validation.password_min');
            }

            return undefined;
        case 'password_confirmation':
            if (data.password_confirmation === '') {
                return passwordRequired || data.password !== ''
                    ? t('staff.validation.password_confirmation_required')
                    : undefined;
            }

            if (data.password_confirmation !== data.password) {
                return t('staff.validation.password_confirmation_mismatch');
            }

            return undefined;
        case 'role_ids':
            if (data.role_ids.length < 1) {
                return t('staff.validation.roles_required');
            }

            return undefined;
        default:
            return undefined;
    }
}

export function validateStaff(
    data: StaffFormValues,
    t: Translate,
    options: StaffValidationOptions = {},
): Partial<Record<keyof StaffFormValues, string>> {
    const errors: Partial<Record<keyof StaffFormValues, string>> = {};

    (Object.keys(data) as (keyof StaffFormValues)[]).forEach((field) => {
        const message = validateStaffField(field, data, t, options);

        if (message) {
            errors[field] = message;
        }
    });

    return errors;
}
