import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { LinkIcon, SquarePenIcon, Trash2Icon } from 'lucide-react';
import { FaLinkedin } from 'react-icons/fa';
import {
    SiFacebook,
    SiInstagram,
    SiTelegram,
    SiTiktok,
    SiViber,
    SiWechat,
    SiWhatsapp,
    SiX,
    SiYoutube,
} from 'react-icons/si';
import type { IconType } from 'react-icons';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { FormDialog } from '@/components/FormDialog';
import { SocialLinkForm, type SocialLinkItem } from '@/components/cms/contact/SocialLinkForm';
import { DataTable } from '@/components/DataTable';
import { TableActionButton } from '@/components/TableActionButton';
import { useCan } from '@/hooks/useCan';
import { useTranslation } from '@/hooks/useTranslation';
import { cmsModalVisit } from '@/lib/cms-modal';

export type { SocialLinkItem } from '@/components/cms/contact/SocialLinkForm';

type Props = {
    items: SocialLinkItem[];
    platforms: string[];
};

const socialPlatformIcons: Record<string, { icon: IconType; color: string }> = {
    facebook: { icon: SiFacebook, color: '#1877F2' },
    instagram: { icon: SiInstagram, color: '#E4405F' },
    linkedin: { icon: FaLinkedin, color: '#0A66C2' },
    telegram: { icon: SiTelegram, color: '#26A5E4' },
    tiktok: { icon: SiTiktok, color: '#000000' },
    tittok: { icon: SiTiktok, color: '#000000' },
    viber: { icon: SiViber, color: '#7360F2' },
    wechat: { icon: SiWechat, color: '#07C160' },
    whatsapp: { icon: SiWhatsapp, color: '#25D366' },
    x: { icon: SiX, color: '#000000' },
    twitter: { icon: SiX, color: '#000000' },
    youtube: { icon: SiYoutube, color: '#FF0000' },
};

export function SocialLinksSection({ items, platforms }: Props) {
    const { t } = useTranslation();
    const can = useCan();
    const canUpdate = can('cms.update');
    const canDelete = can('cms.delete');
    const [formOpen, setFormOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<SocialLinkItem | null>(null);
    const [deletingItem, setDeletingItem] = useState<SocialLinkItem | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [togglingItemId, setTogglingItemId] = useState<number | null>(null);

    const closeForm = () => {
        setFormOpen(false);
        setEditingItem(null);
    };

    return (
        <section className="mt-5">
            <DataTable
                title={t('cms.contact.social_links')}
                description={t('cms.contact.social_links_description')}
                titleIcon={LinkIcon}
                data={items}
                getRowId={(item) => String(item.id)}
                clientPagination
                createLabel={t('cms.contact.create_social_link')}
                searchPlaceholder={t('cms.contact.search_social_links')}
                onCreate={
                    can('cms.create')
                        ? () => {
                              setEditingItem(null);
                              setFormOpen(true);
                          }
                        : undefined
                }
                emptyLabel={t('cms.contact.no_social_links')}
                columns={[
                    {
                        id: 'platform',
                        header: t('cms.contact.platform'),
                        mobile: 'title',
                        className: 'font-medium',
                        cell: (item) => item.platform,
                        searchValue: (item) => item.platform,
                    },
                    {
                        id: 'url',
                        header: t('cms.contact.social_link'),
                        mobile: 'subtitle',
                        className: 'min-w-[72px]',
                        cell: (item) => {
                            const platformKey = item.platform.toLowerCase().replace(/[^a-z0-9]/g, '');
                            const platformIcon = socialPlatformIcons[platformKey];
                            let url: URL;

                            try {
                                url = new URL(item.url);
                            } catch {
                                return null;
                            }

                            if (!['http:', 'https:'].includes(url.protocol)) {
                                return null;
                            }

                            const Icon = platformIcon?.icon;

                            return (
                                <a
                                    href={item.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center text-primary"
                                    aria-label={`${item.platform}: ${item.url}`}
                                    title={item.platform}
                                >
                                    {Icon ? (
                                        <Icon
                                            className="size-5"
                                            style={{ color: platformIcon.color }}
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <LinkIcon className="size-5" aria-hidden="true" />
                                    )}
                                </a>
                            );
                        },
                        searchValue: (item) => item.url,
                    },
                    {
                        id: 'is_active',
                        header: t('cms.contact.show'),
                        cell: (item) => {
                            const visible = item.is_active;
                            const label = t(visible ? 'cms.contact.visible' : 'cms.contact.hidden');
                            const canUpdate = can('cms.update');

                            const toggleVisibility = () => {
                                if (!canUpdate || togglingItemId !== null) {
                                    return;
                                }

                                router.put(
                                    `/cms/social-links/${item.id}`,
                                    {
                                        platform: item.platform,
                                        url: item.url,
                                        is_active: !visible,
                                    },
                                    {
                                        ...cmsModalVisit,
                                        onStart: () => setTogglingItemId(item.id),
                                        onFinish: () => setTogglingItemId(null),
                                    },
                                );
                            };

                            return (
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={visible}
                                    aria-readonly={!canUpdate}
                                    aria-label={`${t('cms.contact.visibility')}: ${label}`}
                                    disabled={!canUpdate || togglingItemId !== null}
                                    onClick={toggleVisibility}
                                    className="inline-flex items-center rounded p-1 transition-colors hover:bg-primary/8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    <span
                                        aria-hidden="true"
                                        className={`relative inline-flex h-4 w-7 shrink-0 rounded-full transition-colors ${
                                            visible ? 'bg-primary' : 'bg-muted-foreground/35'
                                        }`}
                                    >
                                        <span
                                            className={`absolute top-0.5 size-3 rounded-full bg-white shadow-sm transition-[left] ${
                                                visible ? 'left-3.5' : 'left-0.5'
                                            }`}
                                        />
                                    </span>
                                </button>
                            );
                        },
                    },
                ]}
                actions={
                    canUpdate || canDelete
                        ? (item) => (
                              <>
                                  {canUpdate ? (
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
                                  {canDelete ? (
                                      <TableActionButton
                                          label={t('common.delete')}
                                          icon={Trash2Icon}
                                          tone="danger"
                                          onClick={() => setDeletingItem(item)}
                                      />
                                  ) : null}
                              </>
                          )
                        : undefined
                }
            />
            <FormDialog
                open={formOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeForm();
                    } else {
                        setFormOpen(true);
                    }
                }}
                title={t(editingItem ? 'cms.contact.edit_social_link' : 'cms.contact.create_social_link')}
                description={t('cms.contact.social_link_form_description')}
                icon={LinkIcon}
            >
                {formOpen ? (
                    <SocialLinkForm
                        key={editingItem ? `edit-${editingItem.id}` : 'create'}
                        item={editingItem}
                        platforms={platforms}
                        onClose={closeForm}
                    />
                ) : null}
            </FormDialog>
            <ConfirmDialog
                open={deletingItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingItem(null);
                    }
                }}
                title={t('cms.contact.delete_social_link_title')}
                description={t('cms.contact.delete_social_link_description')}
                destructive
                processing={deleting}
                onConfirm={() => {
                    if (!deletingItem) {
                        return;
                    }

                    router.delete(`/cms/social-links/${deletingItem.id}`, {
                        ...cmsModalVisit,
                        onStart: () => setDeleting(true),
                        onFinish: () => {
                            setDeleting(false);
                            setDeletingItem(null);
                        },
                    });
                }}
            />
        </section>
    );
}
