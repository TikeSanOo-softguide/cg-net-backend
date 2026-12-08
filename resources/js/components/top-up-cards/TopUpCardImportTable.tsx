import { useState } from 'react';
import { router } from '@inertiajs/react';
import { BanIcon, CheckCircleIcon, EyeIcon } from 'lucide-react';
import { DataTable } from '@/components/DataTable';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { FormControl } from '@/components/ui/form-control';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Button } from '@/components/ui/button';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import type { Paginated } from '@/components/Pagination';
import { formatDate } from '@/lib/utils';
import { TopUpCardImportDialog, type TopUpCardCsvPreview } from './TopUpCardImportDialog';
import { FormField } from '../ui/form-field';
import { SearchableSelect } from '../SearchableSelect';

type BatchTableRow = {
    id: number;
    batch_no: string;
    total_value: number;
    quantity: number;
    status: string;
    expires_at: string | null;
};

type TopUpCardImportTableProps = {
    batchRows: BatchTableRow[];
    pagination?: Paginated<BatchTableRow>;
    batches: {
        id: number;
        batch_no: string;
    }[];
    batchFilter: string;
    statusFilter: string;
    onBatchChange: (value: string) => void;
    onStatusChange: (value: string) => void;
    onCheckImport: (file: File) => Promise<TopUpCardCsvPreview>;
    onImport: (file: File) => void;
    importProcessing?: boolean;
};

export function TopUpCardImportTable({
    batchRows,
    pagination,
    batches,
    batchFilter,
    statusFilter,
    onBatchChange,
    onStatusChange,
    onCheckImport,
    onImport,
    importProcessing = false,
}: TopUpCardImportTableProps) {
    const { t } = useTranslation();
    const can = useCan();

    const [importDialogOpen, setImportDialogOpen] = useState(false);
    const [blocking, setBlocking] = useState<BatchTableRow | null>(null);
    const [activating, setActivating] = useState<BatchTableRow | null>(null);
    const [activationProcessing, setActivationProcessing] = useState(false);
    const [blockProcessing, setBlockProcessing] = useState(false);

    return (
        <>
            <DataTable
                data={batchRows}
                pagination={pagination}
                suppressVisitLoading={importProcessing}
                getRowId={(row) => String(row.id)}
                showSearch={false}
                emptyLabel={t('top_up_cards.empty_table')}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <FormField
                            label={t('top_up_cards.batch_no')}
                            htmlFor="batch-filter"
                            className="w-full shrink-0 sm:w-50 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <SearchableSelect
                                id="batch-filter"
                                value={batchFilter || 'all'}
                                onValueChange={onBatchChange}
                                options={[
                                    { value: 'all', label: t('top_up_cards.office.all_batches') as string },
                                    ...batches.map((batch) => ({ value: String(batch.id), label: batch.batch_no })),
                                ]}
                                placeholder={t('top_up_cards.batch_no') as string}
                                searchPlaceholder={t('top_up_cards.batch_no') as string}
                                className="w-full"
                            />
                        </FormField>
                        <FormField
                            label={t('common.status')}
                            htmlFor="batch-status"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select value={statusFilter || 'all'} onValueChange={onStatusChange}>
                                <SelectTrigger id="batch-status" className="w-full">
                                    <SelectValue placeholder={t('common.status')} />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="all">{t('common.all')}</SelectItem>
                                    <SelectItem value="pending">{t('status.pending')}</SelectItem>
                                    <SelectItem value="active">{t('status.active')}</SelectItem>
                                    <SelectItem value="expired">{t('status.expired')}</SelectItem>
                                    <SelectItem value="blocked">{t('status.blocked')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                    </div>
                }
                alwaysShowBulkActions
                bulkActions={
                    can('top-up-cards.create') ? (
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="bg-primary text-white hover:bg-sidebar-item-hover hover:text-white [&_svg]:text-white"
                                disabled={importProcessing}
                                onClick={() => setImportDialogOpen(true)}
                            >
                                {t('top_up_cards.import_csv.label')}
                            </Button>
                        </div>
                    ) : null
                }
                columns={[
                    {
                        id: 'batch_no',
                        header: t('top_up_cards.batch_no'),
                        mobile: 'title',
                        className: 'font-mono text-[12px]',
                        cell: (row) => row.batch_no,
                    },
                    {
                        id: 'quantity',
                        header: t('top_up_cards.quantity'),
                        mobile: 'meta',
                        cell: (row) => row.quantity.toLocaleString(),
                    },
                    {
                        id: 'total_value',
                        header: t('top_up_cards.total_value'),
                        cell: (row) =>
                            t('top_up_cards.import_csv.amount_points').replace(
                                ':amount',
                                row.total_value.toLocaleString(),
                            ),
                    },
                    {
                        id: 'status',
                        header: t('common.status'),
                        mobile: 'badge',
                        cell: (row) => <StatusBadge status={row.status} />,
                    },
                    {
                        id: 'expires_at',
                        header: t('top_up_cards.expires_at'),
                        cell: (row) => formatDate(row.expires_at) ?? '—',
                    },
                ]}
                actions={(row) => (
                    <>
                        <TableActionButton
                            label={t('top_up_cards.view_cards')}
                            icon={EyeIcon}
                            onClick={() =>
                                router.get('/top-up-cards/card-import', {
                                    cards: 'all',
                                    batch: String(row.id),
                                    return_batch: batchFilter || 'all',
                                    return_status: statusFilter || 'all',
                                })
                            }
                        />
                        {can('top-up-cards.update') && row.status === 'pending' ? (
                            <TableActionButton
                                label={t('top_up_cards.activate_batch')}
                                icon={CheckCircleIcon}
                                tone="success"
                                onClick={() => setActivating(row)}
                            />
                        ) : null}
                        {can('top-up-cards.update') && row.status === 'active' ? (
                            <TableActionButton
                                label={t('top_up_cards.block_batch')}
                                icon={BanIcon}
                                tone="danger"
                                onClick={() => setBlocking(row)}
                            />
                        ) : null}
                    </>
                )}
            />

            <ConfirmDialog
                open={activating !== null}
                onOpenChange={(open) => {
                    if (!open && !activationProcessing) {
                        setActivating(null);
                    }
                }}
                title={t('top_up_cards.activate_batch_title')}
                description={t('top_up_cards.activate_batch_description')}
                confirmLabel={t('top_up_cards.activate_batch')}
                processing={activationProcessing}
                onConfirm={() => {
                    if (!activating) {
                        return;
                    }

                    router.patch(
                        `/top-up-cards/batches/${activating.id}/activate`,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setActivationProcessing(true),
                            onFinish: () => {
                                setActivationProcessing(false);
                                setActivating(null);
                            },
                        },
                    );
                }}
            />

            <ConfirmDialog
                open={blocking !== null}
                onOpenChange={(open) => {
                    if (!open && !blockProcessing) {
                        setBlocking(null);
                    }
                }}
                title={t('top_up_cards.block_batch_title')}
                description={t('top_up_cards.block_batch_description')}
                destructive
                confirmLabel={t('top_up_cards.block_batch')}
                processing={blockProcessing}
                onConfirm={() => {
                    if (!blocking) {
                        return;
                    }

                    router.patch(
                        `/top-up-cards/batches/${blocking.id}/block`,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setBlockProcessing(true),
                            onFinish: () => {
                                setBlockProcessing(false);
                                setBlocking(null);
                            },
                        },
                    );
                }}
            />

            <TopUpCardImportDialog
                open={importDialogOpen}
                onOpenChange={setImportDialogOpen}
                onCheck={onCheckImport}
                onImport={onImport}
            />
        </>
    );
}
