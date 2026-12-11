import { useState } from 'react';
import { Head } from '@inertiajs/react';

import { CmsIndexPage, type CmsFilters } from '@/components/cms/shared/CmsIndexPage';
import { GalleryFormDialog, type GalleryItem } from '@/components/cms/gallery/GalleryFormDialog';
import { NoImage } from '@/components/ui/no-image';
import type { Paginated } from '@/components/Pagination';
import { useTranslation } from '@/hooks/useTranslation';
import { truncateText } from '@/lib/utils';

type Props = {
    items: Paginated<GalleryItem>;
    filters: CmsFilters;
};

export default function GalleryIndex({ items, filters }: Props) {
    const { t, locale } = useTranslation();

    const [formOpen, setFormOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<GalleryItem | null>(null);

    const getLabel = (row: GalleryItem): string => {
        switch (locale) {
            case 'my':
                return row.label_my ?? row.label_en ?? '';

            case 'zh':
                return row.label_zh ?? row.label_en ?? '';

            default:
                return row.label_en ?? '';
        }
    };

    return (
        <>
            <Head title={t('menu.cms_gallery')} />
            <CmsIndexPage
                createLabelKey="cms.create_gallery"
                searchPlaceholderKey="cms.gallery.search_placeholder"
                indexHref="/cms/gallery"
                destroyBase="/cms/gallery"
                items={items}
                filters={filters}
                deleteTitleKey="cms.gallery.delete_title"
                deleteDescriptionKey="cms.gallery.delete_description"
                bulkDeleteTitleKey="cms.gallery.bulk_delete_title"
                bulkDeleteDescriptionKey="cms.gallery.bulk_delete_description"
                onCreate={() => {
                    setEditingItem(null);
                    setFormOpen(true);
                }}
                onEdit={(row) => {
                    setEditingItem({
                        id: row.id,
                        label_en: row.label_en,
                        label_my: row.label_my,
                        label_zh: row.label_zh,
                        image_url: row.image_url,
                        created_at: row.created_at,
                        updated_at: row.updated_at,
                    });

                    setFormOpen(true);
                }}
                formDialog={
                    <GalleryFormDialog
                        open={formOpen}
                        onOpenChange={(open) => {
                            setFormOpen(open);

                            if (!open) {
                                setEditingItem(null);
                            }
                        }}
                        item={editingItem}
                    />
                }
                columns={[
                    {
                        id: 'image',
                        header: t('cms.image'),
                        mobile: 'image',
                        className: 'font-medium',
                        cell: (row) => {
                            const imageUrl = row.image_url;
                            return imageUrl ? (
                                <img
                                    src={imageUrl}
                                    alt=""
                                    width={220}
                                    height={90}
                                    className="h-[90px] w-[220px] rounded object-cover"
                                />
                            ) : (
                                <NoImage width={220} height={90} />
                            );
                        },
                    },
                    {
                        id: 'label',
                        header: t('cms.label'),
                        mobile: 'title',
                        className: 'font-medium',
                        cell: (row) => {
                            const label = getLabel(row);

                            return (
                                <span className="block max-w-full truncate leading-[1.7]">
                                    {label?.trim() ? truncateText(label, 30) : '—'}
                                </span>
                            );
                        },
                    },
                ]}
            />
        </>
    );
}
