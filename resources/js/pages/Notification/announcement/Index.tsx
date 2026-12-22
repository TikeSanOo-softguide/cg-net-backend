import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    CalendarClockIcon,
    CheckIcon,
    CircleXIcon,
    EyeIcon,
    FileTextIcon,
    MegaphoneIcon,
    PlusIcon,
    SettingsIcon,
    SquarePenIcon,
    Trash2Icon,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { FormDialog } from '@/components/FormDialog';
import { formActionBarClass, formActionCancelClass, formActionSubmitClass } from '@/components/FormActionBar';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { SearchInput } from '@/components/SearchInput';
import { StatusBadge } from '@/components/StatusBadge';
import { StaffStatusSwitch } from '@/components/staff/StaffStatusSwitch';
import { TableActionButton } from '@/components/TableActionButton';
import { Card } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { DateTimePicker } from '@/components/ui/date-time-picker';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ToolbarIconButton } from '@/components/data-table/toolbar';
import { EDGE_PAD, toolbarFiltersWrapperClass } from '@/components/data-table/styles';
import {
    AnnouncementFormDialog,
    type AnnouncementItem,
} from '@/components/notification/announcement/AnnouncementFormDialog';
import type { Paginated } from '@/components/Pagination';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { cn, dateInTimezone, dateTimeInputInTimezone, formatDateTime } from '@/lib/utils';

type Filters = {
    search: string;
    status: string;
    type: string;
    from: string;
    to: string;
};

type Props = {
    announcement: Paginated<AnnouncementItem>;
    filters: Filters;
};

function visitIndex(search: string, status: string, type: string, from: string, to: string) {
    router.get(
        '/notifications/announcement',
        {
            search: search || undefined,
            status: status || undefined,
            type: type || undefined,
            from: from || undefined,
            to: to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function getStatus(item: AnnouncementItem, timezone: string) {
    if (item.end_date) {
        const end = dateTimeInputInTimezone(item.end_date, timezone);
        if (end && Date.parse(`${end}Z`) < dateInTimezone(new Date(), timezone).getTime()) {
            return 'expired';
        }
    }

    return item.is_active ? 'active' : 'inactive';
}

export default function AnnouncementsIndex({ announcement, filters }: Props) {
    const { t, locale, timezone } = useTranslation();
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [pendingIds, setPendingIds] = useState<number[]>([]);
    const [formOpen, setFormOpen] = useState(false);
    const [detailOpen, setDetailOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<AnnouncementItem | null>(null);
    const [viewingItem, setViewingItem] = useState<AnnouncementItem | null>(null);
    const debounce = useRef<number>(0);

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    useEffect(() => {
        setStatus(filters.status);
    }, [filters.status]);

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const localized = (row: AnnouncementItem, field: 'title' | 'content'): string => {
        if (locale === 'my') {
            return row[`${field}_my`] || row[`${field}_en`] || '';
        }

        if (locale === 'zh') {
            return row[`${field}_zh`] || row[`${field}_en`] || '';
        }

        return row[`${field}_en`] || '';
    };

    return (
        <>
            <Head title={t('menu.announcement')} />
            <PageContent>
                <PageHeader />
                <Card className="flex min-h-0 flex-col gap-0 overflow-hidden border-0 py-0 shadow-[0_4px_16px_rgb(23_50_54/0.06)] dark:shadow-[0_4px_16px_rgb(0_0_0/0.22)]">
                    <div
                        className={cn(
                            'flex w-full flex-col gap-2 py-3 sm:flex-row sm:flex-wrap',
                            EDGE_PAD,
                            toolbarFiltersWrapperClass,
                        )}
                    >
                        <FormField
                            label={t('common.search')}
                            htmlFor="announcement-search"
                            className="w-full shrink-0 sm:w-60 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <SearchInput
                                id="announcement-search"
                                value={search}
                                onChange={(value) => {
                                    setSearch(value);
                                    window.clearTimeout(debounce.current);
                                    debounce.current = window.setTimeout(
                                        () => visitIndex(value, status, filters.type, filters.from, filters.to),
                                        300,
                                    );
                                }}
                                placeholder={t('notification.announcement.search_placeholder')}
                                size="sm"
                            />
                        </FormField>
                        <FormField
                            label={t('notification.announcement.type')}
                            htmlFor="announcement-type"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={filters.type || 'all'}
                                onValueChange={(value) =>
                                    visitIndex(search, status, value === 'all' ? '' : value, filters.from, filters.to)
                                }
                            >
                                <SelectTrigger id="announcement-type" className="w-full">
                                    <SelectValue placeholder={t('notification.announcement.type')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('common.all')}</SelectItem>
                                    <SelectItem value="announce">
                                        {t('notification.announcement.types.announce')}
                                    </SelectItem>
                                    <SelectItem value="system">
                                        {t('notification.announcement.types.system')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label={t('common.status')}
                            htmlFor="announcement-status"
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <Select
                                value={status || 'all'}
                                onValueChange={(value) =>
                                    visitIndex(
                                        search,
                                        value === 'all' ? '' : value,
                                        filters.type,
                                        filters.from,
                                        filters.to,
                                    )
                                }
                            >
                                <SelectTrigger id="announcement-status" className="w-full">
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
                            htmlFor="announcement-from"
                            icon={CalendarClockIcon}
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                id="announcement-from"
                                value={filters.from}
                                max={filters.to || undefined}
                                onChange={(from) => visitIndex(search, status, filters.type, from, filters.to)}
                            />
                        </FormField>
                        <FormField
                            label={t('common.end_date')}
                            htmlFor="announcement-to"
                            icon={CalendarClockIcon}
                            className="w-full shrink-0 sm:w-40 mr-3"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                id="announcement-to"
                                value={filters.to}
                                min={filters.from || undefined}
                                onChange={(to) => visitIndex(search, status, filters.type, filters.from, to)}
                            />
                        </FormField>
                        <div className="flex shrink-0 items-center justify-end sm:ms-auto">
                            {can('notifications.create') ? (
                                <ToolbarIconButton
                                    label={t('notification.announcement.create')}
                                    icon={PlusIcon}
                                    prominent
                                    onClick={() => {
                                        setEditingItem(null);
                                        setFormOpen(true);
                                    }}
                                />
                            ) : null}
                        </div>
                    </div>

                    <div className={cn(EDGE_PAD, 'grid gap-3 pb-4 xl:grid-cols-2')}>
                        {announcement.data.length === 0 ? (
                            <p className="col-span-full py-12 text-center text-[13px] text-muted-foreground">
                                {t('common.no_results')}
                            </p>
                        ) : null}

                        {announcement.data.map((item) => (
                            <article
                                key={item.id}
                                className="flex min-w-0 items-start gap-2.5 rounded-[12px] border border-border/70 bg-white p-3 shadow-[0_2px_8px_rgb(23_50_54/0.06)] dark:bg-card dark:shadow-[0_2px_8px_rgb(0_0_0/0.22)] sm:p-4"
                            >
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-primary/12 text-primary">
                                    {item.type === 'system' ? (
                                        <SettingsIcon className="size-5" strokeWidth={1.8} />
                                    ) : (
                                        <MegaphoneIcon className="size-5" strokeWidth={1.8} />
                                    )}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <div className="flex min-w-0 flex-col items-start gap-1">
                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-semibold tracking-wide text-primary uppercase">
                                            {t(`notification.announcement.types.${item.type}`)}
                                        </span>
                                        <h2 className="w-full min-w-0 truncate text-[15px] font-semibold text-primary">
                                            {localized(item, 'title') || '—'}
                                        </h2>
                                    </div>
                                    <p className="mt-1 min-w-0 line-clamp-2 break-words [overflow-wrap:anywhere] text-sm leading-6 text-foreground">
                                        {localized(item, 'content')}
                                    </p>
                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                        {item.start_date || item.end_date
                                            ? `${formatDateTime(item.start_date, false, timezone)} ~ ${formatDateTime(item.end_date, false, timezone)}`
                                            : '—'}
                                    </p>
                                </div>
                                <div className="flex shrink-0 items-center gap-1">
                                    <StatusBadge className="mr-3" status={getStatus(item, timezone)} />
                                    <TableActionButton
                                        label={t('common.view')}
                                        icon={EyeIcon}
                                        tone="primary"
                                        onClick={() => {
                                            setViewingItem(item);
                                            setDetailOpen(true);
                                        }}
                                    />
                                    {can('notifications.update') ? (
                                        <TableActionButton
                                            label={t('common.edit')}
                                            icon={SquarePenIcon}
                                            tone="edit"
                                            onClick={() => {
                                                setEditingItem(item);
                                                setFormOpen(true);
                                            }}
                                        />
                                    ) : null}
                                    {can('notifications.delete') ? (
                                        <TableActionButton
                                            label={t('common.delete')}
                                            icon={Trash2Icon}
                                            tone="danger"
                                            onClick={() => setPendingIds([item.id])}
                                        />
                                    ) : null}
                                </div>
                            </article>
                        ))}
                    </div>
                </Card>
            </PageContent>
            <AnnouncementDetailDialog
                open={detailOpen}
                onOpenChange={(open) => {
                    setDetailOpen(open);

                    if (!open) {
                        setViewingItem(null);
                    }
                }}
                item={viewingItem}
                onEdit={(item) => {
                    setDetailOpen(false);
                    setViewingItem(null);
                    setEditingItem(item);
                    setFormOpen(true);
                }}
            />
            <AnnouncementFormDialog
                open={formOpen}
                onOpenChange={(open) => {
                    setFormOpen(open);

                    if (!open) {
                        setEditingItem(null);
                    }
                }}
                item={editingItem}
            />
            <ConfirmDialog
                open={pendingIds.length === 1}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingIds([]);
                    }
                }}
                title={t('notification.announcement.delete_title')}
                description={t('notification.announcement.delete_description')}
                destructive
                confirmLabel={t('common.delete')}
                onConfirm={() => {
                    if (pendingIds.length !== 1) {
                        return;
                    }

                    router.delete(`/notifications/announcement/${pendingIds[0]}`, {
                        onFinish: () => setPendingIds([]),
                    });
                }}
            />
        </>
    );
}

function AnnouncementDetailDialog({
    open,
    onOpenChange,
    item,
    onEdit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    item: AnnouncementItem | null;
    onEdit: (item: AnnouncementItem) => void;
}) {
    const { t, timezone } = useTranslation();
    const can = useCan();

    if (!item) {
        return null;
    }

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('notification.announcement.content')}
            description={t('notification.announcement.edit_description')}
            icon={MegaphoneIcon}
            size="3xl"
        >
            {open ? (
                <div className="flex min-h-0 flex-1 flex-col">
                    <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5 sm:py-5">
                        <div className="mb-3">
                            <p id="view-type-label" className="mb-2 text-[12px] font-medium text-foreground">
                                {t('notification.announcement.type')}
                            </p>
                            <div role="group" aria-labelledby="view-type-label" className="grid grid-cols-2 gap-x-3.5">
                                {['announce', 'system'].map((type) => {
                                    const selected = item.type === type;
                                    const Icon = type === 'system' ? SettingsIcon : MegaphoneIcon;

                                    return (
                                        <button
                                            key={type}
                                            type="button"
                                            disabled
                                            aria-pressed={selected}
                                            className={cn(
                                                'group flex items-center gap-2 rounded-[6px] border px-2.5 py-2 text-left transition-colors',
                                                type === 'system' && 'sm:ml-1.5',
                                                selected
                                                    ? 'border-primary bg-primary/10 ring-1 ring-primary/25'
                                                    : 'border-border/70 bg-background hover:border-primary/30',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'flex size-8 shrink-0 items-center justify-center rounded-[6px] transition-colors',
                                                    selected
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'bg-muted text-muted-foreground group-hover:text-primary',
                                                )}
                                            >
                                                <Icon className="size-3.5" strokeWidth={1.8} />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span
                                                    className={cn(
                                                        'block truncate text-[12px] font-semibold leading-6',
                                                        selected ? 'text-primary' : 'text-foreground',
                                                    )}
                                                >
                                                    {t(`notification.announcement.types.${type}`)}
                                                </span>
                                            </span>
                                            <span
                                                className={cn(
                                                    'flex size-4 shrink-0 items-center justify-center rounded-full border',
                                                    selected
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-background text-transparent',
                                                )}
                                            >
                                                <CheckIcon className="size-2.5" strokeWidth={3} />
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FormField
                                    label={t('notification.announcement.title_en')}
                                    htmlFor="view-title-en"
                                    icon={FileTextIcon}
                                    className="mb-3"
                                >
                                    <Input id="view-title-en" value={item.title_en || '—'} readOnly />
                                </FormField>
                                <FormField
                                    label={t('notification.announcement.content_en')}
                                    htmlFor="view-content-en"
                                    icon={FileTextIcon}
                                >
                                    <Textarea
                                        id="view-content-en"
                                        className="h-36"
                                        value={item.content_en || '—'}
                                        rows={5}
                                        readOnly
                                    />
                                </FormField>
                            </div>

                            <div className="sm:pl-1.5">
                                <FormField
                                    label={t('notification.announcement.title_zh')}
                                    htmlFor="view-title-zh"
                                    icon={FileTextIcon}
                                    className="mb-3"
                                >
                                    <Input id="view-title-zh" value={item.title_zh || '—'} readOnly />
                                </FormField>
                                <FormField
                                    label={t('notification.announcement.content_zh')}
                                    htmlFor="view-content-zh"
                                    icon={FileTextIcon}
                                >
                                    <Textarea
                                        id="view-content-zh"
                                        className="h-36"
                                        value={item.content_zh || '—'}
                                        rows={5}
                                        readOnly
                                    />
                                </FormField>
                            </div>

                            <div>
                                <FormField
                                    label={t('notification.announcement.title_my')}
                                    htmlFor="view-title-my"
                                    icon={FileTextIcon}
                                    className="mb-3"
                                >
                                    <Input id="view-title-my" value={item.title_my || '—'} readOnly />
                                </FormField>
                                <FormField
                                    label={t('notification.announcement.content_my')}
                                    htmlFor="view-content-my"
                                    icon={FileTextIcon}
                                >
                                    <Textarea
                                        id="view-content-my"
                                        className="h-36"
                                        value={item.content_my || '—'}
                                        rows={5}
                                        readOnly
                                    />
                                </FormField>
                            </div>

                            <div className="sm:pl-1.5">
                                <FormField label={t('common.status')} htmlFor="view-status">
                                    <div className="flex h-10 w-full items-center rounded-md bg-muted/40 px-3 text-sm text-foreground">
                                        <StaffStatusSwitch
                                            id="view-status"
                                            value={item.is_active ? 'active' : 'inactive'}
                                            readOnly
                                        />
                                    </div>
                                </FormField>

                                <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <FormField
                                        label={t('common.start_date_time')}
                                        htmlFor="view-start-date"
                                        icon={CalendarClockIcon}
                                    >
                                        <DateTimePicker
                                            id="view-start-date"
                                            value={item.start_date ?? ''}
                                            disabled
                                            clearable={false}
                                            className="w-full border-0 bg-transparent shadow-none px-0 disabled:text-foreground disabled:opacity-100"
                                            onChange={() => undefined}
                                        />
                                    </FormField>

                                    <FormField
                                        label={t('common.end_date_time')}
                                        htmlFor="view-end-date"
                                        icon={CalendarClockIcon}
                                    >
                                        <DateTimePicker
                                            id="view-end-date"
                                            value={item.end_date ?? ''}
                                            disabled
                                            clearable={false}
                                            className="w-full border-0 bg-transparent shadow-none px-0 disabled:text-foreground disabled:opacity-100"
                                            onChange={() => undefined}
                                        />
                                    </FormField>
                                </div>
                            </div>
                        </div>
                        {item.created_at || item.updated_at ? (
                            <div className="mt-5 flex flex-wrap gap-x-6 gap-y-2 pt-3 text-xs text-muted-foreground">
                                {item.created_at ? (
                                    <p>
                                        <span className="font-medium text-foreground">{t('common.created_at')}: </span>
                                        {formatDateTime(item.created_at, false, timezone)}
                                    </p>
                                ) : null}
                                {item.updated_at ? (
                                    <p>
                                        <span className="font-medium text-foreground">{t('common.updated_at')}: </span>
                                        {formatDateTime(item.updated_at, false, timezone)}
                                    </p>
                                ) : null}
                            </div>
                        ) : null}
                    </div>

                    <div className={formActionBarClass}>
                        <Button
                            type="button"
                            size="sm"
                            variant="destructive"
                            className={formActionCancelClass}
                            onClick={() => onOpenChange(false)}
                        >
                            <CircleXIcon className="size-3.5" strokeWidth={1.9} />
                            {t('common.close')}
                        </Button>
                        {can('notifications.update') && onEdit ? (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                className={formActionSubmitClass}
                                onClick={() => onEdit(item)}
                            >
                                <SquarePenIcon className="size-3.5" strokeWidth={1.85} />
                                {t('common.edit')}
                            </Button>
                        ) : null}
                    </div>
                </div>
            ) : null}
        </FormDialog>
    );
}
