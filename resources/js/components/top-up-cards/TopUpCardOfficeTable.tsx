import { MapPinIcon, PencilIcon, Trash2Icon } from 'lucide-react';
import { SiTelegram, SiViber, SiWechat } from 'react-icons/si';
import type { IconType } from 'react-icons';

import { DataTable } from '@/components/DataTable';
import { TableActionButton } from '@/components/TableActionButton';
import type { OfficeRow } from '@/components/top-up-cards/TopUpCardOfficeForm';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';

type TopUpCardOfficeTableProps = {
    offices: OfficeRow[];
    onCreate: () => void;
    onView: (office: OfficeRow) => void;
    onEdit: (office: OfficeRow) => void;
    onDelete: (office: OfficeRow) => void;
};

function socialLink(href: string | null, label: string, Icon: IconType, color: string) {
    if (!href) {
        return null;
    }

    try {
        if (!['http:', 'https:', 'viber:', 'weixin:'].includes(new URL(href).protocol)) {
            return null;
        }
    } catch {
        return null;
    }

    return (
        <a
            key={label}
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center text-primary"
            aria-label={`${label}: ${href}`}
            title={label}
        >
            <Icon className="size-5" style={{ color }} aria-hidden="true" />
        </a>
    );
}

export function TopUpCardOfficeTable({ offices, onCreate, onView, onEdit, onDelete }: TopUpCardOfficeTableProps) {
    const { t, locale } = useTranslation();
    const can = useCan();
    const nameField = locale === 'my' ? 'name_mm' : locale === 'zh' ? 'name_zh' : 'name_en';
    const addressField = locale === 'my' ? 'address_mm' : locale === 'zh' ? 'address_zh' : 'address_en';
    const phoneNumbers = (row: OfficeRow) =>
        [row.phone_num1, row.phone_num2, row.phone_num3].filter(Boolean).join('\n');
    const socialLinks = (row: OfficeRow) =>
        [
            socialLink(row.telegram_link, t('top_up_cards.office.telegram_link'), SiTelegram, '#26A5E4'),
            socialLink(row.wechat_link, t('top_up_cards.office.wechat_link'), SiWechat, '#07C160'),
            socialLink(row.viber_link, t('top_up_cards.office.viber_link'), SiViber, '#7360F2'),
        ].filter((link) => link !== null);

    return (
        <DataTable
            data={offices}
            getRowId={(row) => String(row.id)}
            onView={onView}
            viewLabel={t('top_up_cards.office.view_detail')}
            onCreate={can('top-up-cards.create') ? onCreate : undefined}
            createLabel={t('top_up_cards.office.add')}
            clientPagination
            searchPlaceholder={t('top_up_cards.office.search')}
            emptyLabel={t('top_up_cards.office.empty')}
            columns={[
                {
                    id: 'name',
                    header: t('top_up_cards.office.name'),
                    mobile: 'title',
                    className: 'min-w-[140px] font-medium',
                    cell: (row) => row[nameField],
                    searchValue: (row) => row[nameField],
                },
                {
                    id: 'cd',
                    header: t('top_up_cards.office.cd'),
                    mobile: 'subtitle',
                    className: 'min-w-[72px]',
                    cell: (row) => row.cd || '-',
                    searchValue: (row) => row.cd,
                },
                {
                    id: 'address',
                    header: t('top_up_cards.office.address'),
                    mobile: 'meta',
                    className: 'min-w-[220px] max-w-[400px] whitespace-normal',
                    cell: (row) => (
                        <div className="flex min-w-0 items-start gap-1.5">
                            <MapPinIcon className="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <div className="min-w-0 font-sans text-xs">
                                <span className="whitespace-normal">{row[addressField]}</span>
                                {phoneNumbers(row) ? (
                                    <span className="mt-1 block whitespace-pre-line text-[11px] text-muted-foreground sm:hidden">
                                        {phoneNumbers(row)}
                                    </span>
                                ) : null}
                                {socialLinks(row).length ? (
                                    <div className="mt-1 flex gap-x-2 sm:hidden">{socialLinks(row)}</div>
                                ) : null}
                            </div>
                        </div>
                    ),
                    searchValue: (row) => row[addressField],
                },
                {
                    id: 'phone',
                    header: t('top_up_cards.office.phone'),
                    className: 'min-w-[140px] whitespace-pre-line',
                    cell: phoneNumbers,
                    searchValue: (row) => phoneNumbers(row).replaceAll('\n', ' '),
                },
                {
                    id: 'social',
                    header: t('top_up_cards.office.social_links'),
                    className: 'min-w-[120px]',
                    cell: (row) => {
                        const links = socialLinks(row);

                        return links.length > 0 ? <div className="flex flex-wrap gap-x-3 gap-y-1">{links}</div> : '-';
                    },
                    searchValue: (row) =>
                        [row.telegram_link, row.wechat_link, row.viber_link].filter(Boolean).join(' '),
                },
                {
                    id: 'cards',
                    header: t('top_up_cards.office.assigned_cards'),
                    mobile: 'badge',
                    className: 'min-w-[110px]',
                    cell: (row) => row.top_up_cards_count.toLocaleString(),
                    searchValue: (row) => String(row.top_up_cards_count),
                },
                {
                    id: 'assigned-value',
                    header: t('top_up_cards.total_assigned_card_value'),
                    className: 'min-w-[150px]',
                    cell: (row) => `${Number(row.top_up_cards_sum_amount ?? 0).toLocaleString()} Points`,
                    searchValue: (row) => String(row.top_up_cards_sum_amount ?? 0),
                },
            ]}
            actions={(row) => (
                <>
                    {can('top-up-cards.update') ? (
                        <TableActionButton
                            label={t('common.edit')}
                            icon={PencilIcon}
                            tone="edit"
                            onClick={() => onEdit(row)}
                        />
                    ) : null}
                    {can('top-up-cards.delete') ? (
                        <TableActionButton
                            label={t('common.delete')}
                            icon={Trash2Icon}
                            tone="danger"
                            onClick={() => onDelete(row)}
                        />
                    ) : null}
                </>
            )}
        />
    );
}
