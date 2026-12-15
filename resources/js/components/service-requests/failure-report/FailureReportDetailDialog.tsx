import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import {
    Calendar1Icon,
    ClipboardListIcon,
    EyeIcon,
    FileTextIcon,
    ImageIcon,
    ImageOffIcon,
    NavigationIcon,
    PhoneIcon,
    UserIcon,
    WifiOffIcon,
} from 'lucide-react';

import { FormDialog } from '@/components/FormDialog';
import {
    ServiceRequestInfoCard,
    ServiceRequestSectionHeading,
} from '@/components/service-requests/ServiceRequestInfoCard';
import { StatusBadge } from '@/components/StatusBadge';
import { ImagePreviewModal, type ImagePreviewState } from '@/components/ui/image-preview-modal';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/useTranslation';
import { formatDate } from '@/lib/utils';
import { CopyValueButton } from '@/components/CopyValueButton';
import { REQUEST_STATUS } from '@/lib/CommonNameConst';
import { formatPhoneInternational } from '@/lib/phone';

export type FailureReportAnswer = {
    question_id?: number;
    question_en: string;
    question_my: string;
    question_zh: string;
    answer: string | string[] | null;
    answer_en?: string | string[] | null;
    answer_my?: string | string[] | null;
    answer_zh?: string | string[] | null;
};

type FailureReport = {
    id: number;
    ticket_number: string | null;
    label?: string | null;
    status: string;
    customer_name: string;
    customer_phone: string;
    service_type: string;
    broadband_account_number: string;
    account_customer: string;
    failure_type: string;
    contact_name: string;
    contact_phone: string;
    description: string;
    custom_answers: FailureReportAnswer[];
    created_at: string | null;
    admin_name: string | null;
    photos: {
        id: number;
        image_url: string;
        label: string | null;
    }[];
};

export function FailureReportDetailDialog({
    open,
    onOpenChange,
    request,
    statuses,
    canUpdate,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    request: FailureReport | null;
    statuses: string[];
    canUpdate: boolean;
}) {
    const { t, locale } = useTranslation();
    const [previewImage, setPreviewImage] = useState<ImagePreviewState | null>(null);
    const nextStatus =
        request?.status === REQUEST_STATUS.UNDER_REVIEW ? REQUEST_STATUS.APPROVED : REQUEST_STATUS.UNDER_REVIEW;
    const { data, setData, patch } = useForm({ status: nextStatus });
    const nextButton = request?.status === REQUEST_STATUS.UNDER_REVIEW ? 'approve' : 'review';
    useEffect(() => {
        if (request) {
            setData('status', nextStatus);
        }
    }, [request?.id, request?.status, statuses]);

    useEffect(() => {
        setPreviewImage(null);
    }, [open, request?.id]);

    if (!request) {
        return null;
    }

    const ticket = request.ticket_number?.trim() ?? '';
    const questionText = (answer: FailureReportAnswer) => {
        if (locale === 'my') return answer.question_my || answer.question_en;
        if (locale === 'zh') return answer.question_zh || answer.question_en;

        return answer.question_en;
    };
    const answerText = (customAnswer: FailureReportAnswer) => {
        const localizedAnswer =
            locale === 'my'
                ? customAnswer.answer_my
                : locale === 'zh'
                  ? customAnswer.answer_zh
                  : customAnswer.answer_en;
        const answer = localizedAnswer ?? customAnswer.answer;

        return Array.isArray(answer) ? answer.join(', ') || '—' : answer || '—';
    };

    const handleStatusUpdate = () => {
        if (!request || !data.status) return;

        patch(`/service-requests/failures/${request.id}/status`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('failure_reports.request_details_title')}
            description={t('failure_reports.request_details_description')}
            icon={NavigationIcon}
            size="2xl"
        >
            {request ? (
                <>
                    <div className="mt-1 space-y-4 overflow-y-auto p-2">
                        <div className="rounded-xl border border-primary/20 bg-primary/5 p-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="min-w-0 space-y-1">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t('broadband_application.ticket_number')}
                                    </p>
                                    <div className="flex min-w-0 items-center gap-1.5">
                                        <span className="break-all font-mono text-sm font-medium">{ticket || '—'}</span>
                                        {ticket && (
                                            <CopyValueButton
                                                value={ticket}
                                                label={t('broadband_application.ticket_number')}
                                            />
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-col items-start gap-2 text-xs text-muted-foreground sm:items-end">
                                    <span className="inline-flex items-center gap-1 rounded-full bg-background px-2.5 py-1 font-medium text-foreground">
                                        {['CG', 'CG Router'].includes(request.service_type?.trim() || '')
                                            ? t('broadband_application.cg_router')
                                            : request.service_type?.trim() || '—'}
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Calendar1Icon className="size-3.5" />
                                        <span className="font-medium text-foreground">
                                            {formatDate(request.created_at)}
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <ServiceRequestInfoCard
                                icon={UserIcon}
                                title={t('broadband_application.app_user')}
                                fields={[
                                    { label: t('customers.name'), value: request.customer_name },
                                    {
                                        label: t('requests.phone'),
                                        value: formatPhoneInternational(request.customer_phone),
                                        copy: request.customer_phone,
                                        copyLabel: t('requests.copy_phone'),
                                        copyFormat: 'phone',
                                        isCancelled: request.status === 'cancelled',
                                    },
                                    {
                                        label: t('requests.broadband_account'),
                                        value: request.broadband_account_number,
                                        copy: request.broadband_account_number,
                                        copyLabel: t('requests.broadband_account'),
                                    },
                                ]}
                            />
                            <ServiceRequestInfoCard
                                icon={PhoneIcon}
                                title={t('change_password.contact')}
                                fields={[
                                    { label: t('customers.name'), value: request.contact_name },
                                    {
                                        label: t('requests.phone'),
                                        value: formatPhoneInternational(request.contact_phone),
                                        copy: request.contact_phone,
                                        copyLabel: t('requests.copy_phone'),
                                        copyFormat: 'phone',
                                        isCancelled: request.status === 'cancelled',
                                    },
                                ]}
                            />
                        </div>
                        <div className="flex items-center gap-2 rounded-xl border border-border/60 bg-muted/20 px-3.5 py-3">
                            <span className="flex size-7 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                                <WifiOffIcon className="size-3.5" />
                            </span>
                            <span className="text-xs text-muted-foreground">{t('failure_report.failure_type')}:</span>
                            <span className="inline-flex items-center rounded-full bg-background px-2.5 py-1 text-sm font-medium text-foreground">
                                {t(`failure_report.${request.failure_type}`)}
                            </span>
                        </div>
                        {request.custom_answers?.length ? (
                            <div className="rounded-xl border border-border/60 bg-muted/20 p-3.5">
                                <div className="mb-2">
                                    <ServiceRequestSectionHeading
                                        icon={ClipboardListIcon}
                                        title={t('failure_questions.questions_and_answers')}
                                    />
                                </div>
                                <dl className="divide-y divide-border/50">
                                    {request.custom_answers.map((customAnswer, index) => (
                                        <div
                                            key={customAnswer.question_id ?? index}
                                            className="grid gap-1.5 py-3 first:pt-1 last:pb-1 sm:grid-cols-2 sm:gap-4"
                                        >
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                {questionText(customAnswer)}
                                            </dt>
                                            <dd className="whitespace-pre-wrap break-words text-sm text-foreground sm:text-right">
                                                {answerText(customAnswer)}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        ) : null}
                        <div className="rounded-xl border border-border/60 bg-muted/25 p-4">
                            <div className="mb-3">
                                <ServiceRequestSectionHeading icon={ImageIcon} title={t('requests.images')} />
                            </div>

                            {request.photos?.length ? (
                                <div className="flex gap-3 overflow-x-auto pb-1 scrollbar-thin">
                                    {request.photos.map((photo) => (
                                        <div
                                            key={photo.id}
                                            className="relative shrink-0 overflow-hidden rounded-lg border border-border/50 bg-background p-3 w-[250px] sm:w-[318px]"
                                        >
                                            <img
                                                src={photo.image_url}
                                                alt=""
                                                className="h-[160px] sm:h-[200px] w-full object-cover"
                                            />
                                            <div className="flex justify-end border-t border-border/40 pt-1">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setPreviewImage({
                                                            url: photo.image_url,
                                                            title: photo.label || t('requests.images'),
                                                        })
                                                    }
                                                    className="inline-flex items-center gap-1.5 rounded-md bg-background/80 px-3 py-1.5 text-xs font-medium text-primary shadow-sm transition-colors hover:bg-accent hover:underline focus:outline-none"
                                                >
                                                    <EyeIcon className="size-3.5" />
                                                    {t('cms.banner.preview') || 'Preview'}
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="flex h-24 items-center justify-center rounded-lg border border-dashed border-border/50 bg-background/40">
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <ImageOffIcon className="size-4" />
                                        <span>{t('requests.no_images') ?? 'No images available'}</span>
                                    </div>
                                </div>
                            )}
                        </div>
                        <div className="rounded-xl border border-border/60 bg-muted/20 p-3.5">
                            <div className="mb-2">
                                <ServiceRequestSectionHeading icon={FileTextIcon} title={t('failure_report.note')} />
                            </div>

                            <div className="max-h-48 overflow-y-auto rounded-lg border border-border/40 bg-background/60 px-3 py-2.5 pr-2">
                                <p className="whitespace-pre-wrap text-sm leading-6 text-foreground">
                                    {request.description || t('failure_report.no_note')}
                                </p>
                            </div>
                        </div>

                        <div className="mt-4 flex flex-col gap-2 rounded-xl border border-border/60 bg-muted/10 p-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2">
                                <span className="text-xs text-muted-foreground">{t('requests.current_status')}:</span>
                                <StatusBadge status={request.status} />
                            </div>

                            {canUpdate &&
                                request.status !== 'cancelled' &&
                                nextStatus !== REQUEST_STATUS.UNDER_REVIEW && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={handleStatusUpdate}
                                        className="h-9 px-4 text-xs font-semibold"
                                    >
                                        {t(`status.${nextButton}`)}
                                    </Button>
                                )}
                        </div>
                    </div>
                    {previewImage && (
                        <ImagePreviewModal
                            preview={previewImage}
                            previewClassName="aspect-[16/9] w-full"
                            onClose={() => setPreviewImage(null)}
                        />
                    )}
                </>
            ) : null}
        </FormDialog>
    );
}
