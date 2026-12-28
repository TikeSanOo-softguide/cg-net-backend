import type { WalletAdjustFormValues } from '@/components/customer/WalletAdjustDialog';

type Translate = (key: string) => string;

type ValidatedField = Extract<keyof WalletAdjustFormValues, 'amount' | 'note'>;

export function validateWalletAdjustField(
    field: ValidatedField,
    data: WalletAdjustFormValues,
    t: Translate,
): string | undefined {
    if (field === 'amount') {
        const amountInput = data.amount.trim();
        if (!amountInput) {
            return t('customers.wallet_adjust.amount_required');
        }

        const amount = Number(amountInput);
        if (!Number.isInteger(amount)) {
            return t('customers.wallet_adjust.amount_integer');
        }
        if (amount < 1) {
            return t('customers.wallet_adjust.amount_min');
        }
        if (amount > 10000) {
            return t('customers.wallet_adjust.amount_max');
        }

        return undefined;
    }

    const note = data.note.trim();
    if (!note) {
        return t('customers.wallet_adjust.note_required');
    }
    if (Array.from(note).length > 500) {
        return t('customers.wallet_adjust.note_max');
    }

    return undefined;
}

export function validateWalletAdjustForm(
    data: WalletAdjustFormValues,
    t: Translate,
): Partial<Record<ValidatedField, string>> {
    const errors: Partial<Record<ValidatedField, string>> = {};

    (['amount', 'note'] as const).forEach((field) => {
        const message = validateWalletAdjustField(field, data, t);
        if (message) {
            errors[field] = message;
        }
    });

    return errors;
}
