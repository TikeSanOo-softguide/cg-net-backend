import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { DownloadIcon } from 'lucide-react';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { RegionDataTable, type RegionFilters } from '@/components/region/shared/RegionDataTable';
import { RegionFormDialog, type StateRow, type RegionRow, type AreaRow } from '@/components/region/RegionFormDialog';
import { RegionImportDialog } from '@/components/region/RegionImportDialog';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/components/Pagination';
import { useTranslation } from '@/hooks/useTranslation';
import { useCan } from '@/hooks/useCan';
import { truncateText } from '@/lib/utils';

type RegionIndexProps = {
    states: Paginated<StateRow>;
    stateFilters: RegionFilters;
    formStates: StateRow[];

    regions: Paginated<RegionRow>;
    regionFilters: RegionFilters;
    formRegions: RegionRow[];

    areas: Paginated<AreaRow>;
    areaFilters: RegionFilters;
};

type FormTarget =
    | {
          type: 'state';
          item: StateRow | null;
      }
    | {
          type: 'region';
          item: RegionRow | null;
      }
    | {
          type: 'area';
          item: AreaRow | null;
      }
    | null;

export default function RegionIndex({
    states,
    stateFilters,
    formStates,
    regions,
    regionFilters,
    formRegions,
    areas,
    areaFilters,
}: RegionIndexProps) {
    const { t, locale } = useTranslation();
    const can = useCan();

    const [formTarget, setFormTarget] = useState<FormTarget>(null);
    const [importOpen, setImportOpen] = useState(false);
    const [importSubmitting, setImportSubmitting] = useState(false);

    const getName = (row: StateRow | RegionRow | AreaRow): string => {
        switch (locale) {
            case 'my':
                return row.name_my ?? row.name_en ?? '';

            case 'zh':
                return row.name_zh ?? row.name_en ?? '';

            default:
                return row.name_en ?? '';
        }
    };

    const openCreate = (type: 'state' | 'region' | 'area') => {
        setFormTarget({
            type,
            item: null,
        } as FormTarget);
    };

    const openEdit = (type: 'state' | 'region' | 'area', item: StateRow | RegionRow | AreaRow) => {
        setFormTarget({
            type,
            item,
        } as FormTarget);
    };

    const closeForm = () => {
        setFormTarget(null);
    };

    const downloadSampleCsv = () => {
        const headers = [
            'state_name_en*',
            'state_name_my*',
            'state_name_zh*',
            'state_latitude*',
            'state_longitude*',
            'region_name_en*',
            'region_name_my*',
            'region_name_zh*',
            'region_latitude*',
            'region_longitude*',
            'area_name_en*',
            'area_name_my*',
            'area_name_zh*',
            'area_latitude*',
            'area_longitude*',
        ];
        const rows = [
            [
                'State (English)',
                'State (Myanmar)',
                'State (Chinese)',
                '0.0000000',
                '0.0000000',
                'Region (English)',
                'Region (Myanmar)',
                'Region (Chinese)',
                '0.0000000',
                '0.0000000',
                'Area (English)',
                'Area (Myanmar)',
                'Area (Chinese)',
                '0.0000000',
                '0.0000000',
            ],
        ];
        const escapeCsvValue = (value: string) => `"${value.replace(/"/g, '""')}"`;
        const csv = [headers, ...rows].map((row) => row.map(escapeCsvValue).join(',')).join('\r\n');
        const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'sample_areas.csv';
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <>
            <Head title={t('menu.regions')} />

            <PageContent>
                <PageHeader
                    actions={
                        can('regions.create') ? (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={importSubmitting}
                                    onClick={downloadSampleCsv}
                                >
                                    <DownloadIcon className="size-3.5" />
                                    {t('regions.import_csv.download_sample')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="bg-primary text-white hover:bg-sidebar-item-hover hover:text-white [&_svg]:text-white"
                                    disabled={importSubmitting}
                                    onClick={() => setImportOpen(true)}
                                >
                                    {t('regions.import_csv.label')}
                                </Button>
                            </>
                        ) : null
                    }
                />

                <div className="grid grid-cols-1 items-stretch gap-6 xl:grid-cols-2">
                    <RegionDataTable
                        titleKey="menu.states"
                        createLabelKey="regions.create_state"
                        searchLabelKey="regions.search_state"
                        deleteTitleKey="regions.delete_state_title"
                        deleteDescriptionKey="regions.delete_state_description"
                        bulkDeleteTitleKey="regions.bulk_delete_states_title"
                        bulkDeleteDescriptionKey="regions.bulk_delete_states_description"
                        searchParam="state_search"
                        indexHref="/regions"
                        destroyBase="/regions/states"
                        items={states}
                        filters={stateFilters}
                        onCreate={() => openCreate('state')}
                        onEdit={(row) => openEdit('state', row)}
                        columns={[
                            {
                                id: 'title',
                                header: t('regions.state_name'),
                                mobile: 'title',
                                className: 'font-medium',
                                cell: (row) => truncateText(getName(row), 20),
                            },
                        ]}
                    />

                    <RegionDataTable
                        titleKey="menu.regions"
                        createLabelKey="regions.create_region"
                        searchLabelKey="regions.search_region"
                        deleteTitleKey="regions.delete_region_title"
                        deleteDescriptionKey="regions.delete_region_description"
                        bulkDeleteTitleKey="regions.bulk_delete_regions_title"
                        bulkDeleteDescriptionKey="regions.bulk_delete_regions_description"
                        searchParam="region_search"
                        indexHref="/regions"
                        destroyBase="/regions/regions"
                        items={regions}
                        filters={regionFilters}
                        onCreate={() => openCreate('region')}
                        onEdit={(row) => openEdit('region', row)}
                        columns={[
                            {
                                id: 'title',
                                header: t('regions.region_name'),
                                mobile: 'title',
                                className: 'font-medium',
                                cell: (row) => truncateText(getName(row), 20),
                            },
                            {
                                id: 'state',
                                header: t('regions.state_name'),
                                mobile: 'subtitle',
                                cell: (row) =>
                                    locale === 'my'
                                        ? truncateText(row.state_name_my ?? row.state_name_en ?? '-', 20)
                                        : locale === 'zh'
                                          ? truncateText(row.state_name_zh ?? row.state_name_en ?? '-', 20)
                                          : truncateText(row.state_name_en ?? '-', 20),
                            },
                        ]}
                    />
                </div>

                <RegionDataTable
                    titleKey="menu.areas"
                    createLabelKey="regions.create_area"
                    searchLabelKey="regions.search_area"
                    deleteTitleKey="regions.delete_area_title"
                    deleteDescriptionKey="regions.delete_area_description"
                    bulkDeleteTitleKey="regions.bulk_delete_areas_title"
                    bulkDeleteDescriptionKey="regions.bulk_delete_areas_description"
                    searchParam="area_search"
                    indexHref="/regions"
                    destroyBase="/regions/areas"
                    items={areas}
                    filters={areaFilters}
                    onCreate={() => openCreate('area')}
                    onEdit={(row) => openEdit('area', row)}
                    columns={[
                        {
                            id: 'title',
                            header: t('regions.area_name'),
                            mobile: 'title',
                            className: 'w-[320px] max-w-[320px] font-medium',
                            headerClassName: 'w-[320px] max-w-[320px]',
                            cell: (row) => (
                                <span className="block max-w-full truncate">{truncateText(getName(row), 50)}</span>
                            ),
                        },
                        {
                            id: 'region',
                            header: t('regions.region_name'),
                            mobile: 'subtitle',
                            className: 'w-[180px] max-w-[180px]',
                            headerClassName: 'w-[180px] max-w-[180px]',
                            cell: (row) => {
                                const name =
                                    locale === 'my'
                                        ? (row.region_name_my ?? row.region_name_en ?? '-')
                                        : locale === 'zh'
                                          ? (row.region_name_zh ?? row.region_name_en ?? '-')
                                          : (row.region_name_en ?? '-');

                                return <span className="block max-w-full truncate">{truncateText(name, 30)}</span>;
                            },
                        },
                        {
                            id: 'state',
                            header: t('regions.state_name'),
                            mobile: 'meta',
                            className: 'w-[180px] max-w-[180px]',
                            headerClassName: 'w-[180px] max-w-[180px]',
                            cell: (row) => {
                                const name =
                                    locale === 'my'
                                        ? (row.state_name_my ?? row.state_name_en ?? '-')
                                        : locale === 'zh'
                                          ? (row.state_name_zh ?? row.state_name_en ?? '-')
                                          : (row.state_name_en ?? '-');

                                return <span className="block max-w-full truncate">{truncateText(name, 30)}</span>;
                            },
                        },
                    ]}
                />
            </PageContent>

            {formTarget && (
                <RegionFormDialog
                    open={true}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeForm();
                        }
                    }}
                    type={formTarget.type}
                    item={formTarget.item}
                    states={formStates}
                    regions={formRegions}
                    areas={areas.data}
                />
            )}
            <RegionImportDialog
                open={importOpen}
                onOpenChange={setImportOpen}
                onImportingChange={setImportSubmitting}
            />
        </>
    );
}
