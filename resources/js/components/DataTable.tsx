import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    ChevronsUpDownIcon,
    DownloadIcon,
    EyeIcon,
    PlusIcon,
    Trash2Icon,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { RadialBubbleActions } from '@/components/data-table/RadialBubbleActions';
import {
    csvEscape,
    EDGE_CELL,
    EDGE_PAD,
    headerCellClass,
    toolbarFiltersWrapperClass,
} from '@/components/data-table/styles';
import { ColumnHeaderLabel, ToolbarIconButton } from '@/components/data-table/toolbar';
import { buildWindowedPaginationLinks, Pagination, type Paginated } from '@/components/Pagination';
import { SearchInput } from '@/components/SearchInput';
import { TableActionButton } from '@/components/TableActionButton';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { SpinnerOverlay } from '@/components/ui/spinner';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TableCheckbox } from '@/components/ui/table-checkbox';
import { TooltipProvider } from '@/components/ui/tooltip';
import { markDataTableVisitInitiator, useDataTableVisitLoading } from '@/hooks/useDataTableVisitLoading';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { viewPermissionForHref } from '@/lib/navigation';
import { cn } from '@/lib/utils';

export type DataTableColumn<T> = {
    id: string;
    header: string;
    cell: (row: T) => ReactNode;
    className?: string;
    headerClassName?: string;
    headerLabelClassName?: string;
    mobile?: 'image' | 'title' | 'subtitle' | 'meta' | 'badge' | false;
    searchValue?: (row: T) => string;
    sortable?: boolean;
};
type DataTableProps<T> = {
    title?: string;
    description?: string;
    titleIcon?: LucideIcon;
    data: T[];
    columns: DataTableColumn<T>[];
    getRowId: (row: T) => string;
    searchPlaceholder?: string;
    emptyLabel?: string;
    emptyStateClassName?: string;
    className?: string;
    loading?: boolean;
    suppressVisitLoading?: boolean;
    visitLoadingKey?: string;
    search?: string;
    onSearchChange?: (value: string) => void;
    filters?: ReactNode;
    sort?: string;
    direction?: 'asc' | 'desc';
    onSort?: (column: string) => void;
    pagination?: Paginated<T>;
    paginationSummary?: string;
    clientPagination?: boolean;
    clientPageSize?: number;
    href?: (row: T) => string | undefined;
    onView?: (row: T) => void;
    viewLabel?: string;
    actions?: (row: T) => ReactNode;
    directActions?: boolean;
    numbered?: boolean;
    selectable?: boolean;
    selectedIds?: string[];
    onSelectionChange?: (ids: string[]) => void;
    isRowSelectable?: (row: T) => boolean;
    onBulkDelete?: (ids: string[]) => void | Promise<unknown>;
    confirmBulkDelete?: boolean;
    bulkDeleteTitle?: string;
    bulkDeleteDescription?: string;
    bulkActions?: ReactNode;
    alwaysShowBulkActions?: boolean;
    createHref?: string;
    createLabel?: string;
    onCreate?: () => void;
    onExport?: () => void;
    showExport?: boolean;
    showSearch?: boolean;
};

export function DataTable<T>({
    title,
    description,
    titleIcon: TitleIcon,
    data,
    columns,
    getRowId,
    searchPlaceholder,
    emptyLabel,
    emptyStateClassName,
    className,
    loading = false,
    suppressVisitLoading = false,
    visitLoadingKey,
    search,
    onSearchChange,
    filters,
    sort,
    direction,
    onSort,
    pagination,
    paginationSummary,
    clientPagination = false,
    clientPageSize = 10,
    href,
    onView,
    viewLabel,
    actions,
    directActions = false,
    numbered = true,
    selectable,
    selectedIds: selectedIdsProp,
    onSelectionChange,
    isRowSelectable,
    onBulkDelete,
    confirmBulkDelete,
    bulkDeleteTitle,
    bulkDeleteDescription,
    bulkActions,
    alwaysShowBulkActions = false,
    createHref,
    createLabel,
    onCreate,
    onExport,
    showExport = false,
    showSearch = true,
}: DataTableProps<T>) {
    const { t } = useTranslation();
    const can = useCan();
    const pageUrl = usePage().url.split('?')[0];
    const viewPermission = viewPermissionForHref(pageUrl);
    const canViewAction = !viewPermission || can(viewPermission);
    const actionModule = viewPermission?.replace(/\.view$/, '');
    const canUseRowActions =
        !actionModule || can(`${actionModule}.view`) || can(`${actionModule}.update`) || can(`${actionModule}.delete`);
    const generatedTableId = useId();
    const tableId = visitLoadingKey ?? generatedTableId;
    const visitLoading = useDataTableVisitLoading(tableId);
    const [query, setQuery] = useState('');
    const [clientPage, setClientPage] = useState(1);
    const [internalSelectedIds, setInternalSelectedIds] = useState<string[]>([]);
    const noResults = emptyLabel ?? t('common.no_results');
    const searchValue = onSearchChange ? (search ?? '') : query;
    const serverDriven = Boolean(onSearchChange);
    const canSelect = selectable ?? Boolean(onBulkDelete);
    const selectedIds = onSelectionChange ? (selectedIdsProp ?? []) : internalSelectedIds;
    const setSelectedIds = onSelectionChange ?? setInternalSelectedIds;
    const shouldConfirmBulkDelete = confirmBulkDelete ?? Boolean(onBulkDelete);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const previousPageRef = useRef<number | undefined>(undefined);
    const previousPageIdsRef = useRef<string[]>([]);

    useEffect(() => {
        const currentIds = data.map(getRowId);

        if (pagination) {
            const pageChanged =
                previousPageRef.current !== undefined && previousPageRef.current !== pagination.current_page;

            if (!pageChanged && previousPageIdsRef.current.length > 0) {
                const vanished = new Set(previousPageIdsRef.current.filter((id) => !currentIds.includes(id)));

                if (vanished.size > 0) {
                    const next = selectedIds.filter((id) => !vanished.has(id));

                    if (next.length !== selectedIds.length) {
                        setSelectedIds(next);
                    }
                }
            }

            previousPageRef.current = pagination.current_page;
            previousPageIdsRef.current = currentIds;

            return;
        }

        const present = new Set(currentIds);
        const next = selectedIds.filter((id) => present.has(id));

        if (next.length !== selectedIds.length) {
            setSelectedIds(next);
        }
    }, [data, getRowId, pagination, selectedIds, setSelectedIds]);

    const rows = useMemo(() => {
        if (serverDriven) {
            return data;
        }

        const term = query.trim().toLowerCase();

        if (!term) {
            return data;
        }

        return data.filter((row) =>
            columns.some((column) => (column.searchValue?.(row) ?? '').toLowerCase().includes(term)),
        );
    }, [columns, data, query, serverDriven]);

    const useClientPagination = clientPagination && !pagination;
    const pageSize = Math.max(1, clientPageSize);
    const lastClientPage = Math.max(1, Math.ceil(rows.length / pageSize));
    const currentClientPage = Math.min(clientPage, lastClientPage);
    const clientOffset = (currentClientPage - 1) * pageSize;
    const visibleRows = useClientPagination ? rows.slice(clientOffset, clientOffset + pageSize) : rows;
    const clientPaginationMeta: Paginated<T> | undefined = useClientPagination
        ? {
              data: visibleRows,
              current_page: currentClientPage,
              last_page: lastClientPage,
              per_page: pageSize,
              total: rows.length,
              from: rows.length > 0 ? clientOffset + 1 : null,
              to: rows.length > 0 ? Math.min(clientOffset + pageSize, rows.length) : null,
              links: buildWindowedPaginationLinks(
                  currentClientPage,
                  lastClientPage,
                  t('common.previous_page'),
                  t('common.next_page'),
              ),
          }
        : undefined;
    const renderedPagination = pagination ?? clientPaginationMeta;

    const mobileImage = columns.find((column) => column.mobile === 'image');
    const mobileTitle = columns.find((column) => column.mobile === 'title');
    const mobileSubtitle = columns.find((column) => column.mobile === 'subtitle');
    const mobileMeta = columns.find((column) => column.mobile === 'meta');
    const mobileBadge = columns.find((column) => column.mobile === 'badge');
    const indexStart = pagination?.from ?? (useClientPagination ? clientOffset + 1 : 1);
    const selectableIds = rows.filter((row) => isRowSelectable?.(row) ?? true).map((row) => getRowId(row));
    const selectedOnPage = selectableIds.filter((id) => selectedIds.includes(id));
    const allSelected = selectableIds.length > 0 && selectedOnPage.length === selectableIds.length;
    const someSelected = selectedOnPage.length > 0 && !allSelected;
    const showActions = (Boolean(actions) && canUseRowActions) || ((Boolean(href) || Boolean(onView)) && canViewAction);
    const columnCount = columns.length + Number(canSelect) + Number(numbered) + Number(showActions);
    const hasSelection = selectedIds.length > 0;
    const showDelete = hasSelection && Boolean(bulkActions || onBulkDelete);
    const showBulkActions = Boolean(bulkActions) && (hasSelection || alwaysShowBulkActions);

    const renderActions = (row: T) => {
        const to = href?.(row);
        const canView = (Boolean(onView) || Boolean(to)) && canViewAction;

        if (!canView && !actions) {
            return null;
        }

        const actionContent = (
            <>
                {canView ? (
                    <TableActionButton
                        label={viewLabel ?? t('common.view')}
                        icon={EyeIcon}
                        href={onView ? undefined : to}
                        onClick={
                            onView
                                ? (event) => {
                                      event.stopPropagation();
                                      onView(row);
                                  }
                                : undefined
                        }
                    />
                ) : null}
                {actions?.(row)}
            </>
        );

        return directActions ? (
            <div className="flex items-center justify-center gap-1">{actionContent}</div>
        ) : (
            <RadialBubbleActions>{actionContent}</RadialBubbleActions>
        );
    };

    const toggleAll = () => {
        if (allSelected) {
            setSelectedIds(selectedIds.filter((id) => !selectableIds.includes(id)));

            return;
        }

        setSelectedIds([...new Set([...selectedIds, ...selectableIds])]);
    };

    const toggleRow = (id: string, enabled: boolean) => {
        if (!enabled) {
            return;
        }

        if (selectedIds.includes(id)) {
            setSelectedIds(selectedIds.filter((item) => item !== id));

            return;
        }

        setSelectedIds([...selectedIds, id]);
    };

    const requestBulkDelete = () => {
        if (!onBulkDelete || selectedIds.length === 0 || processing) {
            return;
        }

        if (shouldConfirmBulkDelete) {
            setConfirmOpen(true);

            return;
        }

        void Promise.resolve(onBulkDelete(selectedIds))
            .then(() => setSelectedIds([]))
            .catch(() => {
                // Keep the current selection when deletion fails.
            });
    };

    const runBulkDelete = async () => {
        if (!onBulkDelete || selectedIds.length === 0 || processing) {
            return;
        }

        setProcessing(true);

        try {
            await onBulkDelete(selectedIds);
            setSelectedIds([]);
        } catch {
            // Keep selection and the dialog open so the user can retry.
        } finally {
            setConfirmOpen(false);
            setProcessing(false);
        }
    };

    const exportRows = () => {
        if (onExport) {
            onExport();

            return;
        }

        const headers = [...(numbered ? [t('common.no')] : []), ...columns.map((column) => column.header)];
        const lines = rows.map((row, index) =>
            [
                ...(numbered ? [String(indexStart + index)] : []),
                ...columns.map((column) => column.searchValue?.(row) ?? ''),
            ]
                .map(csvEscape)
                .join(','),
        );
        const csv = [headers.map(csvEscape).join(','), ...lines].join('\n');
        const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'export.csv';
        link.click();
        URL.revokeObjectURL(url);
    };

    const hasToolbar =
        Boolean(title) ||
        Boolean(description) ||
        Boolean(filters) ||
        showSearch ||
        showDelete ||
        showExport ||
        Boolean(onExport) ||
        Boolean(createHref) ||
        Boolean(onCreate) ||
        showBulkActions;

    return (
        <TooltipProvider>
            <Card
                onPointerDownCapture={() => markDataTableVisitInitiator(tableId)}
                onFocusCapture={() => markDataTableVisitInitiator(tableId)}
                className={cn(
                    'relative flex h-full min-h-0 flex-col gap-0 overflow-hidden border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]',
                    className,
                )}
            >
                {hasToolbar ? (
                    <CardHeader className={cn('flex flex-col gap-2.5 py-3', EDGE_PAD)}>
                        {title ? (
                            <CardTitle className="flex items-center gap-2 text-[13px] font-semibold tracking-tight sm:text-sm">
                                {TitleIcon ? (
                                    <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-[7px] bg-primary/10 text-primary">
                                        <TitleIcon className="size-3.5" strokeWidth={1.85} />
                                    </span>
                                ) : null}
                                {title}
                            </CardTitle>
                        ) : null}
                        {description ? <CardDescription>{description}</CardDescription> : null}
                        <div className="flex w-full min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <div
                                className={cn(
                                    'flex min-w-0 flex-1 flex-col gap-2 px-0 py-0 sm:flex-row sm:flex-wrap sm:items-center sm:px-1 sm:py-1',
                                    toolbarFiltersWrapperClass,
                                )}
                            >
                                {filters}
                                {showSearch ? (
                                    <SearchInput
                                        value={searchValue}
                                        onChange={(value) => {
                                            if (value.length > 1000) return;
                                            if (!onSearchChange) {
                                                setClientPage(1);
                                            }

                                            (onSearchChange ?? setQuery)(value);
                                        }}
                                        placeholder={searchPlaceholder ?? t('common.search')}
                                        size="sm"
                                        className="w-full sm:max-w-64"
                                    />
                                ) : null}
                            </div>
                            <div className="flex shrink-0 items-center justify-end gap-2">
                                {showDelete || showBulkActions ? (
                                    <>
                                        {showDelete ? (
                                            <span className="inline-flex h-8 items-center rounded-[6px] bg-primary/12 px-2.5 text-[10px] font-semibold tabular-nums text-primary">
                                                {t('common.selected_count').replace(
                                                    ':count',
                                                    String(selectedIds.length),
                                                )}
                                            </span>
                                        ) : null}
                                        {bulkActions ?? (
                                            <ToolbarIconButton
                                                label={t('common.delete')}
                                                icon={Trash2Icon}
                                                tone="danger"
                                                prominent
                                                disabled={processing}
                                                onClick={requestBulkDelete}
                                            />
                                        )}
                                        <span className="mx-0.5 hidden h-6 w-px bg-border sm:block" aria-hidden />
                                    </>
                                ) : null}
                                {showExport || onExport ? (
                                    <ToolbarIconButton
                                        label={t('common.export')}
                                        icon={DownloadIcon}
                                        prominent
                                        onClick={exportRows}
                                    />
                                ) : null}
                                {createHref || onCreate ? (
                                    <ToolbarIconButton
                                        label={createLabel ?? t('common.create')}
                                        icon={PlusIcon}
                                        prominent
                                        href={onCreate ? undefined : createHref}
                                        onClick={onCreate}
                                    />
                                ) : null}
                            </div>
                        </div>
                    </CardHeader>
                ) : null}
                <CardContent className="flex min-h-0 flex-1 flex-col px-0 pb-0">
                    <div className={cn(EDGE_PAD, 'min-h-0 flex-1 pb-3')}>
                        <div className="flex h-full min-h-0 flex-col overflow-hidden bg-transparent">
                            <div className="hidden min-h-0 flex-1 overflow-x-auto sm:block">
                                <Table>
                                    <TableHeader className="bg-transparent">
                                        <TableRow className="border-b border-border hover:bg-transparent">
                                            {canSelect ? (
                                                <TableHead className={cn(headerCellClass, EDGE_CELL, 'w-10 pr-0')}>
                                                    <TableCheckbox
                                                        checked={allSelected}
                                                        indeterminate={someSelected}
                                                        disabled={selectableIds.length === 0}
                                                        label={t('permissions.select_all')}
                                                        onChange={toggleAll}
                                                    />
                                                </TableHead>
                                            ) : null}
                                            {numbered ? (
                                                <TableHead
                                                    className={cn(
                                                        headerCellClass,
                                                        EDGE_CELL,
                                                        'w-12',
                                                        canSelect && 'pl-3',
                                                    )}
                                                >
                                                    <ColumnHeaderLabel label={t('common.no')} />
                                                </TableHead>
                                            ) : null}
                                            {columns.map((column) => {
                                                const label = (
                                                    <ColumnHeaderLabel
                                                        label={column.header}
                                                        className={column.headerLabelClassName}
                                                    />
                                                );

                                                return (
                                                    <TableHead
                                                        key={column.id}
                                                        className={cn(
                                                            headerCellClass,
                                                            EDGE_CELL,
                                                            column.headerClassName,
                                                        )}
                                                    >
                                                        {column.sortable && onSort ? (
                                                            <button
                                                                type="button"
                                                                className="inline-flex items-center gap-1.5 rounded-md py-0.5"
                                                                onClick={() => onSort(column.id)}
                                                            >
                                                                {label}
                                                                {sort === column.id ? (
                                                                    direction === 'asc' ? (
                                                                        <ArrowUpIcon className="size-3.5 text-muted-foreground group-hover/head:text-primary" />
                                                                    ) : (
                                                                        <ArrowDownIcon className="size-3.5 text-muted-foreground group-hover/head:text-primary" />
                                                                    )
                                                                ) : (
                                                                    <ChevronsUpDownIcon className="size-3.5 text-muted-foreground opacity-40 group-hover/head:text-primary group-hover/head:opacity-100" />
                                                                )}
                                                            </button>
                                                        ) : (
                                                            <ColumnHeaderLabel
                                                                label={column.header}
                                                                className={column.headerLabelClassName}
                                                            />
                                                        )}
                                                    </TableHead>
                                                );
                                            })}
                                            {showActions ? (
                                                <TableHead
                                                    className={cn(headerCellClass, EDGE_CELL, 'w-px text-center')}
                                                >
                                                    <ColumnHeaderLabel
                                                        label={t('common.actions')}
                                                        className="justify-center"
                                                    />
                                                </TableHead>
                                            ) : null}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {visibleRows.length === 0 ? (
                                            <TableRow className="hover:bg-transparent">
                                                <TableCell
                                                    colSpan={columnCount}
                                                    className={cn(EDGE_CELL, 'h-20 text-center', emptyStateClassName)}
                                                >
                                                    <p className="text-sm font-medium text-foreground">{noResults}</p>
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            visibleRows.map((row, index) => {
                                                const id = getRowId(row);
                                                const enabled = isRowSelectable?.(row) ?? true;
                                                const selected = selectedIds.includes(id);

                                                return (
                                                    <TableRow key={id} data-state={selected ? 'selected' : undefined}>
                                                        {canSelect ? (
                                                            <TableCell className={cn(EDGE_CELL, 'w-10 pr-0')}>
                                                                <TableCheckbox
                                                                    checked={selected}
                                                                    disabled={!enabled}
                                                                    label={t('common.select_row')}
                                                                    onChange={() => toggleRow(id, enabled)}
                                                                />
                                                            </TableCell>
                                                        ) : null}
                                                        {numbered ? (
                                                            <TableCell
                                                                className={cn(
                                                                    EDGE_CELL,
                                                                    'w-12 tabular-nums text-muted-foreground',
                                                                    canSelect && 'pl-3',
                                                                )}
                                                            >
                                                                {indexStart + index}
                                                            </TableCell>
                                                        ) : null}
                                                        {columns.map((column) => (
                                                            <TableCell
                                                                key={column.id}
                                                                className={cn(EDGE_CELL, column.className)}
                                                            >
                                                                {column.cell(row)}
                                                            </TableCell>
                                                        ))}
                                                        {showActions ? (
                                                            <TableCell
                                                                className={cn(
                                                                    EDGE_CELL,
                                                                    'w-px text-center align-middle',
                                                                )}
                                                            >
                                                                <div className="flex h-full items-center justify-center">
                                                                    {renderActions(row)}
                                                                </div>
                                                            </TableCell>
                                                        ) : null}
                                                    </TableRow>
                                                );
                                            })
                                        )}
                                    </TableBody>
                                </Table>
                            </div>

                            <ul className="flex flex-col gap-2 p-2.5 sm:hidden">
                                {visibleRows.length === 0 ? (
                                    <li
                                        className={cn(
                                            'rounded-[6px] bg-muted/30 px-3 py-6 text-center text-sm text-muted-foreground',
                                            emptyStateClassName,
                                        )}
                                    >
                                        {noResults}
                                    </li>
                                ) : (
                                    visibleRows.map((row, index) => {
                                        const id = getRowId(row);
                                        const enabled = isRowSelectable?.(row) ?? true;
                                        const selected = selectedIds.includes(id);

                                        return (
                                            <li
                                                key={id}
                                                className={cn(
                                                    'rounded-[6px] border border-border/70 bg-card px-3 py-2.5 shadow-[0_1px_2px_rgb(23_50_54/0.04)]',
                                                    selected && 'border-primary/40 bg-primary/6',
                                                )}
                                            >
                                                <div className="mb-1.5 flex items-center gap-2">
                                                    {canSelect ? (
                                                        <TableCheckbox
                                                            checked={selected}
                                                            disabled={!enabled}
                                                            label={t('common.select_row')}
                                                            onChange={() => toggleRow(id, enabled)}
                                                        />
                                                    ) : null}
                                                    {numbered ? (
                                                        <span className="text-[11px] font-medium tabular-nums text-muted-foreground">
                                                            {t('common.no')} {indexStart + index}
                                                        </span>
                                                    ) : null}
                                                </div>
                                                <div className="flex items-start justify-between gap-2.5">
                                                    <div className="min-w-0">
                                                        {mobileImage ? (
                                                            <div className="min-w-0 text-[13px] font-semibold text-foreground">
                                                                {mobileImage.cell(row)}
                                                            </div>
                                                        ) : null}
                                                        {mobileTitle ? (
                                                            <div className="min-w-0 text-[13px] font-semibold text-foreground">
                                                                {mobileTitle.cell(row)}
                                                            </div>
                                                        ) : null}
                                                        {mobileSubtitle ? (
                                                            <div className="mt-0.5 truncate text-xs text-muted-foreground">
                                                                {mobileSubtitle.cell(row)}
                                                            </div>
                                                        ) : null}
                                                    </div>
                                                    {mobileBadge ? mobileBadge.cell(row) : null}
                                                </div>
                                                {mobileMeta ? (
                                                    <div className="mt-1.5 font-mono text-[10px] text-muted-foreground">
                                                        {mobileMeta.cell(row)}
                                                    </div>
                                                ) : null}
                                                {showActions ? (
                                                    <div className="mt-2 flex items-center justify-center border-t border-border/60 pt-2">
                                                        {renderActions(row)}
                                                    </div>
                                                ) : null}
                                            </li>
                                        );
                                    })
                                )}
                            </ul>
                        </div>
                    </div>
                    {renderedPagination &&
                    (pagination
                        ? pagination.total > pagination.per_page
                        : useClientPagination && rows.length > pageSize) ? (
                        <Pagination
                            meta={renderedPagination}
                            onPageChange={useClientPagination ? setClientPage : undefined}
                            summary={
                                paginationSummary ??
                                t('common.showing')
                                    .replace(':from', String(renderedPagination.from ?? 0))
                                    .replace(':to', String(renderedPagination.to ?? 0))
                                    .replace(':total', String(renderedPagination.total))
                            }
                        />
                    ) : null}
                </CardContent>
                {loading || (!suppressVisitLoading && visitLoading) ? (
                    <SpinnerOverlay className="rounded-[12px]" />
                ) : null}
            </Card>
            {shouldConfirmBulkDelete ? (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={(open) => {
                        if (!open && !processing) {
                            setConfirmOpen(false);
                        }
                    }}
                    title={bulkDeleteTitle ?? t('common.bulk_delete_title')}
                    description={(bulkDeleteDescription ?? t('common.bulk_delete_description')).replace(
                        ':count',
                        String(selectedIds.length),
                    )}
                    confirmLabel={t('common.delete')}
                    destructive
                    processing={processing}
                    onConfirm={() => void runBulkDelete()}
                />
            ) : null}
        </TooltipProvider>
    );
}
