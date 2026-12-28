import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Ban, CalendarX, CircleAlertIcon, ClipboardCheck, CreditCard, TicketIcon, XIcon } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { BackButton } from '@/components/BackButton';
import { StatCard } from '@/components/StatCard';
import { Spinner } from '@/components/ui/spinner';
import type { Paginated } from '@/components/Pagination';
import { toast } from '@/hooks/use-toast';
import { useTranslation } from '@/hooks/useTranslation';
import type { CardHistoryFilters } from '@/lib/top-up-cards';
import { TopUpCardImportTable } from '@/components/top-up-cards/TopUpCardImportTable';
import type { TopUpCardCsvPreview } from '@/components/top-up-cards/TopUpCardImportDialog';
import { TopUpCardBatchCardsTable, type TopUpCardBatchCard } from '@/components/top-up-cards/TopUpCardBatchCardsTable';

type BatchRow = {
    id: number;
    batch_no: string;
};

type BatchTableRow = {
    id: number;
    batch_no: string;
    total_value: number;
    quantity: number;
    status: string;
    imported_at: string | null;
    expires_at: string | null;
};

type BatchDetails = {
    id: number;
    batch_no: string;
};

type ImportProgress = {
    status: 'processing' | 'completed' | 'failed' | null;
    message: string | null;
    message_replace?: Record<string, string | number>;
    total_cards: number;
    completed_cards: number;
    completed_chunks: number;
    total_chunks: number;
};

type Props = {
    batchPage: Paginated<BatchTableRow>;
    batches: BatchRow[];
    cardPage: Paginated<TopUpCardBatchCard> | null;
    cardFilters: CardHistoryFilters;
    cardAmounts: number[];
    cardOffices: { id: number; name: string; code: string }[];
    cardStats: {
        total_cards: number;
        pending_cards: number;
        active_cards: number;
        used_cards: number;
        expired_cards: number;
        blocked_cards: number;
        total_value: number;
        pending_value: number;
        active_value: number;
        used_value: number;
        expired_value: number;
        blocked_value: number;
    };
    selectedBatch: BatchDetails | null;
    canViewPins: boolean;
    returnFilters: {
        batch: string;
        status: string;
        import_from: string;
        import_to: string;
    };
    importProgress: ImportProgress | null;
    filters: {
        batch: string;
        status: string;
        import_from: string;
        import_to: string;
    };
};

type PageProps = {
    flash?: {
        import_error?: {
            title?: string;
            key: string;
            replace?: Record<string, string | number>;
        } | null;
        import_error_token?: string | null;
    };
};

type ImportError = {
    title?: string;
    key: string;
    replace?: Record<string, string | number>;
};

function visitCardImport(filters: Props['filters']) {
    router.get(
        '/top-up-cards/card-import',
        {
            batch: filters.batch,
            status: filters.status,
            import_from: filters.import_from || undefined,
            import_to: filters.import_to || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

export default function CardImportPage({
    batchPage,
    batches,
    cardPage,
    cardFilters,
    cardAmounts,
    cardOffices,
    cardStats,
    selectedBatch,
    canViewPins,
    returnFilters,
    importProgress,
    filters,
}: Props) {
    const { t } = useTranslation();
    const { flash } = usePage<PageProps>().props;
    const [importError, setImportError] = useState<ImportError | null>(null);
    const [importErrorOpen, setImportErrorOpen] = useState(false);
    const [importSubmitting, setImportSubmitting] = useState(false);
    const [batchFilter, setBatchFilter] = useState(filters.batch);
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [importFrom, setImportFrom] = useState(filters.import_from);
    const [importTo, setImportTo] = useState(filters.import_to);
    const pollInFlight = useRef(false);
    const previousImportStatus = useRef(importProgress?.status);
    const importIsProcessing = importSubmitting || importProgress?.status === 'processing';
    const batchListUrl = `/top-up-cards/card-import?${new URLSearchParams({
        batch: returnFilters.batch || 'all',
        status: returnFilters.status || 'all',
        import_from: returnFilters.import_from,
        import_to: returnFilters.import_to,
    }).toString()}`;
    const cardStatItems = [
        {
            key: 'cards.total',
            title: t('top_up_cards.total_assigned'),
            value: `${cardStats.total_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', cardStats.total_cards.toLocaleString()),
            icon: CreditCard,
        },
        {
            key: 'cards.active',
            title: t('top_up_cards.statuses.active'),
            value: `${cardStats.active_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', cardStats.active_cards.toLocaleString()),
            icon: ClipboardCheck,
        },
        {
            key: 'cards.used',
            title: t('top_up_cards.statuses.used'),
            value: `${cardStats.used_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', cardStats.used_cards.toLocaleString()),
            icon: TicketIcon,
        },
        {
            key: 'cards.expired',
            title: t('top_up_cards.statuses.expired'),
            value: `${cardStats.expired_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', cardStats.expired_cards.toLocaleString()),
            icon: CalendarX,
        },
        {
            key: 'cards.blocked',
            title: t('top_up_cards.statuses.blocked'),
            value: `${cardStats.blocked_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', cardStats.blocked_cards.toLocaleString()),
            icon: Ban,
        },
    ];
    const importErrorMessage = importError
        ? t(importError.key).replace(/:([a-z_]+)/g, (_, key: string) => String(importError.replace?.[key] ?? `:${key}`))
        : null;

    useEffect(() => {
        setBatchFilter(filters.batch);
        setStatusFilter(filters.status);
        setImportFrom(filters.import_from);
        setImportTo(filters.import_to);
    }, [filters.batch, filters.status, filters.import_from, filters.import_to]);

    useEffect(() => {
        if (flash?.import_error) {
            setImportError(flash.import_error);
            setImportErrorOpen(true);
        }
    }, [flash?.import_error_token]);

    useEffect(() => {
        const failedAfterProcessing =
            previousImportStatus.current === 'processing' && importProgress?.status === 'failed';
        const completedAfterProcessing =
            previousImportStatus.current === 'processing' && importProgress?.status === 'completed';
        previousImportStatus.current = importProgress?.status;

        if (completedAfterProcessing) {
            toast({
                variant: 'success',
                title: t('toast.success'),
                description: t('top_up_cards.imported').replace(':count', String(importProgress.total_cards)),
            });
        }

        if (failedAfterProcessing && importProgress.message) {
            setImportError({
                key: importProgress.message,
                replace: importProgress.message_replace,
            });
            setImportErrorOpen(true);
        }
    }, [importProgress?.status, importProgress?.message, importProgress?.total_cards, t]);

    useEffect(() => {
        if (importProgress?.status !== 'processing') {
            return;
        }

        const reloadImport = () => {
            if (pollInFlight.current || document.hidden) {
                return;
            }

            pollInFlight.current = true;
            let completedImport = false;
            router.reload({
                only: ['importProgress'],
                preserveUrl: true,
                onSuccess: (page) => {
                    const progress = page.props.importProgress;
                    completedImport =
                        typeof progress === 'object' &&
                        progress !== null &&
                        'status' in progress &&
                        progress.status === 'completed';
                },
                onFinish: () => {
                    pollInFlight.current = false;

                    if (completedImport) {
                        router.reload({ only: ['batchPage', 'batches'], preserveUrl: true });
                    }
                },
            });
        };

        reloadImport();
        const interval = window.setInterval(reloadImport, 1500);

        return () => {
            window.clearInterval(interval);
            pollInFlight.current = false;
        };
    }, [importProgress?.status]);

    const refreshCards = (nextBatch: string, nextStatus: string) => {
        setBatchFilter(nextBatch);
        setStatusFilter(nextStatus);
        visitCardImport({
            batch: nextBatch,
            status: nextStatus,
            import_from: importFrom,
            import_to: importTo,
        });
    };

    const refreshImportDates = (nextFrom: string, nextTo: string) => {
        setImportFrom(nextFrom);
        setImportTo(nextTo);
        visitCardImport({
            batch: batchFilter,
            status: statusFilter,
            import_from: nextFrom,
            import_to: nextTo,
        });
    };

    const importCards = (file: File) => {
        setImportSubmitting(true);
        router.post(
            '/top-up-cards/cards/import',
            {
                file,
                return: 'card-import',
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => {
                    setImportError(null);
                    setImportErrorOpen(false);
                },
                onFinish: () => {
                    setImportSubmitting(false);
                },
            },
        );
    };

    const checkImport = async (file: File): Promise<TopUpCardCsvPreview> => {
        const formData = new FormData();
        formData.append('file', file);
        const xsrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
        const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length)) : '';
        const response = await fetch('/top-up-cards/offices/validate-import', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
            },
            body: formData,
        });
        const payload = await response.json().catch(() => null);

        if (!response.ok) {
            throw payload?.error ?? { key: 'csv.import_errors.read_failed' };
        }

        return payload as TopUpCardCsvPreview;
    };

    return (
        <>
            <Head title={selectedBatch?.batch_no ?? t('menu.top_up_card_batch_import')} />
            <PageContent>
                {selectedBatch && cardPage ? (
                    <>
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                            <PageHeader
                                title={selectedBatch.batch_no}
                                description={t('top_up_cards.batch_cards_page_description')}
                            />
                            <BackButton href={batchListUrl} />
                        </div>
                        <StatCard items={cardStatItems} className="mb-3 xl:grid-cols-3" />
                        <TopUpCardBatchCardsTable
                            cards={cardPage}
                            batchId={selectedBatch.id}
                            batchNo={selectedBatch.batch_no}
                            canViewPins={canViewPins}
                            amounts={cardAmounts}
                            offices={cardOffices}
                            filters={cardFilters}
                            returnFilters={returnFilters}
                        />
                    </>
                ) : (
                    <>
                        <PageHeader />
                        {importIsProcessing ? (
                            <div
                                role="status"
                                className="mb-3 ml-auto flex w-fit max-w-full flex-wrap items-center justify-end gap-x-2 gap-y-1 border-b border-border px-1 py-2 text-right text-[14px] text-foreground"
                            >
                                <Spinner size="xs" />
                                <span className="font-semibold">
                                    {t(
                                        importSubmitting
                                            ? 'top_up_cards.import_csv.importing_csv'
                                            : 'top_up_cards.import_csv.importing',
                                    )}
                                </span>
                                {!importSubmitting &&
                                importProgress?.status === 'processing' &&
                                importProgress.total_cards > 0 ? (
                                    <>
                                        <span className="font-mono font-semibold tabular-nums text-foreground">
                                            {importProgress.completed_cards.toLocaleString()}/
                                            {importProgress.total_cards.toLocaleString()} cards
                                        </span>
                                        <span className="text-[12px] font-medium text-foreground/80">
                                            {importProgress.completed_chunks}/{importProgress.total_chunks} chunks
                                        </span>
                                    </>
                                ) : null}
                            </div>
                        ) : null}
                        <TopUpCardImportTable
                            batchRows={batchPage.data}
                            pagination={batchPage}
                            batches={batches}
                            batchFilter={batchFilter}
                            statusFilter={statusFilter}
                            importFrom={importFrom}
                            importTo={importTo}
                            importProcessing={importIsProcessing}
                            onBatchChange={(value) => refreshCards(value === 'all' ? '' : value, statusFilter)}
                            onStatusChange={(value) => refreshCards(batchFilter, value === 'all' ? '' : value)}
                            onImportDateChange={(from, to) => refreshImportDates(from, to)}
                            onCheckImport={checkImport}
                            onImport={importCards}
                        />
                    </>
                )}
            </PageContent>
            <Dialog
                open={importErrorOpen}
                onOpenChange={(open) => {
                    setImportErrorOpen(open);
                }}
            >
                <DialogContent
                    dismissOnOutsideClick
                    dismissOnEscape
                    overlayClassName="fixed inset-0 z-[100] h-dvh w-full bg-[#173236]/40 backdrop-blur-[4px]"
                    className="z-[101] w-[min(100%-2rem,520px)]"
                >
                    <DialogHeader className="text-left">
                        <DialogTitle className="flex items-center gap-2 text-danger">
                            <CircleAlertIcon className="size-5" />
                            {t(importError?.title ?? 'csv.import_errors.title')}
                        </DialogTitle>
                        <DialogDescription className="whitespace-pre-wrap text-left text-foreground">
                            {importErrorMessage}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="destructive">
                                {t('common.close')}
                            </Button>
                        </DialogClose>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
