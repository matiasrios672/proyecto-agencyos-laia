/** Nombre interno del rol: 'sysadmin', 'dueno', 'empleado' o uno creado desde «Roles y permisos». */
export type Role = string;

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    job_title: string | null;
    role: Role | null;
    role_label: string | null;
    is_sysadmin: boolean;
    must_change_password?: boolean;
    geo_enabled: boolean;
}

export interface SharedProps {
    app: { name: string };
    auth: { user: AuthUser; permissions: string[] } | null;
    unread_notifications: number;
    view_as: { name: string; role_label: string | null } | null;
    view_as_options: { id: number; name: string; role_label: string | null }[];
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

export type Options = Record<string, string>;

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface PendingItem {
    key: string;
    label: string;
    tab: string;
}

export interface ClientRow {
    pending_data: PendingItem[];
    id: number;
    name: string;
    business_name: string;
    tax_id: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    account_status: string;
    is_active: boolean;
    team_count: number;
    team: string[];
    services_count: number;
    /** Montos por moneda; null si el usuario no ve finanzas. */
    monthly: string[] | null;
    pending: string[] | null;
    overdue_count: number | null;
}

export interface ClientDetail {
    id: number;
    business_name: string;
    trade_name: string | null;
    name: string;
    tax_id: string | null;
    tax_condition: string | null;
    tax_condition_label: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    notes: string | null;
    account_status: string;
    is_active: boolean;
}

export interface VaultRow {
    id: number;
    category: string;
    category_label: string;
    label: string;
    url: string | null;
    username: string | null;
    has_secret: boolean;
    has_notes: boolean;
}

export interface PersonRef {
    id: number;
    name: string;
    job_title: string | null;
}
