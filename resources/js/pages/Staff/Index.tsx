import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { CalendarIcon, SearchIcon, SquarePenIcon, Trash2Icon, XIcon } from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { DataTable } from '@/components/DataTable';
import type { Paginated } from '@/components/Pagination';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { StaffDetailDialog, type StaffDetailMember } from '@/components/staff/StaffDetailDialog';
import { StaffFormDialog, type StaffFormMember } from '@/components/staff/StaffFormDialog';
import { StaffListAvatar } from '@/components/staff/StaffListAvatar';
import { StaffRoleChip } from '@/components/staff/StaffRoleChip';
import type { StaffRoleOption } from '@/components/staff/StaffForm';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { toolbarInputClass } from '@/components/data-table/styles';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { visitBulkDelete } from '@/lib/bulk-delete';
import { formatDate } from '@/lib/utils';

type StaffRow = StaffDetailMember;

type Filters = {
    search: string;
    status: string;
    sort: string;
    direction: 'asc' | 'desc';
    from: string;
    to: string;
};

type StaffIndexProps = {
    staff: Paginated<StaffRow>;
    roles: StaffRoleOption[];
    filters: Filters;
};

function visitIndex(filters: Filters) {
    router.get(
        '/staff',
        {
            search: filters.search || undefined,
            status: filters.status || undefined,
            sort: filters.sort,
            direction: filters.direction,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

export default function StaffIndex({ staff, roles = [], filters }: StaffIndexProps) {
    const { t } = useTranslation();
    const can = useCan();
    const { auth } = usePage().props;
    const [search, setSearch] = useState(filters.search);
    const [pendingIds, setPendingIds] = useState<number[]>([]);
    const [formOpen, setFormOpen] = useState(false);
    const [detailOpen, setDetailOpen] = useState(false);
    const [editingStaff, setEditingStaff] = useState<StaffFormMember | null>(null);
    const [viewingStaff, setViewingStaff] = useState<StaffDetailMember | null>(null);
    const debounce = useRef<number>(0);
    const canDelete = can('staff.delete');

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    return (
        <>
            <Head title={t('menu.staff_accounts')} />
            <PageContent>
                <PageHeader />
                <DataTable
                    data={staff.data}
                    getRowId={(row) => String(row.id)}
                    showSearch={false}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={(column) => {
                        const nextDirection = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
                        visitIndex({ ...filters, sort: column, direction: nextDirection });
                    }}
                    onView={(row) => {
                        setViewingStaff(row);
                        setDetailOpen(true);
                    }}
                    onCreate={
                        can('staff.create')
                            ? () => {
                                  setEditingStaff(null);
                                  setFormOpen(true);
                              }
                            : undefined
                    }
                    createLabel={t('staff.create')}
                    pagination={staff}
                    onBulkDelete={
                        canDelete ? (ids) => visitBulkDelete('/staff/bulk-destroy', ids.map(Number)) : undefined
                    }
                    bulkDeleteTitle={t('staff.bulk_delete_title')}
                    isRowSelectable={(row) => row.id !== auth.user?.id}
                    actions={(row) => (
                        <>
                            {can('staff.update') ? (
                                <TableActionButton
                                    label={t('common.edit')}
                                    icon={SquarePenIcon}
                                    tone="edit"
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        setEditingStaff(row);
                                        setFormOpen(true);
                                    }}
                                />
                            ) : null}
                            {canDelete && row.id !== auth.user?.id ? (
                                <TableActionButton
                                    label={t('common.delete')}
                                    icon={Trash2Icon}
                                    tone="danger"
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        setPendingIds([row.id]);
                                    }}
                                />
                            ) : null}
                        </>
                    )}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="staff-search"
                                icon={SearchIcon}
                                rightSlot={
                                    search ? (
                                        <button
                                            type="button"
                                            aria-label={t('common.clear')}
                                            className="inline-flex size-6 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                                            onClick={() => {
                                                setSearch('');
                                                window.clearTimeout(debounce.current);
                                                debounce.current = window.setTimeout(
                                                    () => visitIndex({ ...filters, search: '' }),
                                                    300,
                                                );
                                            }}
                                        >
                                            <XIcon className="size-3.5" strokeWidth={2} />
                                        </button>
                                    ) : undefined
                                }
                                className="mr-3 w-full shrink-0 sm:w-60"
                                labelClassName="text-[13px]"
                            >
                                <Input
                                    id="staff-search"
                                    type="text"
                                    inputMode="search"
                                    autoComplete="off"
                                    value={search}
                                    onChange={(event) => {
                                        const value = event.target.value;
                                        setSearch(value);
                                        window.clearTimeout(debounce.current);
                                        debounce.current = window.setTimeout(
                                            () => visitIndex({ ...filters, search: value }),
                                            300,
                                        );
                                    }}
                                    placeholder={t('staff.search_placeholder')}
                                    aria-label={t('staff.search_placeholder')}
                                    className={toolbarInputClass}
                                />
                            </FormField>
                            <FormField
                                label={t('common.status')}
                                htmlFor="staff-status"
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <Select
                                    value={filters.status || 'all'}
                                    onValueChange={(value) =>
                                        visitIndex({ ...filters, status: value === 'all' ? '' : value })
                                    }
                                >
                                    <SelectTrigger id="staff-status">
                                        <SelectValue placeholder={t('common.status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('common.all')}</SelectItem>
                                        <SelectItem value="active">{t('status.active')}</SelectItem>
                                        <SelectItem value="inactive">{t('status.inactive')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="staff-from"
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="staff-from"
                                    value={filters.from}
                                    max={filters.to || undefined}
                                    onChange={(from) => visitIndex({ ...filters, from })}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="staff-to"
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="staff-to"
                                    value={filters.to}
                                    min={filters.from || undefined}
                                    onChange={(to) => visitIndex({ ...filters, to })}
                                />
                            </FormField>
                        </div>
                    }
                    columns={[
                        {
                            id: 'username',
                            header: t('staff.username'),
                            mobile: 'title',
                            className: 'min-w-[200px] font-medium',
                            headerClassName: 'min-w-[200px]',
                            cell: (row) => (
                                <span className="flex min-w-0 items-center gap-2.5">
                                    <StaffListAvatar username={row.username} />
                                    <p className="min-w-0 whitespace-normal break-words font-medium leading-6 text-foreground">
                                        {row.username}
                                    </p>
                                </span>
                            ),
                        },
                        {
                            id: 'roles',
                            header: t('staff.roles'),
                            mobile: 'meta',
                            cell: (row) => (
                                <span className="flex flex-wrap gap-1">
                                    {row.roles.length === 0
                                        ? '—'
                                        : row.roles.map((role) => <StaffRoleChip key={role.id} name={role.name} />)}
                                </span>
                            ),
                        },
                        {
                            id: 'status',
                            header: t('common.status'),
                            mobile: 'badge',
                            cell: (row) => <StatusBadge status={row.status} />,
                        },
                        {
                            id: 'created_at',
                            header: t('customers.joined'),
                            className: 'text-muted-foreground',
                            sortable: true,
                            cell: (row) => (
                                <span className=" text-[12px]">
                                    {row.created_at ? formatDate(row.created_at) : '—'}
                                </span>
                            ),
                        },
                    ]}
                />
            </PageContent>
            <StaffDetailDialog
                open={detailOpen}
                onOpenChange={(open) => {
                    setDetailOpen(open);

                    if (!open) {
                        setViewingStaff(null);
                    }
                }}
                staff={viewingStaff}
                onEdit={(member) => {
                    setDetailOpen(false);
                    setViewingStaff(null);
                    setEditingStaff(member);
                    setFormOpen(true);
                }}
            />
            <StaffFormDialog
                open={formOpen}
                onOpenChange={(open) => {
                    setFormOpen(open);

                    if (!open) {
                        setEditingStaff(null);
                    }
                }}
                roles={roles}
                staff={editingStaff}
            />
            <ConfirmDialog
                open={pendingIds.length === 1}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingIds([]);
                    }
                }}
                title={t('staff.delete_title')}
                description={t('staff.delete_description')}
                destructive
                confirmLabel={t('common.delete')}
                onConfirm={() => {
                    if (pendingIds.length !== 1) {
                        return;
                    }

                    router.delete(`/staff/${pendingIds[0]}`, {
                        onFinish: () => setPendingIds([]),
                    });
                }}
            />
        </>
    );
}
