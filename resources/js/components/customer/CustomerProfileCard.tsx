import type { LucideIcon } from 'lucide-react';
import {
    BanIcon,
    CalendarIcon,
    PhoneIcon,
    ReceiptTextIcon,
    RotateCcwIcon,
    SlidersHorizontalIcon,
    UserCheckIcon,
    WalletIcon,
    SquarePenIcon,
    WifiIcon,
    BanknoteArrowUpIcon,
    ArrowLeftRight,
} from 'lucide-react';
import type { ReactNode } from 'react';

import { CopyValueButton } from '@/components/CopyValueButton';
import { PhoneDisplay } from '@/components/customer/PhoneDisplay';
import { StaffListAvatar } from '@/components/staff/StaffListAvatar';
import { StatusBadge } from '@/components/StatusBadge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/useTranslation';
import { TOP_UP_CARD_CURRENCY } from '@/lib/top-up-cards';
import { cn, formatDate, formatNumberWithCommas } from '@/lib/utils';

type FactProps = {
    icon: LucideIcon;
    label: string;
    children: ReactNode;
    className?: string;
    iconClassName?: string;
};

function Fact({ icon: Icon, label, children, className, iconClassName }: FactProps) {
    return (
        <div className={cn('min-w-0 rounded-[8px] border border-border/60 bg-muted/25 px-3 py-2.5 m-2', className)}>
            <div className="mb-1 flex items-center gap-1.5 text-[11px] font-bold font-medium uppercase tracking-wide text-muted-foreground">
                <Icon className={cn('size-4 opacity-70', iconClassName)} strokeWidth={2.5} />
                <span className="truncate">{label}</span>
            </div>
            <div className="min-w-0 text-[13px] font-medium leading-snug text-foreground">{children}</div>
        </div>
    );
}

function TransactionValue({
    summary,
    color,
    t,
}: {
    summary: TransactionSummary;
    color: 'credit' | 'debit';
    t: (key: string) => string;
}) {
    return (
        <div className="flex flex-col gap-1">
            <span className="sm:col-span-1">
                <span
                    className={cn(
                        'font-heading text-[16px] font-semibold tabular-nums',
                        color === 'credit' ? 'text-emerald-600' : 'text-red-600',
                    )}
                >
                    {formatNumberWithCommas(summary.amount)}
                </span>
                <span className="ml-1 text-[12px]">{TOP_UP_CARD_CURRENCY}</span>
            </span>
            <span className="text-[10px] uppercase tracking-[0.12em] text-muted-foreground">
                {summary.count} {t('common.transactions')}
            </span>
        </div>
    );
}

type TransactionSummary = {
    count: number;
    amount: string;
};

type AdjustmentSummary = {
    credit: TransactionSummary;
    debit: TransactionSummary;
};

type TransactionOverview = {
    topup: TransactionSummary;
    ftth_bill: TransactionSummary;
    cg_bill: TransactionSummary;
    wifi_package: TransactionSummary;
    refund: TransactionSummary;
    adjustment: AdjustmentSummary;
};

type CustomerProfileCardProps = {
    name: string;
    phone: string;
    status: string;
    canUpdate: boolean;
    joined: string | null;
    walletBalance: string;
    transactionOverview: TransactionOverview;
    onEdit?: () => void;
    onViewTransactions: () => void;
    onToggleStatus?: () => void;
    onAdjustWallet?: () => void;
};

export function CustomerProfileCard({
    name,
    phone,
    status,
    canUpdate,
    joined,
    walletBalance,
    transactionOverview,
    onEdit,
    onViewTransactions,
    onToggleStatus,
    onAdjustWallet,
}: CustomerProfileCardProps) {
    const { t } = useTranslation();
    const isActive = status === 'active';

    return (
        <section
            className={cn(
                'overflow-hidden border border-border/80 bg-[#FFFFFF]',
                'shadow-[0_8px_24px_rgb(23_50_54/0.08),0_20px_48px_rgb(23_50_54/0.12)]',
                'rounded-none sm:rounded-[12px]',
                'dark:bg-card dark:shadow-[0_8px_24px_rgb(0_0_0/0.28),0_20px_48px_rgb(0_0_0/0.32)]',
            )}
        >
            <div className="flex flex-col gap-4 border-b border-border/70 px-4 py-4 sm:px-5 lg:flex-row lg:items-start lg:justify-between">
                <div className="flex min-w-0 flex-1 items-start gap-3">
                    <StaffListAvatar username={name} className="size-12 text-sm" />
                    <div className="min-w-0 flex-1">
                        <div className="flex min-w-0 flex-col items-start gap-1">
                            <h2 className="whitespace-normal break-words text-[15px] font-semibold leading-[1.7] text-foreground">
                                {name}
                            </h2>
                            <StatusBadge status={status} />
                        </div>
                    </div>
                </div>

                <div className="flex w-full flex-wrap items-center gap-1.5 lg:w-auto lg:max-w-[60%] lg:justify-end">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                        onClick={onViewTransactions}
                    >
                        <ArrowLeftRight className="size-3.5" strokeWidth={1.85} />
                        {t('common.view_all_transactions')}
                    </Button>
                    {onAdjustWallet ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                            onClick={onAdjustWallet}
                        >
                            <SlidersHorizontalIcon className="size-3.5" strokeWidth={1.85} />
                            {t('customers.wallet_adjust.action')}
                        </Button>
                    ) : null}
                    {onEdit ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                            onClick={onEdit}
                        >
                            <SquarePenIcon className="size-3.5" strokeWidth={1.85} />
                            {t('common.edit')}
                        </Button>
                    ) : null}
                    {onToggleStatus ? (
                        <Button
                            type="button"
                            size="sm"
                            variant={isActive ? 'destructive' : 'primary'}
                            className="h-8 gap-1 rounded-[6px] px-2.5 text-[11px]"
                            onClick={onToggleStatus}
                        >
                            {isActive ? (
                                <BanIcon className="size-3.5" strokeWidth={1.85} />
                            ) : (
                                <UserCheckIcon className="size-3.5" strokeWidth={1.85} />
                            )}
                            {isActive ? t('customers.suspend') : t('customers.reactivate')}
                        </Button>
                    ) : null}
                </div>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2">
                <Fact icon={PhoneIcon} label={t('customers.phone')}>
                    <div className="flex items-center gap-1.5">
                        <PhoneDisplay phone={phone} />
                        <CopyValueButton value={phone} label={t('customers.phone')} format="phone" />
                    </div>
                </Fact>
                <Fact icon={CalendarIcon} label={t('customers.joined')}>
                    <span className="font-mono text-[14px] tabular-nums text-muted-foreground">
                        {joined ? formatDate(joined) : '—'}
                    </span>
                </Fact>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
                <Fact
                    icon={WalletIcon}
                    label={t('customers.wallet_balance')}
                    iconClassName="text-primary"
                    className="sm:col-span-1"
                >
                    <span className="font-heading text-[16px] font-semibold tabular-nums text-primary">
                        {formatNumberWithCommas(walletBalance)}
                    </span>
                    <span className="ml-1 text-[12px]">{TOP_UP_CARD_CURRENCY}</span>
                </Fact>
                <Fact icon={BanknoteArrowUpIcon} label={t('wallet.topup')} iconClassName="text-emerald-600 size-4.5">
                    <TransactionValue summary={transactionOverview.topup} color="credit" t={t} />
                </Fact>
                <Fact icon={ReceiptTextIcon} label={t('wallet.ftth_bill')} iconClassName="text-red-600">
                    <TransactionValue summary={transactionOverview.ftth_bill} color="debit" t={t} />
                </Fact>
                <Fact icon={ReceiptTextIcon} label={t('wallet.cg_bill')} iconClassName="text-red-600">
                    <TransactionValue summary={transactionOverview.cg_bill} color="debit" t={t} />
                </Fact>
                <Fact icon={WifiIcon} label={t('wallet.wifi_package')} iconClassName="text-red-600">
                    <TransactionValue summary={transactionOverview.wifi_package} color="debit" t={t} />
                </Fact>
                <Fact icon={RotateCcwIcon} label={t('wallet.refund')} iconClassName="text-emerald-600">
                    <TransactionValue summary={transactionOverview.refund} color="credit" t={t} />
                </Fact>
                <Fact
                    icon={SlidersHorizontalIcon}
                    label={`${t('wallet.adjustment')} (${t('transactions.credit')})`}
                    iconClassName="text-success"
                >
                    <TransactionValue summary={transactionOverview.adjustment.credit} color="credit" t={t} />
                </Fact>
                <Fact
                    icon={SlidersHorizontalIcon}
                    label={`${t('wallet.adjustment')} (${t('transactions.debit')})`}
                    iconClassName="text-danger"
                >
                    <TransactionValue summary={transactionOverview.adjustment.debit} color="debit" t={t} />
                </Fact>
            </div>
        </section>
    );
}
