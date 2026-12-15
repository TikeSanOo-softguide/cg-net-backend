import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    CalendarIcon,
    CirclePlusIcon,
    EyeIcon,
    EyeOffIcon,
    HashIcon,
    PencilIcon,
    PlusIcon,
    SearchIcon,
    Trash2Icon,
    XIcon,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { DataTable } from '@/components/DataTable';
import { toolbarInputClass } from '@/components/data-table/styles';
import { DatePicker } from '@/components/ui/date-picker';
import type { Paginated } from '@/components/Pagination';
import { FormDialog } from '@/components/FormDialog';
import { FormActionBar } from '@/components/FormActionBar';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { TableActionButton } from '@/components/TableActionButton';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { cn, truncateText } from '@/lib/utils';
import {
    validateFailureQuestion,
    validateFailureQuestionField,
    validateFailureQuestionOption,
} from '@/lib/failure-question-validation';

type FieldType = 'text' | 'textarea' | 'select' | 'radio' | 'checkbox' | 'image';
type FailureType = 'no_internet' | 'slow' | 'unstable' | 'password' | 'equipment' | 'other';
type ChoiceOption = { en: string; my: string; zh: string };

type FailureQuestion = {
    id: number;
    failure_type: FailureType | null;
    field_type: FieldType;
    question_en: string;
    question_my: string;
    question_zh: string;
    options: ChoiceOption[] | null;
    is_required: boolean;
    is_active: boolean;
    sort_order: number;
};

type QuestionFilters = {
    failure_type: 'all' | 'global' | FailureType;
    search: string;
    per_page: number;
    from: string;
    to: string;
    sort: string;
    direction: 'asc' | 'desc';
};

type Props = {
    questions: Paginated<FailureQuestion>;
    counts_by_failure_type: { failure_type: FailureType | null; count: number }[];
    total_count: number;
    global_count: number;
    filtered_count: number;
    filters: QuestionFilters;
};

const questionTypes: FailureType[] = ['no_internet', 'slow', 'unstable', 'password', 'equipment', 'other'];
const fieldTypes: FieldType[] = ['text', 'select'];
const choiceFieldTypes: FieldType[] = ['select'];
const emptyOption: ChoiceOption = { en: '', my: '', zh: '' };
const indexUrl = '/service-requests/failure-questions';

type QuestionFormData = {
    failure_type: FailureType | null;
    field_type: FieldType;
    sort_order: number | null;
    question_en: string;
    question_my: string;
    question_zh: string;
    options: ChoiceOption[] | null;
    is_required: boolean;
    is_active: boolean;
};

function questionFormData(question: FailureQuestion | null): QuestionFormData {
    return question
        ? {
              failure_type: question.failure_type,
              field_type: question.field_type,
              sort_order: question.sort_order,
              question_en: question.question_en,
              question_my: question.question_my,
              question_zh: question.question_zh,
              options: question.options ? question.options.map((option) => ({ ...option })) : null,
              is_required: question.is_required,
              is_active: question.is_active,
          }
        : {
              failure_type: null,
              field_type: 'text',
              sort_order: 0,
              question_en: '',
              question_my: '',
              question_zh: '',
              options: null,
              is_required: false,
              is_active: true,
          };
}

export default function FailureQuestionsIndex({ questions, filters }: Props) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const canCreate = can('service-requests.create');
    const canUpdate = can('service-requests.update');
    const canDelete = can('service-requests.delete');
    const [search, setSearch] = useState(filters.search);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [dateError, setDateError] = useState<string>();
    const [formOpen, setFormOpen] = useState(false);
    const [editingQuestion, setEditingQuestion] = useState<FailureQuestion | null>(null);
    const [deletingQuestion, setDeletingQuestion] = useState<FailureQuestion | null>(null);
    const [deleteProcessing, setDeleteProcessing] = useState(false);
    const debounce = useRef<number>(0);

    useEffect(() => setSearch(filters.search), [filters.search]);
    useEffect(() => setFrom(filters.from), [filters.from]);
    useEffect(() => setTo(filters.to), [filters.to]);
    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const visit = (next: Partial<QuestionFilters> & { page?: number }) => {
        const failureType = next.failure_type ?? filters.failure_type;
        const nextSearch = next.search ?? filters.search;
        router.get(
            indexUrl,
            {
                failure_type: failureType,
                search: nextSearch || undefined,
                from: next.from ?? filters.from,
                to: next.to ?? filters.to,
                sort: next.sort ?? filters.sort,
                direction: next.direction ?? filters.direction,
                page: next.page,
                per_page: filters.per_page,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const onSearchChange = (value: string) => {
        setSearch(value);
        window.clearTimeout(debounce.current);
        debounce.current = window.setTimeout(() => visit({ search: value, page: 1 }), 300);
    };

    const onSort = (column: string) => {
        const direction = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
        visit({ sort: column, direction, page: 1 });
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
        visit({ from: nextFrom, to: nextTo, page: 1 });
    };

    const reorder = (index: number, direction: -1 | 1) => {
        const neighbor = questions.data[index + direction];
        const question = questions.data[index];
        if (!neighbor || !question || filters.failure_type === 'all') return;

        router.post(
            `${indexUrl}/reorder`,
            {
                failure_type: filters.failure_type,
                orders: [
                    { id: question.id, sort_order: neighbor.sort_order },
                    { id: neighbor.id, sort_order: question.sort_order },
                ],
            },
            { preserveScroll: true },
        );
    };

    const removeQuestion = () => {
        if (!deletingQuestion) return;
        setDeleteProcessing(true);
        router.delete(`${indexUrl}/${deletingQuestion.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeletingQuestion(null);
                setDeleteProcessing(false);
            },
        });
    };

    const openCreate = () => {
        setEditingQuestion(null);
        setFormOpen(true);
    };

    const openEdit = (question: FailureQuestion) => {
        setEditingQuestion(question);
        setFormOpen(true);
    };

    const summary = t('common.showing')
        .replace(':from', String(questions.from ?? 0))
        .replace(':to', String(questions.to ?? 0))
        .replace(':total', String(questions.total));

    return (
        <>
            <Head title={t('menu.failure_questions')} />
            <PageContent>
                <PageHeader title={t('menu.failure_questions')} description={t('menu.failure_questions_description')} />

                <DataTable
                    data={questions.data}
                    getRowId={(question) => String(question.id)}
                    showSearch={false}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={onSort}
                    pagination={questions}
                    paginationSummary={summary}
                    onCreate={canCreate ? openCreate : undefined}
                    createLabel={t('failure_questions.add_question')}
                    emptyLabel={t('failure_questions.empty')}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <FormField
                                label={t('common.search')}
                                htmlFor="question-search"
                                icon={SearchIcon}
                                rightSlot={
                                    search ? (
                                        <button
                                            type="button"
                                            aria-label={t('common.clear')}
                                            className="inline-flex size-6 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                                            onClick={() => onSearchChange('')}
                                        >
                                            <XIcon className="size-3.5" strokeWidth={2} />
                                        </button>
                                    ) : undefined
                                }
                                className="mr-3 w-full shrink-0 sm:w-60"
                                labelClassName="text-[13px]"
                            >
                                <Input
                                    id="question-search"
                                    type="text"
                                    inputMode="search"
                                    autoComplete="off"
                                    value={search}
                                    onChange={(event) => onSearchChange(event.target.value)}
                                    placeholder={t('failure_questions.search_placeholder')}
                                    aria-label={t('failure_questions.search_placeholder')}
                                    className={toolbarInputClass}
                                />
                            </FormField>
                            <FormField
                                label={t('failure_report.failure_type')}
                                htmlFor="question-failure-type"
                                className="mr-3 w-full shrink-0 sm:w-56"
                                labelClassName="text-[13px]"
                                reserveMessageSpace={false}
                            >
                                <Select
                                    value={filters.failure_type}
                                    onValueChange={(value) =>
                                        visit({ failure_type: value as QuestionFilters['failure_type'], page: 1 })
                                    }
                                >
                                    <SelectTrigger id="question-failure-type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('failure_questions.all_types')}</SelectItem>
                                        <SelectItem value="global">
                                            {t('failure_questions.global_questions')}
                                        </SelectItem>
                                        {questionTypes.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {t(`failure_report.${type}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label={t('common.start_date')}
                                htmlFor="question-from"
                                error={dateError}
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="question-from"
                                    value={from}
                                    max={to || undefined}
                                    onChange={(value) => updateDate('from', value)}
                                />
                            </FormField>
                            <FormField
                                label={t('common.end_date')}
                                htmlFor="question-to"
                                error={dateError}
                                icon={CalendarIcon}
                                className="mr-3 w-full shrink-0 sm:w-40"
                                labelClassName="text-[13px]"
                            >
                                <DatePicker
                                    id="question-to"
                                    value={to}
                                    min={from || undefined}
                                    onChange={(value) => updateDate('to', value)}
                                />
                            </FormField>
                        </div>
                    }
                    columns={[
                        {
                            id: 'question',
                            header: t('failure_questions.question'),
                            mobile: 'title',
                            className: 'max-w-80 whitespace-normal',
                            sortable: true,
                            cell: (question) => {
                                const label =
                                    locale === 'my'
                                        ? question.question_my || question.question_en
                                        : locale === 'zh'
                                          ? question.question_zh || question.question_en
                                          : question.question_en;

                                return (
                                    <p className="font-medium" title={label}>
                                        {truncateText(label, 30)}
                                    </p>
                                );
                            },
                        },
                        {
                            id: 'failure_type',
                            header: t('failure_report.failure_type'),
                            mobile: 'badge',
                            sortable: true,
                            cell: (question) =>
                                question.failure_type ? (
                                    <Badge variant="outline">{t(`failure_report.${question.failure_type}`)}</Badge>
                                ) : (
                                    <Badge>{t('failure_questions.global_questions')}</Badge>
                                ),
                        },
                        {
                            id: 'field_type',
                            header: t('failure_questions.field_type'),
                            mobile: 'meta',
                            sortable: true,
                            cell: (question) => (
                                <>
                                    <div>{t(`failure_questions.field_types.${question.field_type}`)}</div>
                                    {question.options?.length ? (
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            {t('failure_questions.options_count').replace(
                                                ':count',
                                                String(question.options.length),
                                            )}
                                        </p>
                                    ) : null}
                                    {question.is_required ? (
                                        <p className="mt-1 text-[11px] text-primary">
                                            {t('failure_questions.required')}
                                        </p>
                                    ) : null}
                                </>
                            ),
                        },
                        {
                            id: 'status',
                            header: t('common.status'),
                            mobile: 'badge',
                            sortable: true,
                            cell: (question) => <StatusBadge status={question.is_active ? 'active' : 'inactive'} />,
                        },
                        {
                            id: 'sort_order',
                            header: t('cms.sort_order'),
                            sortable: true,
                            cell: (question) => question.sort_order,
                        },
                    ]}
                    actions={(question) => {
                        const index = questions.data.findIndex((item) => item.id === question.id);
                        return (
                            <>
                                {filters.failure_type !== 'all' &&
                                filters.sort === 'sort_order' &&
                                filters.direction === 'asc' &&
                                canUpdate ? (
                                    <>
                                        <TableActionButton
                                            label={t('failure_questions.move_up')}
                                            icon={ArrowUpIcon}
                                            disabled={index === 0}
                                            onClick={() => reorder(index, -1)}
                                        />
                                        <TableActionButton
                                            label={t('failure_questions.move_down')}
                                            icon={ArrowDownIcon}
                                            disabled={index === questions.data.length - 1}
                                            onClick={() => reorder(index, 1)}
                                        />
                                    </>
                                ) : null}
                                {canUpdate ? (
                                    <>
                                        <TableActionButton
                                            label={
                                                question.is_active
                                                    ? t('failure_questions.deactivate')
                                                    : t('failure_questions.activate')
                                            }
                                            icon={question.is_active ? EyeOffIcon : EyeIcon}
                                            onClick={() =>
                                                router.patch(
                                                    `${indexUrl}/${question.id}/toggle-active`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                        <TableActionButton
                                            label={t('common.edit')}
                                            icon={PencilIcon}
                                            tone="edit"
                                            onClick={() => openEdit(question)}
                                        />
                                    </>
                                ) : null}
                                {canDelete ? (
                                    <TableActionButton
                                        label={t('common.delete')}
                                        icon={Trash2Icon}
                                        tone="danger"
                                        onClick={() => setDeletingQuestion(question)}
                                    />
                                ) : null}
                            </>
                        );
                    }}
                />
            </PageContent>

            <QuestionFormDialog
                open={formOpen}
                onOpenChange={(open) => {
                    setFormOpen(open);
                    if (!open) setEditingQuestion(null);
                }}
                question={editingQuestion}
            />
            <ConfirmDialog
                open={deletingQuestion !== null}
                onOpenChange={(open) => {
                    if (!open && !deleteProcessing) setDeletingQuestion(null);
                }}
                title={t('failure_questions.delete_title')}
                description={t('failure_questions.delete_description')}
                confirmLabel={t('common.delete')}
                destructive
                processing={deleteProcessing}
                onConfirm={removeQuestion}
            />
        </>
    );
}

function QuestionFormDialog({
    open,
    onOpenChange,
    question,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    question: FailureQuestion | null;
}) {
    const { t } = useTranslation();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={question ? t('failure_questions.edit_question') : t('failure_questions.add_question')}
            description={t('failure_questions.form_description')}
            icon={question ? PencilIcon : CirclePlusIcon}
            size="2xl"
        >
            {open ? (
                <QuestionFormBody
                    key={question ? `edit-${question.id}` : 'create'}
                    question={question}
                    onClose={() => onOpenChange(false)}
                />
            ) : null}
        </FormDialog>
    );
}

function QuestionFormBody({ question, onClose }: { question: FailureQuestion | null; onClose: () => void }) {
    const { t } = useTranslation();
    const isEdit = question !== null;
    const form = useForm<QuestionFormData>(questionFormData(question));
    const isChoice = choiceFieldTypes.includes(form.data.field_type);
    const languages = ['en', 'my', 'zh'] as const;
    const [submitted, setSubmitted] = useState(false);
    const [touched, setTouched] = useState({
        question_en: false,
        question_my: false,
        question_zh: false,
        field_type: false,
        sort_order: false,
    });
    const [touchedOptions, setTouchedOptions] = useState<Record<string, boolean>>({});

    const markTouched = (field: keyof typeof touched) => {
        setTouched((current) => ({ ...current, [field]: true }));
    };

    const fieldState = (field: 'field_type' | 'sort_order' | 'question_en' | 'question_my' | 'question_zh') => {
        if (!submitted && !touched[field]) return 'idle';
        return form.errors[field] || validateFailureQuestionField(field, form.data, t) ? 'error' : 'success';
    };

    const fieldError = (field: 'field_type' | 'sort_order' | 'question_en' | 'question_my' | 'question_zh') => {
        if (!submitted && !touched[field]) return undefined;
        return form.errors[field] || validateFailureQuestionField(field, form.data, t);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitted(true);
        setTouched({
            question_en: true,
            question_my: true,
            question_zh: true,
            field_type: true,
            sort_order: true,
        });

        const errors = validateFailureQuestion(form.data, t);
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }
        form.clearErrors();

        const options = isChoice ? form.data.options : null;
        form.transform((data) => ({
            ...data,
            options,
            sort_order: data.sort_order ?? question?.sort_order ?? null,
        }));

        if (isEdit && question) {
            form.put(`${indexUrl}/${question.id}`, {
                preserveScroll: true,
                onSuccess: onClose,
            });
        } else {
            form.post(indexUrl, {
                preserveScroll: true,
                onSuccess: onClose,
            });
        }
    };

    const updateOption = (index: number, language: keyof ChoiceOption, value: string) => {
        const options = [...(form.data.options ?? [])];
        options[index] = { ...options[index], [language]: value };
        form.setData('options', options);
    };

    const handleSortOrderChange = (value: string) => {
        if (!/^\d*$/.test(value)) return;

        const normalizedValue = value.replace(/^0+(?=\d)/, '');
        form.setData('sort_order', normalizedValue === '' ? null : Number(normalizedValue));
        form.clearErrors('sort_order');
        markTouched('sort_order');
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <div className="flex-1 space-y-4 overflow-y-auto p-4 sm:p-5">
                <div className="grid gap-3 sm:grid-cols-3">
                    <FormField
                        label={t('failure_questions.applies_to')}
                        htmlFor="question-scope"
                        error={form.errors.failure_type}
                        required
                    >
                        <Select
                            value={form.data.failure_type ?? 'global'}
                            onValueChange={(value) =>
                                form.setData('failure_type', value === 'global' ? null : (value as FailureType))
                            }
                        >
                            <SelectTrigger id="question-scope">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="global">{t('failure_questions.global_questions')}</SelectItem>
                                {questionTypes.map((type) => (
                                    <SelectItem key={type} value={type}>
                                        {t(`failure_report.${type}`)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        label={t('failure_questions.required')}
                        htmlFor="question-required"
                        reserveMessageSpace={false}
                    >
                        <label className="flex h-10 items-center gap-2 rounded-md border border-border/70 px-3 text-sm">
                            <input
                                id="question-required"
                                type="checkbox"
                                checked={form.data.is_required}
                                onChange={(event) => form.setData('is_required', event.target.checked)}
                                className="size-4 accent-primary"
                            />
                            <span>{t('failure_questions.answer_required')}</span>
                        </label>
                    </FormField>

                    <FormField
                        label={t('failure_questions.sort_order')}
                        htmlFor="question-sort-order"
                        error={fieldError('sort_order')}
                        icon={HashIcon}
                    >
                        <Input
                            id="question-sort-order"
                            type="number"
                            value={String(form.data.sort_order ?? '')}
                            aria-invalid={fieldState('sort_order') === 'error'}
                            className={cn('w-full', formControlStateClass(fieldState('sort_order')))}
                            onKeyDown={(event) => {
                                if (['e', 'E', '+', '-'].includes(event.key)) event.preventDefault();
                            }}
                            onBlur={() => markTouched('sort_order')}
                            onChange={(event) => handleSortOrderChange(event.target.value)}
                        />
                    </FormField>
                </div>

                <div className="grid gap-3 md:grid-cols-3">
                    {languages.map((language) => {
                        const field = `question_${language}` as const;
                        const label = t(`failure_questions.question_${language}`);
                        const id = `question-${language}`;

                        return (
                            <FormField key={language} label={label} htmlFor={id} error={fieldError(field)} required>
                                {form.data.field_type === 'textarea' ? (
                                    <Textarea
                                        id={id}
                                        value={form.data[field]}
                                        aria-invalid={fieldState(field) === 'error'}
                                        className={formControlStateClass(fieldState(field))}
                                        onBlur={() => markTouched(field)}
                                        onChange={(event) => {
                                            form.setData(field, event.target.value);
                                            form.clearErrors(field);
                                            markTouched(field);
                                        }}
                                    />
                                ) : (
                                    <Input
                                        id={id}
                                        value={form.data[field]}
                                        aria-invalid={fieldState(field) === 'error'}
                                        className={formControlStateClass(fieldState(field))}
                                        onBlur={() => markTouched(field)}
                                        onChange={(event) => {
                                            form.setData(field, event.target.value);
                                            form.clearErrors(field);
                                            markTouched(field);
                                        }}
                                    />
                                )}
                            </FormField>
                        );
                    })}
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <FormField
                        label={t('failure_questions.field_type')}
                        htmlFor="question-field-type"
                        error={fieldError('field_type')}
                        required
                    >
                        <Select
                            value={form.data.field_type}
                            onValueChange={(value) => {
                                const fieldType = value as FieldType;
                                form.setData('field_type', fieldType);
                                form.clearErrors('field_type');
                                markTouched('field_type');
                                form.setData(
                                    'options',
                                    choiceFieldTypes.includes(fieldType) ? (form.data.options ?? [emptyOption]) : null,
                                );
                            }}
                        >
                            <SelectTrigger
                                id="question-field-type"
                                aria-invalid={fieldState('field_type') === 'error'}
                                className={formControlStateClass(fieldState('field_type'))}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {fieldTypes.map((type) => (
                                    <SelectItem key={type} value={type}>
                                        {t(`failure_questions.field_types.${type}`)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                </div>

                {isChoice ? (
                    <section className="space-y-3 rounded-lg border border-border/70 p-3">
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <h3 className="text-sm font-medium">{t('failure_questions.options')}</h3>
                                <p className="text-xs text-muted-foreground">{t('failure_questions.options_help')}</p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    {
                                        form.clearErrors('options');
                                        form.setData('options', [...(form.data.options ?? []), { ...emptyOption }]);
                                    }
                                }
                            >
                                <PlusIcon />
                                {t('failure_questions.add_option')}
                            </Button>
                        </div>
                        {form.errors.options ? <p className="text-xs text-danger">{form.errors.options}</p> : null}
                        {(form.data.options ?? []).map((option, index) => (
                            <div
                                key={index}
                                className="grid gap-2 rounded-md bg-muted/30 p-3 md:grid-cols-[repeat(3,minmax(0,1fr))_auto]"
                            >
                                {languages.map((language) => {
                                    const fieldKey = `${index}.${language}`;
                                    const errorKey: `options.${number}.${keyof ChoiceOption}` =
                                        `options.${index}.${language}`;
                                    const error =
                                        form.errors[errorKey] || validateFailureQuestionOption(option, language, t);
                                    const showValidation = submitted || touchedOptions[fieldKey];
                                    const state = showValidation ? (error ? 'error' : 'success') : 'idle';

                                    return (
                                        <FormField
                                            key={language}
                                            label={t(`language.${language}`)}
                                            htmlFor={`option-${index}-${language}`}
                                            error={showValidation ? error : undefined}
                                            reserveMessageSpace={false}
                                        >
                                            <Input
                                                id={`option-${index}-${language}`}
                                                value={option[language]}
                                                aria-invalid={state === 'error'}
                                                className={formControlStateClass(state)}
                                                onBlur={() =>
                                                    setTouchedOptions((current) => ({
                                                        ...current,
                                                        [fieldKey]: true,
                                                    }))
                                                }
                                                onChange={(event) => {
                                                    updateOption(index, language, event.target.value);
                                                    form.clearErrors(errorKey);
                                                    setTouchedOptions((current) => ({
                                                        ...current,
                                                        [fieldKey]: true,
                                                    }));
                                                }}
                                            />
                                        </FormField>
                                    );
                                })}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="self-end text-danger"
                                    aria-label={t('failure_questions.remove_option')}
                                    onClick={() =>
                                        form.setData(
                                            'options',
                                            (form.data.options ?? []).filter((_, optionIndex) => optionIndex !== index),
                                        )
                                    }
                                >
                                    <Trash2Icon />
                                </Button>
                            </div>
                        ))}
                    </section>
                ) : null}

            </div>
            <FormActionBar mode={isEdit ? 'edit' : 'create'} onCancel={onClose} processing={form.processing} />
        </form>
    );
}
