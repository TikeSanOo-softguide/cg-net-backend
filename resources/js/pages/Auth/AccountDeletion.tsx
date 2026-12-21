import { FormEvent, useEffect } from 'react';
import { Head, useForm } from '@inertiajs/react';

import { PhoneField } from '@/components/customer/PhoneField';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { formatDateTime } from '@/lib/utils';

type DeletionStatus = {
    deletion_reference: string;
    deletion_status: string;
    deletion_requested_at?: string | null;
    deletion_completed_at?: string | null;
} | null;

type AccountDeletionProps = {
    supportPhones: string[];
    status: DeletionStatus;
    statusMissing?: boolean;
    otpSent?: boolean;
    challengeId?: string | null;
    phone?: string | null;
    notice?: string | null;
    debugOtp?: string | null;
};

export default function AccountDeletion({
    supportPhones,
    status,
    statusMissing = false,
    otpSent = false,
    challengeId = null,
    phone = null,
    notice = null,
    debugOtp = null,
}: AccountDeletionProps) {
    const { t, timezone } = useTranslation();
    const otpForm = useForm({
        phone: phone ?? '',
    });
    const deleteForm = useForm({
        phone: phone ?? '',
        challenge_id: challengeId ?? '',
        code: '',
        confirm: false,
    });

    useEffect(() => {
        if (phone) {
            otpForm.setData('phone', phone);
            deleteForm.setData('phone', phone);
        }

        if (challengeId) {
            deleteForm.setData('challenge_id', challengeId);
        }
        // Keep the hidden deletion fields aligned with the persisted OTP session.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [phone, challengeId]);

    const requestOtp = (event: FormEvent) => {
        event.preventDefault();
        otpForm.post('/account-deletion/otp');
    };

    const submitDeletion = (event: FormEvent) => {
        event.preventDefault();
        deleteForm.post('/account-deletion');
    };

    const statusLabel = (value: string) => {
        const key = `account_deletion.status_${value}`;
        const translated = t(key);

        return translated === key ? value : translated;
    };

    const errorText = (value?: string) => {
        if (!value) {
            return undefined;
        }

        return value.startsWith('account_deletion.') ? t(value) : value;
    };

    const statusMessage = (value: string) => {
        const key = `account_deletion.status_${value}_message`;
        const translated = t(key);

        return translated === key ? t('account_deletion.status_title') : translated;
    };

    const showRequestForm = status === null && !statusMissing;
    const showOtpForm = showRequestForm && otpSent && Boolean(challengeId);

    return (
        <>
            <Head title={t('account_deletion.title')} />
            <Card className="mx-auto w-full max-w-[520px]">
                <CardHeader>
                    <CardTitle>{t('account_deletion.title')}</CardTitle>
                    <CardDescription>{t('account_deletion.description')}</CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-5 text-sm leading-6">
                    {notice === 'submitted' ? (
                        <div className="rounded-md border border-success/30 bg-success/5 p-3 text-success">
                            {t('account_deletion.submitted')}
                        </div>
                    ) : null}

                    {statusMissing ? (
                        <div className="rounded-md border border-danger/30 bg-danger/5 p-3 text-danger">
                            {t('account_deletion.status_not_found')}
                        </div>
                    ) : null}

                    {status ? (
                        <div className="rounded-md border p-4">
                            <p className="font-medium">{t('account_deletion.status_title')}</p>
                            <p className="mt-2">{statusMessage(status.deletion_status)}</p>
                            <dl className="mt-3 grid gap-1">
                                <div>
                                    <dt className="inline font-medium">{t('account_deletion.reference')}: </dt>
                                    <dd className="inline break-all">{status.deletion_reference}</dd>
                                </div>
                                <div>
                                    <dt className="inline font-medium">{t('account_deletion.status')}: </dt>
                                    <dd className="inline">{statusLabel(status.deletion_status)}</dd>
                                </div>
                                {status.deletion_requested_at ? (
                                    <div>
                                        <dt className="inline font-medium">{t('account_deletion.requested_at')}: </dt>
                                        <dd className="inline">
                                            {formatDateTime(status.deletion_requested_at, false, timezone)}
                                        </dd>
                                    </div>
                                ) : null}
                                {status.deletion_completed_at ? (
                                    <div>
                                        <dt className="inline font-medium">{t('account_deletion.completed_at')}: </dt>
                                        <dd className="inline">
                                            {formatDateTime(status.deletion_completed_at, false, timezone)}
                                        </dd>
                                    </div>
                                ) : null}
                            </dl>
                        </div>
                    ) : showRequestForm ? (
                        <p>{t('account_deletion.body')}</p>
                    ) : null}

                    {notice === 'generic' ? (
                        <div className="rounded-md border p-3">{t('account_deletion.generic_notice')}</div>
                    ) : null}

                    {showRequestForm ? (
                        <>
                            <form onSubmit={requestOtp} className="flex flex-col gap-4">
                                <FormField
                                    label={t('account_deletion.phone')}
                                    htmlFor="phone"
                                    error={errorText(otpForm.errors.phone)}
                                    required
                                >
                                    <PhoneField
                                        id="phone"
                                        value={otpForm.data.phone}
                                        required
                                        invalid={Boolean(otpForm.errors.phone)}
                                        inputClassName={formControlStateClass(
                                            otpForm.errors.phone ? 'error' : 'idle',
                                        )}
                                        onChange={(nextPhone) => {
                                            otpForm.setData('phone', nextPhone);
                                            otpForm.clearErrors('phone');
                                        }}
                                    />
                                </FormField>
                                <Button type="submit" variant="primary" disabled={otpForm.processing}>
                                    {otpForm.processing ? <Spinner size="xs" className="text-current" /> : null}
                                    {t('account_deletion.send_code')}
                                </Button>
                            </form>

                            {showOtpForm ? (
                                <form onSubmit={submitDeletion} className="flex flex-col gap-4">
                                    {debugOtp ? (
                                        <p className="rounded-md border border-dashed p-3 font-medium">
                                            OTP {debugOtp}
                                        </p>
                                    ) : null}
                                    {errorText(deleteForm.errors.challenge_id) || errorText(deleteForm.errors.phone) ? (
                                        <div className="rounded-md border border-danger/30 bg-danger/5 p-3 text-danger">
                                            {errorText(deleteForm.errors.challenge_id) ??
                                                errorText(deleteForm.errors.phone)}
                                        </div>
                                    ) : null}
                                    <FormField
                                        label={t('account_deletion.verification_code')}
                                        htmlFor="code"
                                        error={errorText(deleteForm.errors.code)}
                                    >
                                        <Input
                                            id="code"
                                            value={deleteForm.data.code}
                                            onChange={(event) => {
                                                deleteForm.setData('code', event.target.value);
                                                deleteForm.clearErrors('code');
                                            }}
                                            inputMode="numeric"
                                            required
                                        />
                                    </FormField>
                                    <label className="flex items-start gap-2">
                                        <input
                                            type="checkbox"
                                            checked={deleteForm.data.confirm}
                                            onChange={(event) => {
                                                deleteForm.setData('confirm', event.target.checked);
                                                deleteForm.clearErrors('confirm');
                                            }}
                                        />
                                        <span>{t('account_deletion.confirm')}</span>
                                    </label>
                                    {deleteForm.errors.confirm ? (
                                        <p className="text-sm text-destructive">
                                            {errorText(deleteForm.errors.confirm)}
                                        </p>
                                    ) : null}
                                    <Button type="submit" variant="primary" disabled={deleteForm.processing}>
                                        {deleteForm.processing ? <Spinner size="xs" className="text-current" /> : null}
                                        {t('account_deletion.delete')}
                                    </Button>
                                </form>
                            ) : null}
                        </>
                    ) : null}

                    <div>
                        <p className="font-medium">{t('account_deletion.support')}</p>
                        {supportPhones.length === 0 ? (
                            <p>{t('account_deletion.support_empty')}</p>
                        ) : (
                            <ul className="list-disc pl-5">
                                {supportPhones.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                </CardContent>
            </Card>
        </>
    );
}
