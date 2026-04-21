import { Config } from 'ziggy-js';

export interface User {
    id: number;
    uuid: string;
    name: string;
    email: string;
    email_verified_at?: string;
    branch_id?: number | null;
    role: 'superadmin_pusat' | 'manager_cabang' | 'kasir';
    is_active: boolean;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
    flash: {
        success?: string;
        error?: string;
    };
    pos: {
        instance_mode: 'central' | 'branch';
        instance_label: string;
        instance_id: string;
        branch_code: string;
        payment_methods: Record<string, string>;
        cash_movement_types: Record<string, string>;
        void_limit: number;
    };
    ziggy: Config & { location: string };
};
