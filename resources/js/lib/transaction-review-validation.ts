import type { ReviewActionFormValues } from '@/components/transactions/ReviewActionDialog';

type Translate = (key: string) => string;

export function validateReviewActionField(
    field: keyof ReviewActionFormValues,
    data: ReviewActionFormValues,
    t: Translate,
): string | undefined {
    if (field === 'note') {
        const note = data.note.trim();
        if (!note) {
            return t('transactions.review.note_required');
        }
        if (note.length > 500) {
            return t('transactions.review.note_max');
        }
    }

    return undefined;
}

export function validateReviewActionForm(
    data: ReviewActionFormValues,
    t: Translate,
): Partial<Record<keyof ReviewActionFormValues, string>> {
    const errors: Partial<Record<keyof ReviewActionFormValues, string>> = {};

    (Object.keys(data) as (keyof ReviewActionFormValues)[]).forEach((field) => {
        const message = validateReviewActionField(field, data, t);
        if (message) {
            errors[field] = message;
        }
    });

    return errors;
}
