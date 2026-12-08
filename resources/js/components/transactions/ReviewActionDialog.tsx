import { useEffect, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { CheckCircle2Icon, RotateCcwIcon } from 'lucide-react';

import { FormActionBar } from '@/components/FormActionBar';
import { FormDialog } from '@/components/FormDialog';
import { FormField } from '@/components/ui/form-field';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { validateReviewActionForm } from '@/lib/transaction-review-validation';
import { cn } from '@/lib/utils';

export type ReviewAction = 'complete' | 'refund';
export type ReviewActionFormValues = {
    note: string;
};

type ReviewActionDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    action: ReviewAction;
    endpoint: string;
    description: string;
    onSuccess: () => void;
};

export function ReviewActionDialog({
    open,
    onOpenChange,
    action,
    endpoint,
    description,
    onSuccess,
}: ReviewActionDialogProps) {
    const { t } = useTranslation();
    const form = useForm<ReviewActionFormValues>({ note: '' });

    useEffect(() => {
        if (open) {
            form.setData('note', '');
            form.clearErrors();
        }
    }, [open]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const errors = validateReviewActionForm(form.data, t);
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }

        form.clearErrors();
        form.transform((data) => ({ ...data, note: data.note.trim() }));
        form.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onSuccess();
            },
        });
    };

    const isComplete = action === 'complete';

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={isComplete ? t('transactions.review.complete') : t('transactions.review.refund')}
            description={description}
            icon={isComplete ? CheckCircle2Icon : RotateCcwIcon}
            size="md"
        >
            <form className="flex min-h-0 flex-1 flex-col" onSubmit={submit}>
                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-5">
                    <FormField
                        label={t('transactions.review.note')}
                        htmlFor="review-action-note"
                        error={form.errors.note}
                        required
                    >
                        <Textarea
                            id="review-action-note"
                            rows={5}
                            value={form.data.note}
                            onChange={(event) => {
                                form.setData('note', event.target.value);
                                form.clearErrors('note');
                            }}
                            className={cn(formControlStateClass(form.errors.note ? 'error' : 'idle'))}
                            placeholder={t('transactions.review.note_placeholder')}
                            maxLength={500}
                        />
                    </FormField>
                </div>

                <FormActionBar
                    mode="create"
                    processing={form.processing}
                    submitLabel={isComplete ? t('transactions.review.complete') : t('transactions.review.refund')}
                    onCancel={() => onOpenChange(false)}
                />
            </form>
        </FormDialog>
    );
}
