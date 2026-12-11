import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarIcon } from 'lucide-react';

import { DataTable } from '@/components/DataTable';
import type { Paginated } from '@/components/Pagination';
import { StatusBadge } from '@/components/StatusBadge';
import { DatePicker } from '@/components/ui/date-picker';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { FormField } from '@/components/ui/form-field';
import { SearchInput } from '@/components/SearchInput';
import { SearchableSelect } from '@/components/SearchableSelect';
import { useTranslation } from '@/hooks/useTranslation';
import {
    CardHistoryFilters,
    formatTopUpAmount,
    formatTopUpDateTime,
} from '@/lib/top-up-cards';
import { formatDate } from '@/lib/utils';
import { TopUpCardPinCell } from '@/components/top-up-cards/TopUpCardPinCell';

export type TopUpCardBatchCard = {
    id: number;
    serial_no: string;
    pin: string | null;
    amount: number | string;
    status: string;
    generate_date: string | null;
    activated_at: string | null;
    expires_at: string | null;
    redeemed_at: string | null;
    redeemed_by: string | null;
    office: { name: string; code: string } | null;
};

type Props = {
    cards: Paginated<TopUpCardBatchCard>;
    batchId: number;
    batchNo: string;
    canViewPins: boolean;
    amounts: number[];
    offices: { id: number; name: string; code: string }[];
    filters: CardHistoryFilters;
    returnFilters: { batch: string; status: string };
};

export function TopUpCardBatchCardsTable({
    cards,
    batchId,
    batchNo,
    canViewPins,
    amounts,
    offices,
    filters,
    returnFilters,
}: Props) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const debounce = useRef<number>(0);

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const sortedOffices = useMemo(
        () =>
            [...offices].sort(
                (left, right) => Number(left.code) - Number(right.code) || left.name.localeCompare(right.name),
            ),
        [offices],
    );

    const onFilter = (next: CardHistoryFilters) => {
        router.get(
            '/top-up-cards/card-import',
            {
                cards: 'all',
                batch: String(batchId),
                return_batch: returnFilters.batch || 'all',
                return_status: returnFilters.status || 'all',
                search: next.search || undefined,
                status: next.status || undefined,
                amount: next.amount || undefined,
                office: next.office || undefined,
                from: next.from || undefined,
                to: next.to || undefined,
                sort: next.sort || 'created_at',
                direction: next.direction || 'desc',
                card_page: 1,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    return (
        <DataTable
            data={cards.data}
            pagination={cards}
            getRowId={(row) => String(row.id)}
            title={t('top_up_cards.batch_cards_title')}
            description={t('top_up_cards.batch_cards_description').replace(':batch', batchNo)}
            emptyLabel={t('top_up_cards.empty_table')}
            showSearch={false}
            search={search}
            onSearchChange={(value) => {
                setSearch(value);
                window.clearTimeout(debounce.current);
                debounce.current = window.setTimeout(() => {
                    onFilter({ ...filters, search: value });
                }, 300);
            }}
            loading={loading}
            sort={filters.sort}
            direction={filters.direction}
            onSort={(column) => {
                const nextDirection = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
                onFilter({ ...filters, sort: column, direction: nextDirection });
            }}
            filters={
                <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <FormField
                        label={t('top_up_cards.search_placeholder')}
                        htmlFor="batch-card-search"
                        className="mr-3 w-full shrink-0 sm:w-50"
                        labelClassName="text-[13px]"
                    >
                        <SearchInput
                            id="batch-card-search"
                            value={search}
                            onChange={(value) => {
                                setSearch(value);
                                window.clearTimeout(debounce.current);
                                debounce.current = window.setTimeout(() => {
                                    onFilter({ ...filters, search: value });
                                }, 300);
                            }}
                            placeholder={t('top_up_cards.search_placeholder')}
                            size="sm"
                        />
                    </FormField>
                    <FormField
                        label={t('top_up_cards.batch_no')}
                        htmlFor="batch-card-batch"
                        className="mr-3 w-full shrink-0 sm:w-50"
                        labelClassName="text-[13px]"
                    >
                        <SearchableSelect
                            id="batch-card-batch"
                            value={String(batchId)}
                            onValueChange={() => undefined}
                            options={[{ value: String(batchId), label: batchNo }]}
                            placeholder={t('top_up_cards.batch_no')}
                            searchPlaceholder={t('top_up_cards.batch_no') as string}
                            className="w-full"
                            disabled
                        />
                    </FormField>
                    <FormField
                        label={t('top_up_cards.point_value')}
                        htmlFor="batch-card-amount"
                        className="mr-3 w-full shrink-0 sm:w-40"
                        labelClassName="text-[13px]"
                    >
                        <Select
                            value={filters.amount || 'all'}
                            onValueChange={(value) => onFilter({ ...filters, amount: value === 'all' ? '' : value })}
                        >
                            <SelectTrigger id="batch-card-amount" className="w-full">
                                <SelectValue placeholder={t('top_up_cards.point_value')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('top_up_cards.office.all_points')}</SelectItem>
                                {amounts.map((amount) => (
                                    <SelectItem key={amount} value={String(amount)}>
                                        {formatTopUpAmount(amount)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label={t('top_up_cards.office.title')}
                        htmlFor="batch-card-office"
                        className="mr-3 w-full shrink-0 sm:w-50"
                        labelClassName="text-[13px]"
                    >
                        <Select
                            value={filters.office || 'all'}
                            onValueChange={(value) => onFilter({ ...filters, office: value === 'all' ? '' : value })}
                        >
                            <SelectTrigger id="batch-card-office" className="w-full">
                                <SelectValue placeholder={t('top_up_cards.office.all_offices')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('top_up_cards.office.all_offices')}</SelectItem>
                                {sortedOffices.map((office) => (
                                    <SelectItem key={office.id} value={String(office.id)}>
                                        {office.code} : {office.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label={t('common.status')}
                        htmlFor="batch-card-status"
                        className="mr-3 w-full shrink-0 sm:w-40"
                        labelClassName="text-[13px]"
                    >
                        <Select
                            value={filters.status || 'all'}
                            onValueChange={(value) => onFilter({ ...filters, status: value === 'all' ? '' : value })}
                        >
                            <SelectTrigger id="batch-card-status" className="w-full">
                                <SelectValue placeholder={t('top_up_cards.office.all_status')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('top_up_cards.office.all_status')}</SelectItem>
                                <SelectItem value="pending">{t('top_up_cards.statuses.pending')}</SelectItem>
                                <SelectItem value="active">{t('top_up_cards.statuses.active')}</SelectItem>
                                <SelectItem value="used">{t('top_up_cards.statuses.used')}</SelectItem>
                                <SelectItem value="blocked">{t('top_up_cards.statuses.blocked')}</SelectItem>
                                <SelectItem value="expired">{t('top_up_cards.statuses.expired')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label={t('top_up_cards.from_date')}
                        htmlFor="batch-card-from"
                        icon={CalendarIcon}
                        className="mr-3 w-full shrink-0 sm:w-40"
                        labelClassName="text-[13px]"
                    >
                        <DatePicker value={filters.from} onChange={(value) => onFilter({ ...filters, from: value })} />
                    </FormField>
                    <FormField
                        label={t('top_up_cards.to_date')}
                        htmlFor="batch-card-to"
                        icon={CalendarIcon}
                        className="mr-3 w-full shrink-0 sm:w-40"
                        labelClassName="text-[13px]"
                    >
                        <DatePicker
                            value={filters.to}
                            min={filters.from || undefined}
                            onChange={(value) => onFilter({ ...filters, to: value })}
                        />
                    </FormField>
                </div>
            }
            columns={[
                {
                    id: 'serial_no',
                    header: t('top_up_cards.serial_no'),
                    mobile: 'title',
                    className: 'font-mono text-[12px]',
                    sortable: true,
                    cell: (row) => row.serial_no,
                },
                ...(canViewPins
                    ? [
                          {
                              id: 'pin',
                              header: t('top_up_cards.pin'),
                              className: 'font-mono text-[12px] whitespace-nowrap',
                              cell: (row: TopUpCardBatchCard) => <TopUpCardPinCell id={row.id} pin={row.pin} />,
                          },
                      ]
                    : []),
                {
                    id: 'amount',
                    header: t('top_up_cards.point_value'),
                    mobile: 'meta',
                    sortable: true,
                    cell: (row) => formatTopUpAmount(row.amount),
                },
                {
                    id: 'office',
                    header: t('top_up_cards.office.title'),
                    cell: (row) => (row.office ? `${row.office.code} : ${row.office.name}` : '—'),
                },
                {
                    id: 'status',
                    header: t('common.status'),
                    mobile: 'badge',
                    sortable: true,
                    cell: (row) => (
                        <StatusBadge status={row.status} translationPrefix="top_up_cards.statuses" />
                    ),
                },
                {
                    id: 'generate_date',
                    header: t('top_up_cards.generate_date'),
                    cell: (row) => formatDate(row.generate_date) ?? '—',
                },
                {
                    id: 'activated_at',
                    header: t('top_up_cards.activated_at'),
                    cell: (row) => formatDate(row.activated_at) ?? '—',
                },
                {
                    id: 'expires_at',
                    header: t('top_up_cards.expires_at'),
                    cell: (row) => formatDate(row.expires_at) ?? '—',
                },
                {
                    id: 'redeemed_by',
                    header: t('top_up_cards.redeemed_by'),
                    cell: (row) => row.redeemed_by ?? '—',
                },
                {
                    id: 'redeemed_at',
                    header: t('top_up_cards.redeemed_at'),
                    cell: (row) => formatTopUpDateTime(row.redeemed_at),
                },
            ]}
        />
    );
}
