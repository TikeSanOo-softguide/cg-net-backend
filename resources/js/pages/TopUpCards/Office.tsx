import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    Ban,
    CalendarX,
    CircleAlertIcon,
    CircleCheck,
    CreditCard,
    PlusIcon,
    UserRoundIcon,
    Wallet,
} from 'lucide-react';

import { ConfirmDialog } from '@/components/ConfirmDialog';
import { FormDialog } from '@/components/FormDialog';
import { BackButton } from '@/components/BackButton';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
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
import { TopUpCardOfficeForm, type OfficeRow } from '@/components/top-up-cards/TopUpCardOfficeForm';
import { TopUpCardOfficeTable } from '@/components/top-up-cards/TopUpCardOfficeTable';
import { useTranslation } from '@/hooks/useTranslation';

type Props = {
    offices: OfficeRow[];
    denominationStats: {
        office_id: number;
        office: string;
        office_code: string;
        denomination: number;
        assigned_count: number;
        assigned_value: number;
        used_count: number;
        used_value: number;
        blocked_count: number;
        blocked_value: number;
        expired_count: number;
        expired_value: number;
        remaining_count: number;
        remaining_value: number;
    }[];
};

export default function OfficePage({ offices, denominationStats }: Props) {
    const { t, locale } = useTranslation();
    const [editing, setEditing] = useState<OfficeRow | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [deleting, setDeleting] = useState<OfficeRow | null>(null);
    const [cannotDelete, setCannotDelete] = useState<OfficeRow | null>(null);
    const [viewing, setViewing] = useState<OfficeRow | null>(null);
    const statsByOffice = new Map<
        number,
        {
            office: string;
            office_code: string;
            officeRow: OfficeRow;
            denominations: Props['denominationStats'];
        }
    >();
    const nameField = locale === 'my' ? 'name_mm' : locale === 'zh' ? 'name_zh' : 'name_en';

    offices.forEach((office) => {
        statsByOffice.set(office.id, {
            office: office[nameField],
            office_code: office.cd,
            officeRow: office,
            denominations: [],
        });
    });

    denominationStats.forEach((row) => {
        statsByOffice.get(row.office_id)?.denominations.push(row);
    });

    const viewingStats = viewing ? statsByOffice.get(viewing.id) : undefined;
    const statusValueCards = viewingStats
        ? [
              {
                  label: t('top_up_cards.total_used_card_value_summary'),
                  value: viewingStats.denominations.reduce((total, row) => total + row.used_value, 0),
                  count: viewingStats.denominations.reduce((total, row) => total + row.used_count, 0),
                  icon: CircleCheck,
                  className: 'border-amber-500/25',
                  iconClassName: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
              },
              {
                  label: t('top_up_cards.total_blocked_card_value_summary'),
                  value: viewingStats.denominations.reduce((total, row) => total + row.blocked_value, 0),
                  count: viewingStats.denominations.reduce((total, row) => total + row.blocked_count, 0),
                  icon: Ban,
                  className: 'border-red-500/25',
                  iconClassName: 'bg-red-500/10 text-red-600 dark:text-red-300',
              },
              {
                  label: t('top_up_cards.total_expired_card_value_summary'),
                  value: viewingStats.denominations.reduce((total, row) => total + row.expired_value, 0),
                  count: viewingStats.denominations.reduce((total, row) => total + row.expired_count, 0),
                  icon: CalendarX,
                  className: 'border-orange-500/25',
                  iconClassName: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
              },
              {
                  label: t('top_up_cards.total_remaining_card_value_summary'),
                  value: viewingStats.denominations.reduce((total, row) => total + row.remaining_value, 0),
                  count: viewingStats.denominations.reduce((total, row) => total + row.remaining_count, 0),
                  icon: CreditCard,
                  className: 'border-emerald-500/25',
                  iconClassName: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
              },
          ]
        : [];

    const openCreate = () => {
        setEditing(null);
        setFormOpen(true);
    };

    return (
        <>
            <Head title={t('top_up_cards.office.title')} />
            <PageContent>
                {viewing && viewingStats ? (
                    <>
                        <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                            <PageHeader title={viewing[nameField]} />
                            <BackButton onClick={() => setViewing(null)} />
                        </div>
                        <div className="max-h-[calc(100vh-12rem)] overflow-y-auto">
                            <section
                                key={viewing.id}
                                className="overflow-hidden rounded-xl border border-border/70 bg-card shadow-sm"
                            >
                                <header className="border-b border-border/70 px-4 py-4 sm:px-5">
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-semibold text-primary">
                                        <h2>{viewingStats.office}</h2>
                                        <span aria-hidden="true">:</span>
                                        <span className="rounded bg-primary/10 px-2 py-0.5 text-[13px] font-semibold text-primary">
                                            {viewingStats.office_code}
                                        </span>
                                    </div>
                                </header>
                                <div className="space-y-5 p-4 sm:p-5">
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <article className="flex items-start justify-between gap-3 rounded-xl border border-blue-500/20 bg-blue-500/5 p-4">
                                            <div>
                                                <p className="text-xs font-medium text-muted-foreground">
                                                    {t('top_up_cards.total_assigned_cards')}
                                                </p>
                                                <p className="mt-1 break-words font-heading text-2xl font-semibold tabular-nums text-blue-700 dark:text-blue-300">
                                                    {viewing.top_up_cards_count.toLocaleString()}
                                                </p>
                                            </div>
                                            <CreditCard
                                                className="size-5 shrink-0 text-blue-600 dark:text-blue-300"
                                                aria-hidden="true"
                                            />
                                        </article>
                                        <article className="flex items-start justify-between gap-3 rounded-xl border border-violet-500/20 bg-violet-500/5 p-4">
                                            <div>
                                                <p className="text-xs font-medium text-muted-foreground">
                                                    {t('top_up_cards.total_assigned_card_value')}
                                                </p>
                                                <p className="mt-1 break-words font-heading text-2xl font-semibold tabular-nums text-violet-700 dark:text-violet-300">
                                                    {Number(viewing.top_up_cards_sum_amount ?? 0).toLocaleString()}{' '}
                                                    Points
                                                </p>
                                            </div>
                                            <Wallet
                                                className="size-5 shrink-0 text-violet-600 dark:text-violet-300"
                                                aria-hidden="true"
                                            />
                                        </article>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                        {statusValueCards.map(
                                            ({ label, value, count, icon: Icon, className, iconClassName }) => (
                                                <article
                                                    key={label}
                                                    className={`flex items-start justify-between gap-3 rounded-xl border bg-card p-4 shadow-sm ${className}`}
                                                >
                                                    <div className="min-w-0">
                                                        <p className="text-xs text-muted-foreground">{label}</p>
                                                        <p className="mt-2 break-words font-heading text-xl font-semibold tabular-nums sm:text-2xl">
                                                            {value.toLocaleString()} Points
                                                        </p>
                                                        <p className="mt-1 text-sm font-semibold text-muted-foreground">
                                                            {t('top_up_cards.card_count_detail').replace(
                                                                ':count',
                                                                count.toLocaleString(),
                                                            )}
                                                        </p>
                                                    </div>
                                                    <span
                                                        className={`inline-flex size-8 shrink-0 items-center justify-center rounded-lg ${iconClassName}`}
                                                    >
                                                        <Icon className="size-4" aria-hidden="true" />
                                                    </span>
                                                </article>
                                            ),
                                        )}
                                    </div>
                                    {viewingStats.denominations.length ? (
                                        <div className="grid gap-3 border-t-3 border-border pt-5 sm:grid-cols-2">
                                            {viewingStats.denominations.map((row) => (
                                                <article
                                                    key={`${viewing.id}-${row.denomination}`}
                                                    className="overflow-hidden rounded-[10px] border border-border/70 bg-card shadow-sm"
                                                >
                                                    <header className="border-b border-border/60 bg-muted/30 px-4 py-2.5">
                                                        <p className="text-xs text-muted-foreground">
                                                            {t('top_up_cards.point_value')}
                                                        </p>
                                                        <p className="text-sm font-semibold tabular-nums text-primary">
                                                            {row.denomination.toLocaleString()} Points
                                                        </p>
                                                    </header>
                                                    <dl className="grid grid-cols-2 gap-px bg-border/50 sm:grid-cols-3">
                                                        {[
                                                            {
                                                                key: 'office.assigned_cards',
                                                                value: row.assigned_count,
                                                                className: 'text-primary',
                                                            },
                                                            {
                                                                key: 'total_assigned_value',
                                                                value: row.assigned_value,
                                                                className: 'text-primary',
                                                            },
                                                            {
                                                                key: 'total_used_cards',
                                                                value: row.used_count,
                                                                className: 'text-foreground',
                                                            },
                                                            {
                                                                key: 'total_used_value',
                                                                value: row.used_value,
                                                                className: 'text-foreground',
                                                            },
                                                            {
                                                                key: 'total_blocked_cards',
                                                                value: row.blocked_count,
                                                                className: 'text-red-600 dark:text-red-400',
                                                            },
                                                            {
                                                                key: 'total_blocked_value',
                                                                value: row.blocked_value,
                                                                className: 'text-red-600 dark:text-red-400',
                                                            },
                                                            {
                                                                key: 'total_expired_cards',
                                                                value: row.expired_count,
                                                                className: 'text-orange-600 dark:text-orange-400',
                                                            },
                                                            {
                                                                key: 'total_expired_value',
                                                                value: row.expired_value,
                                                                className: 'text-orange-600 dark:text-orange-400',
                                                            },
                                                            {
                                                                key: 'remaining_cards',
                                                                value: row.remaining_count,
                                                                className: 'text-success',
                                                            },
                                                            {
                                                                key: 'remaining_value',
                                                                value: row.remaining_value,
                                                                className: 'text-success',
                                                            },
                                                        ].map((metric) => (
                                                            <div
                                                                key={metric.key}
                                                                className={`bg-card px-4 py-3 ${
                                                                    metric.key === 'remaining_value'
                                                                        ? 'sm:col-start-3'
                                                                        : ''
                                                                }`}
                                                            >
                                                                <dt className="text-[11px] leading-4 text-muted-foreground">
                                                                    {t(`top_up_cards.${metric.key}`)}
                                                                </dt>
                                                                <dd
                                                                    className={`mt-1 text-lg font-semibold leading-6 tabular-nums ${metric.className}`}
                                                                >
                                                                    {metric.value.toLocaleString()}
                                                                    {metric.key.endsWith('_value') ? ' Points' : ''}
                                                                </dd>
                                                            </div>
                                                        ))}
                                                    </dl>
                                                </article>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="rounded-md border border-dashed border-border px-4 py-5 text-center text-sm text-muted-foreground">
                                            {t('top_up_cards.office.no_assigned_cards')}
                                        </p>
                                    )}
                                </div>
                            </section>
                        </div>
                    </>
                ) : (
                    <>
                        <PageHeader />
                        <TopUpCardOfficeTable
                            offices={offices}
                            onCreate={openCreate}
                            onView={setViewing}
                            onEdit={(office) => {
                                setEditing(office);
                                setFormOpen(true);
                            }}
                            onDelete={(office) => {
                                if (office.top_up_cards_count > 0) {
                                    setCannotDelete(office);
                                    return;
                                }

                                setDeleting(office);
                            }}
                        />
                    </>
                )}
            </PageContent>

            <FormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                title={editing ? t('top_up_cards.office.edit') : t('top_up_cards.office.add')}
                description={t('top_up_cards.office.description')}
                icon={editing ? UserRoundIcon : PlusIcon}
                size="lg"
            >
                {formOpen ? <TopUpCardOfficeForm item={editing} onClose={() => setFormOpen(false)} /> : null}
            </FormDialog>
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                title={t('top_up_cards.office.delete_title')}
                description={t('top_up_cards.office.delete_description')}
                destructive
                confirmLabel={t('common.delete')}
                onConfirm={() => {
                    if (deleting)
                        router.delete(`/top-up-cards/offices/${deleting.id}`, {
                            preserveScroll: true,
                            onFinish: () => setDeleting(null),
                        });
                }}
            />
            <Dialog
                open={cannotDelete !== null}
                onOpenChange={(open) => {
                    if (!open) setCannotDelete(null);
                }}
            >
                <DialogContent
                    dismissOnOutsideClick
                    dismissOnEscape
                    overlayClassName="fixed inset-0 z-50 h-dvh w-full bg-[#173236]/45 backdrop-blur-[4px]"
                    className="w-[min(100%-2rem,512px)] max-w-[512px] gap-0 rounded-[12px] border border-white/60 bg-white p-0 shadow-[0_10px_28px_rgb(23_50_54/0.16)] dark:border-white/10 dark:bg-[#152628]"
                >
                    <div className="flex items-start gap-2.5 px-6 pt-5 pr-12 pb-3">
                        <CircleAlertIcon className="mt-0.5 size-5 shrink-0 text-danger" aria-hidden="true" />
                        <DialogHeader className="min-w-0 flex-1 gap-1 text-left">
                            <DialogTitle className="font-heading text-[18px] leading-snug font-semibold text-danger">
                                {t('top_up_cards.office.office_cannot_delete')}
                            </DialogTitle>
                            <DialogDescription className="text-left text-[14px] leading-5 text-muted-foreground">
                                {t('top_up_cards.office.delete_has_assigned_cards').replace(
                                    ':count',
                                    String(cannotDelete?.top_up_cards_count ?? 0),
                                )}
                            </DialogDescription>
                        </DialogHeader>
                    </div>
                    <DialogFooter className="flex-row justify-end px-6 pt-1 pb-5">
                        <DialogClose asChild>
                            <Button type="button" variant="destructive" className="min-w-20">
                                {t('common.close')}
                            </Button>
                        </DialogClose>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
