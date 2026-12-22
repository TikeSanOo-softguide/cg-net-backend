import { useState } from 'react';
import { Head, router } from '@inertiajs/react';

import { CmsIndexPage, type CmsFilters } from '@/components/cms/shared/CmsIndexPage';
import { NewsFormDialog, type NewsItem } from '@/components/cms/news/NewsFormDialog';
import type { NewsOption } from '@/components/cms/news/NewsForm';
import { NoImage } from '@/components/ui/no-image';
import type { Paginated } from '@/components/Pagination';
import { StatusBadge } from '@/components/StatusBadge';
import { DatePicker } from '@/components/ui/date-picker';
import { FormField } from '@/components/ui/form-field';
import { useTranslation } from '@/hooks/useTranslation';
import { formatDate, truncateText } from '@/lib/utils';
import { CalendarIcon } from 'lucide-react';

type Props = {
    items: Paginated<
        NewsItem & {
            category_name_en: string;
            category_name_zh: string;
            category_name_my: string;
            created_at: string | null;
            updated_at: string | null;
        }
    >;
    filters: CmsFilters;
    categories: NewsOption[];
};

export default function NewsIndex({ items, filters, categories }: Props) {
    const { t, locale } = useTranslation();
    const [formOpen, setFormOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<NewsItem | null>(null);

    return (
        <>
            <Head title={t('menu.cms_news')} />
            <CmsIndexPage
                createLabelKey="cms.news.create"
                indexHref="/cms/news"
                destroyBase="/cms/news"
                items={items}
                filters={filters}
                searchPlaceholderKey="cms.news.search_placeholder"
                statusFilter="news"
                deleteTitleKey="cms.news.delete_title"
                deleteDescriptionKey="cms.news.delete_description"
                bulkDeleteTitleKey="cms.news.bulk_delete_title"
                bulkDeleteDescriptionKey="cms.news.bulk_delete_description"
                extraFilters={
                    <>
                        <FormField
                            label={t('common.start_date')}
                            htmlFor="news-from"
                            icon={CalendarIcon}
                            className="mr-3 w-full shrink-0 sm:w-40"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                id="news-from"
                                value={filters.from ?? ''}
                                max={filters.to || undefined}
                                onChange={(from) =>
                                    router.get(
                                        '/cms/news',
                                        {
                                            search: filters.search || undefined,
                                            status: filters.status || undefined,
                                            from: from || undefined,
                                            to: filters.to || undefined,
                                            sort: filters.sort,
                                            direction: filters.direction,
                                        },
                                        { preserveState: true, preserveScroll: true, replace: true },
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            label={t('common.end_date')}
                            htmlFor="news-to"
                            icon={CalendarIcon}
                            className="mr-3 w-full shrink-0 sm:w-40"
                            labelClassName="text-[13px]"
                        >
                            <DatePicker
                                id="news-to"
                                value={filters.to ?? ''}
                                min={filters.from || undefined}
                                onChange={(to) =>
                                    router.get(
                                        '/cms/news',
                                        {
                                            search: filters.search || undefined,
                                            status: filters.status || undefined,
                                            from: filters.from || undefined,
                                            to: to || undefined,
                                            sort: filters.sort,
                                            direction: filters.direction,
                                        },
                                        { preserveState: true, preserveScroll: true, replace: true },
                                    )
                                }
                            />
                        </FormField>
                    </>
                }
                onCreate={() => {
                    setEditingItem(null);
                    setFormOpen(true);
                }}
                onEdit={(row) => {
                    setEditingItem({
                        id: row.id,
                        category_id: row.category_id,
                        title_en: row.title_en,
                        title_zh: row.title_zh,
                        title_my: row.title_my,
                        description_en: row.description_en,
                        description_zh: row.description_zh,
                        description_my: row.description_my,
                        slug: row.slug,
                        status: row.status,
                        image_url: row.image_url,
                        created_at: row.created_at,
                        updated_at: row.updated_at,
                    });
                    setFormOpen(true);
                }}
                formDialog={
                    <NewsFormDialog
                        open={formOpen}
                        onOpenChange={(open) => {
                            setFormOpen(open);

                            if (!open) {
                                setEditingItem(null);
                            }
                        }}
                        item={editingItem}
                        categories={categories}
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
                        header: t('cms.news.label'),
                        mobile: 'title',
                        className: 'font-medium',
                        cell: (row) => {
                            const title =
                                    locale === 'zh'
                                        ? row.title_zh || row.title_en
                                        : locale === 'my'
                                          ? row.title_my || row.title_en
                                          : row.title_en,
                                displayTitle = truncateText(title, 30);

                            return (
                                <span className="block max-w-full truncate leading-[1.7]" title={title}>
                                    {displayTitle}
                                </span>
                            );
                        },
                    },
                    {
                        id: 'category_name',
                        header: t('cms.category.label'),
                        mobile: 'subtitle',
                        cell: (row) => {
                            const category =
                                    locale === 'zh'
                                        ? row.category_name_zh || row.category_name_en
                                        : locale === 'my'
                                          ? row.category_name_my || row.category_name_en
                                          : row.category_name_en,
                                displayCategory = truncateText(category, 40);

                            return (
                                <span className="block max-w-full truncate leading-[1.7]" title={category}>
                                    {displayCategory}
                                </span>
                            );
                        },
                    },
                    {
                        id: 'created_at',
                        header: t('common.created_at'),
                        mobile: 'meta',
                        cell: (row) => formatDate(row.created_at) ?? '—',
                    },
                    {
                        id: 'status',
                        header: t('common.status'),
                        mobile: 'badge',
                        cell: (row) => <StatusBadge status={row.status} />,
                    },
                ]}
            />
        </>
    );
}
