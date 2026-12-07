export type StaffRoleOption = {
    id: number;
    name: string;
};

export type StaffFormValues = {
    username: string;
    password: string;
    password_confirmation: string;
    status: string;
    role_ids: number[];
};

export function emptyStaffForm(): StaffFormValues {
    return {
        username: '',
        password: '',
        password_confirmation: '',
        status: 'active',
        role_ids: [],
    };
}
