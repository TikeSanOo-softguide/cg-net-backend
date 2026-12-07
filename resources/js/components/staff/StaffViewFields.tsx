import { AtSignIcon, CalendarIcon } from 'lucide-react';

import { StaffRoleChip } from '@/components/staff/StaffRoleChip';
import { StaffStatusSwitch } from '@/components/staff/StaffStatusSwitch';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/useTranslation';

export type StaffViewMember = {
    username: string;
    status: string;
    roles: { id: number; name: string }[];
    created_at?: string | null;
};

export function StaffViewFields({ staff }: { staff: StaffViewMember }) {
    const { t } = useTranslation();

    return (
        <>
            <FormField label={t('staff.username')} htmlFor="view-username" icon={AtSignIcon}>
                <Input id="view-username" value={staff.username} readOnly />
            </FormField>
            <FormField label={t('staff.roles')} htmlFor="view-roles" className="sm:col-span-2">
                <div
                    id="view-roles"
                    className="grid min-h-10 grid-cols-1 gap-1.5 rounded-lg border border-border/70 bg-muted/20 p-2 sm:grid-cols-2"
                >
                    {staff.roles.length === 0 ? (
                        <span className="text-muted-foreground">—</span>
                    ) : (
                        staff.roles.map((role) => (
                            <span key={role.id} className="min-w-0" title={role.name}>
                                <StaffRoleChip
                                    name={role.name}
                                    className="w-full min-w-0 justify-start rounded-md border border-border/70 bg-background px-2 py-1.5 text-xs"
                                />
                            </span>
                        ))
                    )}
                </div>
            </FormField>
            <FormField label={t('customers.joined')} htmlFor="view-joined" icon={CalendarIcon}>
                <Input id="view-joined" value={staff.created_at ?? '—'} readOnly />
            </FormField>
            <FormField label={t('common.status')} htmlFor="view-status">
                <StaffStatusSwitch id="view-status" value={staff.status} readOnly />
            </FormField>
        </>
    );
}
