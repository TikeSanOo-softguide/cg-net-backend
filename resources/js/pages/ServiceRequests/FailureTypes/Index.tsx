import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarIcon,
    CirclePlusIcon,
    HashIcon,
    PencilIcon,
    SearchIcon,
    SquarePenIcon,
    TagIcon,
    TagsIcon,
    Trash2Icon,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { DataTable, type DataTableColumn } from '@/components/DataTable';
import { FormActionBar } from '@/components/FormActionBar';
import { FormDialog } from '@/components/FormDialog';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { TableActionButton } from '@/components/TableActionButton';
import { FormField } from '@/components/ui/form-field';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { visitBulkDelete } from '@/lib/bulk-delete';
import { formatDate, truncateText } from '@/lib/utils';

type FailureType = {
    id: number;
    code: string;
    name_en: string;
    name_my: string;
    name_zh: string;
    sort_order: number;
    created_at: string;
};

type Filters = {
    search: string;
    from: string;
    to: string;
    sort: string;
    direction: 'asc' | 'desc';
};

type Props = {
    failureTypes: FailureType[];
    filters: Filters;
};

type FailureTypeFormData = {
    name_en: string;
    name_my: string;
    name_zh: string;
    sort_order: number;
};

type FailureTypeFormField = keyof FailureTypeFormData;
type FailureTypeFormErrors = Partial<Record<FailureTypeFormField, string>>;

const indexUrl = '/service-requests/failure-types';
const NAME_MAX_LENGTH = 100;
const MAX_SORT_ORDER = 9999;

function emptyForm(): FailureTypeFormData {
    return {
        name_en: '',
        name_my: '',
        name_zh: '',
        sort_order: 0,
    };
}

export default function FailureTypesIndex({ failureTypes, filters }: Props) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const canCreate = can('failure-types.create');
    const canUpdate = can('failure-types.update');
    const canDelete = can('failure-types.delete');
    const [search, setSearch] = useState(filters.search);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [dateError, setDateError] = useState<string>();
    const [formOpen, setFormOpen] = useState(false);
    const [editingType, setEditingType] = useState<FailureType | null>(null);
    const [deletingType, setDeletingType] = useState<FailureType | null>(null);
    const [deleteProcessing, setDeleteProcessing] = useState(false);
    const debounce = useRef<number>(0);

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => setFrom(filters.from), [filters.from]);
    useEffect(() => setTo(filters.to), [filters.to]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<Filters>) => {
        router.get(
            indexUrl,
            {
                search: (next.search ?? search) || undefined,
                from: (next.from ?? from) || undefined,
                to: (next.to ?? to) || undefined,
                sort: next.sort ?? filters.sort ?? 'sort_order',
                direction: next.direction ?? filters.direction ?? 'asc',
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const onSearchChange = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit({ search: value }), 300);
    };

    const updateDate = (field: 'from' | 'to', value: string) => {
        const nextFrom = field === 'from' ? value : from;
        const nextTo = field === 'to' ? value : to;

        if (nextFrom && nextTo && nextTo < nextFrom) {
            setDateError(t('transactions.invalid_date_range'));
            return;
        }

        setDateError(undefined);
        field === 'from' ? setFrom(value) : setTo(value);
        visit({ from: nextFrom, to: nextTo });
    };

    const openCreate = () => {
        setEditingType(null);
        setFormOpen(true);
    };

    const openEdit = (failureType: FailureType) => {
        setEditingType(failureType);
        setFormOpen(true);
    };

    const removeFailureType = () => {
        if (!deletingType) return;
        setDeleteProcessing(true);
        router.delete(`${indexUrl}/${deletingType.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeletingType(null);
                setDeleteProcessing(false);
            },
        });
    };

    const getLocalizedName = (failureType: FailureType): string => {
        if (locale === 'my') return failureType.name_my || failureType.name_en || failureType.name_zh;
        if (locale === 'zh') return failureType.name_zh || failureType.name_en || failureType.name_my;

        return failureType.name_en || failureType.name_my || failureType.name_zh;
    };

    const columns: DataTableColumn<FailureType>[] = [
        {
            id: 'names',
            header: t('failure_types.name'),
            cell: (failureType) => (
                <span className="font-medium" title={getLocalizedName(failureType)}>
                    {truncateText(getLocalizedName(failureType), 50)}
                </span>
            ),
            searchValue: (failureType) => `${failureType.name_en} ${failureType.name_my} ${failureType.name_zh}`,
        },
        {
            id: 'code',
            header: t('failure_types.code'),
            cell: (failureType) => <span className="font-mono text-xs">{failureType.code}</span>,
            searchValue: (failureType) => failureType.code,
        },
        {
            id: 'sort_order',
            header: t('failure_types.sort_order'),
            sortable: true,
            cell: (failureType) => <span className="tabular-nums">{failureType.sort_order}</span>,
            searchValue: (failureType) => String(failureType.sort_order),
        },
        {
            id: 'created_at',
            header: t('common.created_at'),
            sortable: true,
            cell: (failureType) => formatDate(failureType.created_at) ?? '—',
        },
    ];

    return (
        <>
            <Head title={t('menu.failure_types')} />
            <PageContent>
                <PageHeader title={t('menu.failure_types')} description={t('menu.failure_types_description')} />
                <DataTable
                    data={failureTypes}
                    columns={columns}
                    getRowId={(failureType) => String(failureType.id)}
                    showSearch={false}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={(column) => {
                        const direction = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
                        visit({ sort: column, direction });
                    }}
                    onCreate={canCreate ? openCreate : undefined}
                    createLabel={t('failure_types.add_type')}
                    emptyLabel={t('failure_types.empty')}
                    onBulkDelete={
                        canDelete ? (ids) => visitBulkDelete(`${indexUrl}/bulk-destroy`, ids.map(Number)) : undefined
                    }
                    bulkDeleteTitle={t('failure_types.bulk_delete_title')}
                    bulkDeleteDescription={t('failure_types.bulk_delete_description')}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="failure-types-search"
                                icon={SearchIcon}
                                className="mr-3 w-full shrink-0 sm:w-60"
                                labelClassName="text-[13px]"
                                reserveMessageSpace={false}
                            >
                                <Input
                                    id="failure-types-search"
                                    type="search"
                                    value={search}
                                    onChange={(event) => onSearchChange(event.target.value)}
                                    placeholder={t('failure_types.search_placeholder')}
                                />
                            </FormField>
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="failure-types-from"
                                error={dateError}
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="failure-types-from"
                                    value={from}
                                    max={to || undefined}
                                    onChange={(value) => updateDate('from', value)}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="failure-types-to"
                                error={dateError}
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="failure-types-to"
                                    value={to}
                                    min={from || undefined}
                                    onChange={(value) => updateDate('to', value)}
                                />
                            </FormField>
                        </div>
                    }
                    actions={(failureType) => (
                        <>
                            {canUpdate ? (
                                <TableActionButton
                                    label={t('common.edit')}
                                    icon={PencilIcon}
                                    tone="edit"
                                    onClick={() => openEdit(failureType)}
                                />
                            ) : null}
                            {canDelete ? (
                                <TableActionButton
                                    label={t('common.delete')}
                                    icon={Trash2Icon}
                                    tone="danger"
                                    onClick={() => setDeletingType(failureType)}
                                />
                            ) : null}
                        </>
                    )}
                />
            </PageContent>

            <FailureTypeFormDialog
                open={formOpen}
                onOpenChange={(open) => {
                    setFormOpen(open);
                    if (!open) setEditingType(null);
                }}
                failureType={editingType}
            />

            <ConfirmDialog
                open={deletingType !== null}
                onOpenChange={(open) => {
                    if (!open && !deleteProcessing) setDeletingType(null);
                }}
                title={t('failure_types.delete_title')}
                description={t('failure_types.delete_description')}
                confirmLabel={t('common.delete')}
                destructive
                processing={deleteProcessing}
                onConfirm={removeFailureType}
            />
        </>
    );
}

function FailureTypeFormDialog({
    open,
    onOpenChange,
    failureType,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    failureType: FailureType | null;
}) {
    const { t } = useTranslation();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={failureType ? t('failure_types.edit_type') : t('failure_types.add_type')}
            description={t('failure_types.form_description')}
            icon={failureType ? SquarePenIcon : CirclePlusIcon}
        >
            {open ? (
                <FailureTypeFormBody
                    key={failureType ? `edit-${failureType.id}` : 'create'}
                    failureType={failureType}
                    onClose={() => onOpenChange(false)}
                />
            ) : null}
        </FormDialog>
    );
}

function FailureTypeFormBody({ failureType, onClose }: { failureType: FailureType | null; onClose: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors, clearErrors } = useForm<FailureTypeFormData>(
        failureType
            ? {
                  name_en: failureType.name_en,
                  name_my: failureType.name_my,
                  name_zh: failureType.name_zh,
                  sort_order: failureType.sort_order,
              }
            : emptyForm(),
    );
    const [validationErrors, setValidationErrors] = useState<FailureTypeFormErrors>({});
    const [touched, setTouched] = useState<Record<FailureTypeFormField, boolean>>({
        name_en: false,
        name_my: false,
        name_zh: false,
        sort_order: false,
    });
    const [submitted, setSubmitted] = useState(false);

    const markTouched = (field: FailureTypeFormField) => {
        setTouched((current) => ({ ...current, [field]: true }));
    };

    const validateField = (field: FailureTypeFormField, value: string | number): string | undefined => {
        if (field.startsWith('name_')) {
            const name = String(value).trim();
            if (!name) return t(`failure_types.validation.${field}_required`);
            if (String(value).length > NAME_MAX_LENGTH) return t(`failure_types.validation.${field}_max`);

            return undefined;
        }

        if (field === 'sort_order') {
            if (typeof value !== 'number') return t('failure_types.validation.sort_order_integer');
            if (!Number.isInteger(value)) return t('failure_types.validation.sort_order_integer');
            if (value < 0) return t('failure_types.validation.sort_order_min');
            if (value > MAX_SORT_ORDER) return t('failure_types.validation.sort_order_max');
        }

        return undefined;
    };

    const updateField = (field: FailureTypeFormField, value: string | number) => {
        setData(field, value as never);
        markTouched(field);
        setValidationErrors((current) => ({ ...current, [field]: validateField(field, value) }));
        if (field === 'name_en') {
            clearErrors();
        } else {
            clearErrors(field);
        }
    };

    const fieldError = (field: FailureTypeFormField): string | undefined => {
        if (!touched[field] && !submitted) return undefined;

        const errorBag = errors as Record<string, string | undefined>;
        const serverError = errorBag[field] ?? (field === 'name_en' ? errorBag.code : undefined);

        return serverError ?? validationErrors[field] ?? validateField(field, data[field] as string | number);
    };

    const fieldState = (field: FailureTypeFormField): 'idle' | 'error' | 'success' => {
        if (!touched[field] && !submitted) return 'idle';

        return fieldError(field) ? 'error' : 'success';
    };

    const validateForm = (): boolean => {
        setSubmitted(true);
        setTouched({ name_en: true, name_my: true, name_zh: true, sort_order: true });
        const nextErrors: FailureTypeFormErrors = {
            name_en: validateField('name_en', data.name_en),
            name_my: validateField('name_my', data.name_my),
            name_zh: validateField('name_zh', data.name_zh),
            sort_order: validateField('sort_order', data.sort_order),
        };
        setValidationErrors(nextErrors);

        return !Object.values(nextErrors).some(Boolean);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!validateForm()) return;
        clearErrors();

        const options = { preserveScroll: true, onSuccess: onClose };

        if (failureType) {
            put(`${indexUrl}/${failureType.id}`, options);
        } else {
            post(indexUrl, options);
        }
    };

    return (
        <form onSubmit={handleSubmit} noValidate className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5 sm:py-5">
                {failureType ? (
                    <div className="mb-3 rounded-md border border-border/70 bg-muted/30 px-3 py-2">
                        <p className="text-[11px] font-medium text-muted-foreground">{t('failure_types.code')}</p>
                        <p className="mt-0.5 font-mono text-xs text-foreground">{failureType.code}</p>
                    </div>
                ) : null}
                <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <FormField
                        label={t('failure_types.name_en')}
                        htmlFor="failure-type-name-en"
                        error={fieldError('name_en')}
                        required
                        icon={TagIcon}
                        className="sm:col-span-2"
                        labelClassName="flex items-center gap-1"
                    >
                        <Input
                            id="failure-type-name-en"
                            value={data.name_en}
                            aria-invalid={fieldState('name_en') === 'error'}
                            className={formControlStateClass(fieldState('name_en'))}
                            onChange={(event) => updateField('name_en', event.target.value)}
                            onBlur={() => markTouched('name_en')}
                            autoFocus
                        />
                    </FormField>
                    <FormField
                        label={t('failure_types.name_my')}
                        htmlFor="failure-type-name-my"
                        error={fieldError('name_my')}
                        required
                        icon={TagIcon}
                        className="sm:col-span-2"
                        labelClassName="flex items-center gap-1"
                    >
                        <Input
                            id="failure-type-name-my"
                            value={data.name_my}
                            aria-invalid={fieldState('name_my') === 'error'}
                            className={formControlStateClass(fieldState('name_my'))}
                            onChange={(event) => updateField('name_my', event.target.value)}
                            onBlur={() => markTouched('name_my')}
                        />
                    </FormField>
                    <FormField
                        label={t('failure_types.name_zh')}
                        htmlFor="failure-type-name-zh"
                        error={fieldError('name_zh')}
                        required
                        icon={TagIcon}
                        className="sm:col-span-2"
                        labelClassName="flex items-center gap-1"
                    >
                        <Input
                            id="failure-type-name-zh"
                            value={data.name_zh}
                            aria-invalid={fieldState('name_zh') === 'error'}
                            className={formControlStateClass(fieldState('name_zh'))}
                            onChange={(event) => updateField('name_zh', event.target.value)}
                            onBlur={() => markTouched('name_zh')}
                        />
                    </FormField>
                    <FormField
                        label={t('failure_types.sort_order')}
                        htmlFor="failure-type-sort-order"
                        error={fieldError('sort_order')}
                        icon={HashIcon}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="failure-type-sort-order"
                            type="number"
                            min={0}
                            max={MAX_SORT_ORDER}
                            step={1}
                            value={data.sort_order}
                            aria-invalid={fieldState('sort_order') === 'error'}
                            className={formControlStateClass(fieldState('sort_order'))}
                            onChange={(event) => updateField('sort_order', Number(event.target.value))}
                            onBlur={() => markTouched('sort_order')}
                        />
                    </FormField>
                </div>
            </div>
            <FormActionBar mode={failureType ? 'edit' : 'create'} onCancel={onClose} processing={processing} />
        </form>
    );
}
