import { FormEvent, useState } from 'react';
import type { InertiaFormProps } from '@inertiajs/react';
import { AtSignIcon, EyeIcon, EyeOffIcon, LockIcon, ShieldIcon } from 'lucide-react';

import { FormActionBar } from '@/components/FormActionBar';
import { MultiSelect } from '@/components/MultiSelect';
import type { StaffFormValues, StaffRoleOption } from '@/components/staff/StaffForm';
import { StaffStatusSwitch } from '@/components/staff/StaffStatusSwitch';
import { FormField } from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/useTranslation';
import { formControlStateClass } from '@/lib/form-control';
import { validateStaff, validateStaffField } from '@/lib/staff-validation';
import { staffRoleCard } from '@/lib/staff-roles';
import { cn } from '@/lib/utils';

const autocompleteOff = {
    autoComplete: 'off',
    autoCorrect: 'off',
    autoCapitalize: 'off',
    spellCheck: false,
    'data-lpignore': 'true',
    'data-1p-ignore': 'true',
    'data-form-type': 'other',
} as const;

type TouchedFields = Record<keyof StaffFormValues, boolean>;

const untouched: TouchedFields = {
    username: false,
    password: false,
    password_confirmation: false,
    status: false,
    role_ids: false,
};

type StaffCreateFormProps = {
    form: InertiaFormProps<StaffFormValues>;
    roles: StaffRoleOption[];
    passwordRequired?: boolean;
    onSubmit: (event: FormEvent) => void;
    onCancel?: () => void;
    mode?: 'create' | 'edit';
};

export function StaffCreateForm({
    form,
    roles,
    passwordRequired = true,
    onSubmit,
    onCancel,
    mode = 'create',
}: StaffCreateFormProps) {
    const { t } = useTranslation();
    const [touched, setTouched] = useState<TouchedFields>(untouched);
    const [submitted, setSubmitted] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false);

    const markTouched = (field: keyof StaffFormValues) => {
        setTouched((current) => ({ ...current, [field]: true }));
    };

    function setField(field: 'username' | 'password' | 'password_confirmation' | 'status', value: string): void;
    function setField(field: 'role_ids', value: number[]): void;
    function setField(field: keyof StaffFormValues, value: string | number[]) {
        if (field === 'role_ids') {
            form.setData('role_ids', value as number[]);
        } else if (field === 'username') {
            form.setData('username', value as string);
        } else if (field === 'password') {
            form.setData('password', value as string);
        } else if (field === 'password_confirmation') {
            form.setData('password_confirmation', value as string);
        } else {
            form.setData('status', value as string);
        }
        form.clearErrors(field);

        if (field === 'password' && touched.password_confirmation) {
            form.clearErrors('password_confirmation');
        }
    }

    const fieldState = (field: keyof StaffFormValues): 'idle' | 'error' => {
        if (!touched[field] && !submitted) {
            return 'idle';
        }

        const serverError = form.errors[field];
        const clientError = validateStaffField(field, form.data, t, { passwordRequired });

        if (serverError || clientError) {
            return 'error';
        }

        return 'idle';
    };

    const fieldError = (field: keyof StaffFormValues): string | undefined => {
        if (!touched[field] && !submitted) {
            return undefined;
        }

        return form.errors[field] || validateStaffField(field, form.data, t, { passwordRequired });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitted(true);
        setTouched({
            username: true,
            password: true,
            password_confirmation: true,
            status: true,
            role_ids: true,
        });

        const errors = validateStaff(form.data, t, { passwordRequired });

        if (Object.keys(errors).length > 0) {
            form.setError(errors);

            return;
        }

        form.clearErrors();
        onSubmit(event);
    };

    const fields = (
        <>
            <FormField
                label={t('staff.username')}
                htmlFor="staff-create-username"
                error={fieldError('username')}
                icon={AtSignIcon}
                required
            >
                <Input
                    id="staff-create-username"
                    name="staff_create_username"
                    type="text"
                    value={form.data.username}
                    required
                    aria-invalid={fieldState('username') === 'error'}
                    className={formControlStateClass(fieldState('username'))}
                    onBlur={() => markTouched('username')}
                    onChange={(event) => {
                        setField('username', event.target.value);
                        markTouched('username');
                    }}
                    {...autocompleteOff}
                />
            </FormField>
            <FormField label={t('staff.roles')} htmlFor="staff-create-role-ids" error={fieldError('role_ids')} required>
                <MultiSelect
                    id="staff-create-role-ids"
                    icon={ShieldIcon}
                    heading={t('staff.roles')}
                    values={form.data.role_ids.map(String)}
                    options={roles.map((role) => staffRoleCard(role, t))}
                    placeholder={t('staff.roles_placeholder')}
                    triggerClassName="min-h-10"
                    invalid={fieldState('role_ids') === 'error'}
                    onChange={(values) => {
                        setField('role_ids', values.map(Number));
                        markTouched('role_ids');
                    }}
                />
            </FormField>
            <FormField
                label={t('staff.password')}
                htmlFor="staff-create-password"
                error={fieldError('password')}
                icon={LockIcon}
                required={passwordRequired}
            >
                <div className="relative">
                    <Input
                        id="staff-create-password"
                        name="staff_create_password"
                        type={showPassword ? 'text' : 'password'}
                        value={form.data.password}
                        required={passwordRequired}
                        placeholder={passwordRequired ? undefined : t('staff.password_optional')}
                        aria-invalid={fieldState('password') === 'error'}
                        className={`${formControlStateClass(fieldState('password'))} pe-10`}
                        onBlur={() => markTouched('password')}
                        onChange={(event) => setField('password', event.target.value)}
                        {...autocompleteOff}
                    />
                    <button
                        type="button"
                        className="absolute inset-y-0 end-1 my-auto inline-flex size-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        onClick={() => setShowPassword((visible) => !visible)}
                        aria-label={showPassword ? t('auth.hide_password') : t('auth.show_password')}
                        aria-pressed={showPassword}
                    >
                        {showPassword ? <EyeOffIcon className="size-4" /> : <EyeIcon className="size-4" />}
                    </button>
                </div>
            </FormField>
            <FormField
                label={t('staff.password_confirmation')}
                htmlFor="staff-create-password-confirmation"
                error={fieldError('password_confirmation')}
                icon={LockIcon}
                required={passwordRequired || form.data.password !== ''}
            >
                <div className="relative">
                    <Input
                        id="staff-create-password-confirmation"
                        name="staff_create_password_confirmation"
                        type={showPasswordConfirmation ? 'text' : 'password'}
                        value={form.data.password_confirmation}
                        required={passwordRequired || form.data.password !== ''}
                        placeholder={passwordRequired ? undefined : t('staff.password_optional')}
                        aria-invalid={fieldState('password_confirmation') === 'error'}
                        className={`${formControlStateClass(fieldState('password_confirmation'))} pe-10`}
                        onBlur={() => markTouched('password_confirmation')}
                        onChange={(event) => setField('password_confirmation', event.target.value)}
                        {...autocompleteOff}
                    />
                    <button
                        type="button"
                        className="absolute inset-y-0 end-1 my-auto inline-flex size-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        onClick={() => setShowPasswordConfirmation((visible) => !visible)}
                        aria-label={showPasswordConfirmation ? t('auth.hide_password') : t('auth.show_password')}
                        aria-pressed={showPasswordConfirmation}
                    >
                        {showPasswordConfirmation ? <EyeOffIcon className="size-4" /> : <EyeIcon className="size-4" />}
                    </button>
                </div>
            </FormField>
            <FormField
                label={t('common.status')}
                htmlFor="staff-create-status"
                error={fieldError('status')}
                required
                className="sm:col-span-2"
            >
                <StaffStatusSwitch
                    id="staff-create-status"
                    value={form.data.status}
                    onChange={(status) => {
                        setField('status', status);
                        markTouched('status');
                    }}
                />
                <p
                    className={cn(
                        'mt-1.5 h-4 text-[12px] font-medium leading-4 text-danger',
                        form.data.status !== 'inactive' && 'invisible',
                    )}
                    aria-live="polite"
                >
                    {form.data.status === 'inactive' ? t('staff.inactive_login_hint') : '\u00a0'}
                </p>
            </FormField>
        </>
    );

    const formProps = {
        onSubmit: submit,
        autoComplete: 'off' as const,
        noValidate: true,
    };

    return (
        <form {...formProps} className="relative flex min-h-0 flex-1 flex-col">
            <div aria-hidden="true" className="pointer-events-none absolute h-0 w-0 overflow-hidden opacity-0">
                <input type="text" tabIndex={-1} autoComplete="username" />
                <input type="password" tabIndex={-1} autoComplete="current-password" />
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5 sm:py-5">
                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">{fields}</div>
            </div>
            <FormActionBar mode={mode} onCancel={onCancel} processing={form.processing} />
        </form>
    );
}
