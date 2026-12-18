import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { CheckIcon, CircleAlertIcon, FileUp, LoaderCircleIcon } from 'lucide-react';

import { FormActionBar, formActionSubmitClass } from '@/components/FormActionBar';
import { FormDialog } from '@/components/FormDialog';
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
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/useTranslation';

type ImportPreview = {
    total_rows: number;
    states: number;
    regions: number;
    areas: number;
    rows: {
        state: PreviewLocation;
        region: PreviewLocation;
        area: PreviewLocation;
    }[];
};

type PreviewLocation = {
    name_en: string;
    name_my: string;
    name_zh: string;
    latitude: string;
    longitude: string;
};

type ImportError = {
    key: string;
    replace?: Record<string, string | number>;
};

type RegionImportDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onImportingChange: (importing: boolean) => void;
};

export function RegionImportDialog({ open, onOpenChange, onImportingChange }: RegionImportDialogProps) {
    const { t } = useTranslation();
    const fileInputRef = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const [checkedFile, setCheckedFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<ImportPreview | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [importError, setImportError] = useState<ImportError | null>(null);
    const [checking, setChecking] = useState(false);
    const [importing, setImporting] = useState(false);
    const [dragging, setDragging] = useState(false);
    const checkRequestId = useRef(0);

    useEffect(() => {
        if (!open) {
            checkRequestId.current++;
            setFile(null);
            setCheckedFile(null);
            setPreview(null);
            setError(null);
            setChecking(false);
            setDragging(false);

            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
        }
    }, [open]);

    const handleSelectedFile = (selectedFile: File | null) => {
        if (checking || importing) {
            return;
        }

        checkRequestId.current++;
        setFile(null);
        setCheckedFile(null);
        setPreview(null);
        setError(null);

        if (!selectedFile) {
            return;
        }

        const fileName = selectedFile.name.toLowerCase();
        if (selectedFile.type !== 'text/csv' && !fileName.endsWith('.csv')) {
            setError(t('regions.import_csv.csv_only'));
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            return;
        }

        setFile(selectedFile);
    };

    const handleBrowse = () => {
        if (!checking && !importing) {
            fileInputRef.current?.click();
        }
    };

    const translatedError = (detail: ImportError) =>
        t(detail.key).replace(/:([a-z_]+)/g, (_, key: string) => String(detail.replace?.[key] ?? `:${key}`));
    const importErrorMessage = importError ? translatedError(importError) : null;

    const handleCheck = async () => {
        if (!file) {
            setError(t('regions.import_csv.required'));
            return;
        }

        setChecking(true);
        setError(null);
        setPreview(null);
        setCheckedFile(null);
        const requestId = ++checkRequestId.current;

        try {
            const formData = new FormData();
            formData.append('file', file);
            const xsrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
            const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length)) : '';
            const response = await fetch('/regions/validate-import', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
                body: formData,
            });
            const data = (await response.json()) as ImportPreview | { error: ImportError };
            if (checkRequestId.current !== requestId) {
                return;
            }

            if (!response.ok) {
                const detail = 'error' in data ? data.error : null;
                setError(detail ? translatedError(detail) : t('csv.import_errors.read_failed'));
                return;
            }

            setPreview(data as ImportPreview);
            setCheckedFile(file);
        } catch {
            if (checkRequestId.current === requestId) {
                setError(t('csv.import_errors.read_failed'));
            }
        } finally {
            if (checkRequestId.current === requestId) {
                setChecking(false);
            }
        }
    };

    const handleImport = () => {
        if (!file || checkedFile !== file) {
            return;
        }

        setImportError(null);
        setImporting(true);
        onImportingChange(true);
        onOpenChange(false);
        router.post(
            '/regions/import',
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { import_error?: ImportError | null } }).flash;
                    if (flash?.import_error) {
                        setImportError(flash.import_error);
                        onOpenChange(false);
                        return;
                    }

                    onOpenChange(false);
                },
                onError: () => {
                    setImportError({ key: 'csv.import_errors.read_failed' });
                    onOpenChange(false);
                },
                onFinish: () => {
                    setImporting(false);
                    onImportingChange(false);
                },
            },
        );
    };

    return (
        <>
            <FormDialog
                open={open}
                onOpenChange={(nextOpen) => {
                    if (!importing || nextOpen) {
                        onOpenChange(nextOpen);
                    }
                }}
                title={t('regions.import_csv.label')}
                description={t('regions.import_csv.description')}
                icon={FileUp}
                size="2xl"
            >
                <form
                    className="flex min-h-0 flex-1 flex-col"
                    onSubmit={(event) => {
                        event.preventDefault();
                        handleImport();
                    }}
                >
                    <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-5">
                        <div className="flex flex-col gap-2">
                            <label className="text-sm font-medium text-foreground">
                                {t('regions.import_csv.file')}
                            </label>
                            <div className="relative">
                                <Input
                                    ref={fileInputRef}
                                    id="region-csv"
                                    type="file"
                                    accept=".csv,text/csv"
                                    disabled={checking || importing}
                                    onChange={(event) => handleSelectedFile(event.target.files?.[0] ?? null)}
                                    aria-invalid={!!error}
                                    className="sr-only"
                                />
                                <div
                                    role="button"
                                    tabIndex={checking || importing ? -1 : 0}
                                    aria-disabled={checking || importing}
                                    onClick={handleBrowse}
                                    onKeyDown={(event) => {
                                        if (!checking && !importing && (event.key === 'Enter' || event.key === ' ')) {
                                            event.preventDefault();
                                            handleBrowse();
                                        }
                                    }}
                                    onDragOver={(event) => {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        if (!checking && !importing) setDragging(true);
                                    }}
                                    onDragEnter={(event) => {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        if (!checking && !importing) setDragging(true);
                                    }}
                                    onDragLeave={(event) => {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        setDragging(false);
                                    }}
                                    onDrop={(event) => {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        setDragging(false);
                                        if (!checking && !importing) {
                                            handleSelectedFile(event.dataTransfer.files?.[0] ?? null);
                                        }
                                    }}
                                    className={[
                                        'flex min-h-32 w-full flex-col items-center justify-center',
                                        'rounded-[10px] border-2 border-dashed px-6 py-6 text-center',
                                        'transition-all duration-200',
                                        checking || importing ? 'cursor-not-allowed opacity-60' : 'cursor-pointer',
                                        error
                                            ? 'border-danger bg-danger/5'
                                            : dragging
                                              ? 'border-primary bg-primary/15 shadow-[0_10px_28px_rgb(23_50_54/0.10)]'
                                              : 'border-primary/35 bg-[linear-gradient(180deg,hsl(var(--primary)/0.08),hsl(var(--primary)/0.02))] hover:border-primary hover:bg-primary/10 hover:shadow-[0_10px_28px_rgb(23_50_54/0.08)]',
                                    ].join(' ')}
                                >
                                    <span
                                        className={[
                                            'flex size-10 items-center justify-center rounded-full',
                                            'bg-primary/12 text-primary',
                                            'shadow-[0_0_0_6px_hsl(var(--primary)/0.06)]',
                                            'transition-transform duration-200',
                                            dragging ? 'scale-110' : '',
                                        ].join(' ')}
                                    >
                                        <FileUp className="size-5" strokeWidth={1.6} />
                                    </span>
                                    <p className="mt-2.5 text-[12px] font-medium leading-5 text-foreground">
                                        {dragging
                                            ? t('regions.import_csv.drop_csv_here')
                                            : file
                                              ? file.name
                                              : t('regions.import_csv.drag_drop_csv')}
                                    </p>
                                    <p className="mt-0.5 text-[10px] leading-4 text-muted-foreground">
                                        {t('regions.import_csv.csv_only')}
                                    </p>
                                    <span
                                        className={[
                                            'mt-2.5 inline-flex h-7 items-center justify-center',
                                            'rounded-[4px] bg-primary px-2.5',
                                            'text-[11px] font-medium text-primary-foreground shadow-sm',
                                        ].join(' ')}
                                    >
                                        {t('regions.import_csv.browse_csv')}
                                    </span>
                                </div>
                            </div>
                            {error ? <p className="text-sm text-danger">{error}</p> : null}
                        </div>

                        {preview ? (
                            <section className="min-h-0 space-y-2">
                                <p className="flex items-center gap-2 text-sm font-medium text-foreground">
                                    <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground">
                                        <CheckIcon className="size-3.5" strokeWidth={2} />
                                    </span>
                                    {t('regions.import_csv.checked').replace(
                                        ':rows',
                                        preview.total_rows.toLocaleString(),
                                    )}
                                </p>
                                <div className="rounded-[6px] border border-border bg-surface p-3 text-sm text-muted-foreground">
                                    {t('regions.import_csv.preview')
                                        .replace(':states', preview.states.toLocaleString())
                                        .replace(':regions', preview.regions.toLocaleString())
                                        .replace(':areas', preview.areas.toLocaleString())}
                                </div>
                                <div className="max-h-64 overflow-auto rounded-[6px] border border-border bg-surface">
                                    <table className="w-full min-w-[900px] table-fixed text-left text-sm">
                                        <thead className="sticky top-0 bg-muted text-xs text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2 font-medium">{t('regions.state_name')}</th>
                                                <th className="px-3 py-2 font-medium">{t('regions.region_name')}</th>
                                                <th className="px-3 py-2 font-medium">{t('regions.area_name')}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.rows.map((row, index) => (
                                                <tr
                                                    key={`${row.state.name_en}-${row.region.name_en}-${row.area.name_en}-${index}`}
                                                    className="border-t border-border/70"
                                                >
                                                    {(['state', 'region', 'area'] as const).map((type) => {
                                                        const location = row[type];

                                                        return (
                                                            <td key={type} className="px-3 py-2 align-top">
                                                                <p className="break-words font-medium text-foreground">
                                                                    {location.name_en}
                                                                </p>
                                                                <p className="break-words text-xs text-muted-foreground">
                                                                    MY: {location.name_my}
                                                                </p>
                                                                <p className="break-words text-xs text-muted-foreground">
                                                                    ZH: {location.name_zh}
                                                                </p>
                                                                <p className="break-words text-xs text-muted-foreground">
                                                                    {t('regions.latitude')}: {location.latitude},{' '}
                                                                    {t('regions.longitude')}: {location.longitude}
                                                                </p>
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        ) : null}
                    </div>

                    <FormActionBar
                        mode="create"
                        processing={checking || importing}
                        onCancel={() => onOpenChange(false)}
                    >
                        {!preview ? (
                            <Button
                                type="button"
                                className={formActionSubmitClass}
                                variant="outline"
                                disabled={!file || checking || importing}
                                onClick={handleCheck}
                            >
                                {checking ? (
                                    <LoaderCircleIcon className="size-3.5 animate-spin" />
                                ) : (
                                    <CheckIcon className="size-3.5" />
                                )}
                                {checking ? t('regions.import_csv.checking') : t('regions.import_csv.check')}
                            </Button>
                        ) : (
                            <Button
                                type="submit"
                                className={formActionSubmitClass}
                                variant="primary"
                                disabled={!file || checkedFile !== file || importing}
                            >
                                {importing ? (
                                    <LoaderCircleIcon className="size-3.5 animate-spin" />
                                ) : null}
                                {importing
                                    ? t('regions.import_csv.importing')
                                    : t('regions.import_csv.import')}
                            </Button>
                        )}
                    </FormActionBar>
                </form>
            </FormDialog>
            <Dialog
                open={importError !== null}
                onOpenChange={(isOpen) => {
                    if (!isOpen) {
                        setImportError(null);
                    }
                }}
            >
                <DialogContent dismissOnOutsideClick dismissOnEscape className="w-[min(100%-2rem,520px)]">
                    <DialogHeader className="text-left">
                        <DialogTitle className="flex items-center gap-2 text-danger">
                            <CircleAlertIcon className="size-5" />
                            {t('csv.import_errors.title')}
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
