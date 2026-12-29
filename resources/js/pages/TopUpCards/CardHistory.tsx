import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';

import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { BackButton } from '@/components/BackButton';
import type { Paginated } from '@/components/Pagination';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/useTranslation';
import { useReturnTo } from '@/hooks/useReturnTo';
import { CardHistoryFilters, type TopUpCardRow } from '@/lib/top-up-cards';
import { Ban, CalendarX, CircleDot, ClipboardCheck, CreditCard, TicketIcon } from 'lucide-react';
import { StatCard } from '@/components/StatCard';
import { TopUpCardHistoryTable, type CardHistoryExportStatus } from '@/components/top-up-cards/TopUpCardHistoryTable';

type Props = {
    cards: Paginated<TopUpCardRow>;
    canViewPins: boolean;
    amounts: string[];
    batches: {
        id: number;
        batch_no: string;
    }[];
    offices: {
        id: number;
        name: string;
        code: string;
    }[];
    filters: CardHistoryFilters;
    stats: {
        total: number;
        pending: number;
        active: number;
        used: number;
        expired: number;
        blocked: number;
        total_value: number;
        pending_value: number;
        active_value: number;
        used_value: number;
        expired_value: number;
        blocked_value: number;
    };
};

function visitIndex(filters: CardHistoryFilters, onStart?: () => void, onFinish?: () => void) {
    router.get(
        '/top-up-cards/card-history',
        {
            search: filters.search || undefined,
            status: filters.status || undefined,
            batch: filters.batch,
            amount: filters.amount || undefined,
            office: filters.office || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
            remaining: filters.remaining ? '1' : undefined,
            return_to: filters.return_to,
            sort: filters.sort || 'created_at',
            direction: filters.direction || 'desc',
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart,
            onFinish,
        },
    );
}

export default function CardHistory({ cards, batches, canViewPins, amounts, offices, stats, filters }: Props) {
    const { t } = useTranslation();
    const returnTo = useReturnTo('');
    const [search, setSearch] = useState(filters.search);
    const [tableLoading, setTableLoading] = useState(false);
    const [exportStatus, setExportStatus] = useState<CardHistoryExportStatus | null>(null);
    const debounce = useRef<number>(0);

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const cardList = [
        {
            key: 'cards.total',
            title: t('top_up_cards.total_assigned'),
            value: `${stats.total_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.total.toLocaleString()),
            icon: CreditCard,
        },
        {
            key: 'cards.active',
            title: t('top_up_cards.statuses.active'),
            value: `${stats.active_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.active.toLocaleString()),
            icon: ClipboardCheck,
        },
        {
            key: 'cards.used',
            title: t('top_up_cards.statuses.used'),
            value: `${stats.used_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.used.toLocaleString()),
            icon: TicketIcon,
        },
        {
            key: 'cards.blocked',
            title: t('top_up_cards.statuses.blocked'),
            value: `${stats.blocked_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.blocked.toLocaleString()),
            icon: Ban,
        },
        {
            key: 'cards.expired',
            title: t('top_up_cards.statuses.expired'),
            value: `${stats.expired_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.expired.toLocaleString()),
            icon: CalendarX,
        },
        {
            key: 'cards.pending',
            title: t('top_up_cards.statuses.pending'),
            value: `${stats.pending_value.toLocaleString()} Points`,
            detail: t('top_up_cards.card_count_detail').replace(':count', stats.pending.toLocaleString()),
            icon: CircleDot,
        },
    ];

    const filterTable = (next: CardHistoryFilters) => {
        visitIndex(
            next,
            () => setTableLoading(true),
            () => setTableLoading(false),
        );
    };

    return (
        <>
            <Head title={t('menu.card_history')} />
            <PageContent>
                <div className="flex items-center justify-between gap-3">
                    <PageHeader />
                    {returnTo ? <BackButton href={returnTo} /> : null}
                </div>
                <StatCard items={cardList} className="xl:grid-cols-3" />
                {exportStatus ? (
                    <div
                        role="status"
                        className="mb-3 ml-auto flex w-fit max-w-full flex-wrap items-center justify-end gap-x-2 gap-y-1 border-b border-border px-1 py-2 text-right text-[14px] text-foreground"
                    >
                        <Spinner size="xs" />
                        <span className="font-semibold">
                            {exportStatus.processing && exportStatus.total !== null
                                ? t('top_up_cards.history_export_progress')
                                      .replace(':processed', exportStatus.processed.toLocaleString())
                                      .replace(':total', exportStatus.total.toLocaleString())
                                : t('top_up_cards.history_export_processing')}
                        </span>
                    </div>
                ) : null}
                <div className="print:hidden">
                    <TopUpCardHistoryTable
                        cards={cards}
                        canViewPins={canViewPins}
                        amounts={amounts}
                        batches={batches}
                        offices={offices}
                        filters={filters}
                        search={search}
                        loading={tableLoading}
                        onExportStatusChange={setExportStatus}
                        onSearchChange={(value) => {
                            setSearch(value);
                            window.clearTimeout(debounce.current);

                            debounce.current = window.setTimeout(() => {
                                filterTable({
                                    ...filters,
                                    search: value,
                                });
                            }, 300);
                        }}
                        onFilter={filterTable}
                    />
                </div>
            </PageContent>
        </>
    );
}
