import { useState } from 'react';
import { Head } from '@inertiajs/react';

import { CmsIndexPage, type CmsFilters } from '@/components/cms/shared/CmsIndexPage';
import { PromotionFormDialog, type PromotionItem } from '@/components/cms/promotion/PromotionFormDialog';
import { NoImage } from '@/components/ui/no-image';
import type { Paginated } from '@/components/Pagination';
import { StatusBadge } from '@/components/StatusBadge';
import { useTranslation } from '@/hooks/useTranslation';
import { formatDate, todayInTimezone, truncateText } from '@/lib/utils';

type Props = {
    items: Paginated<PromotionItem>;
    filters: CmsFilters;
    basePath?: string;
};

export default function PromotionsIndex({ items, filters, basePath = '/cms/promotions' }: Props) {
    const { t, locale } = useTranslation();
    const [formOpen, setFormOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<PromotionItem | null>(null);

    const getLabel = (row: PromotionItem): string => {
        switch (locale) {
            case 'my':
                return row.title_my ?? row.title_en ?? '';

            case 'zh':
                return row.title_zh ?? row.title_en ?? '';

            default:
                return row.title_en ?? '';
        }
    };

    function isExpired(value: string | null | undefined): boolean {
        if (!value) {
            return false;
        }

        return value < todayInTimezone();
    }

    return (
        <>
            <Head
                title={t(
                    basePath.startsWith('/notifications') ? 'menu.notification_promotions' : 'menu.cms_promotions',
                )}
            />
            <CmsIndexPage
                createLabelKey="cms.create_promotion"
                searchPlaceholderKey="cms.promotions.search_placeholder"
                indexHref={basePath}
                destroyBase={basePath}
                permissionPrefix={basePath.startsWith('/notifications') ? 'notifications' : 'cms'}
                items={items}
                filters={filters}
                statusFilter="active"
                deleteTitleKey="cms.promotions.delete_title"
                deleteDescriptionKey="cms.promotions.delete_description"
                bulkDeleteTitleKey="cms.promotions.bulk_delete_title"
                bulkDeleteDescriptionKey="cms.promotions.bulk_delete_description"
                onCreate={() => {
                    setEditingItem(null);
                    setFormOpen(true);
                }}
                onEdit={(row) => {
                    setEditingItem(row);
                    setFormOpen(true);
                }}
                formDialog={
                    <PromotionFormDialog
                        open={formOpen}
                        onOpenChange={(open) => {
                            setFormOpen(open);

                            if (!open) {
                                setEditingItem(null);
                            }
                        }}
                        item={editingItem}
                        basePath={basePath}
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
                                    style={{ aspectRatio: '925 / 390' }}
                                    className="h-auto w-[220px] rounded object-cover"
                                />
                            ) : (
                                <NoImage width={220} aspectRatio="925 / 390" />
                            );
                        },
                    },
                    {
                        id: 'title',
                        header: t('cms.title'),
                        mobile: 'title',
                        className: 'font-medium',
                        cell: (row) => {
                            return (
                                <span className="block max-w-full truncate leading-[1.7]">
                                    {truncateText(getLabel(row), 30)}
                                </span>
                            );
                        },
                    },
                    {
                        id: 'start_date',
                        header: t('cms.start_date'),
                        mobile: 'meta',
                        cell: (row) => formatDate(row.start_date) ?? '—',
                    },
                    {
                        id: 'end_date',
                        header: t('cms.end_date'),
                        cell: (row) => formatDate(row.end_date) ?? '—',
                    },
                    {
                        id: 'is_active',
                        header: t('common.status'),
                        mobile: 'badge',
                        cell: (row) => {
                            const expired = isExpired(row.end_date);
                            return <StatusBadge status={expired ? 'expired' : row.is_active ? 'active' : 'inactive'} />;
                        },
                    },
                ]}
            />
        </>
    );
}
