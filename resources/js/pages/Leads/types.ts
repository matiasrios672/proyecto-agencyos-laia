export interface Lead {
    id: number;
    name: string;
    industry: string | null;
    location: string | null;
    source: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    status: string;
    notes: string | null;
    last_contacted_at: string | null;
    unsubscribed: boolean;
    follow_up_at: string | null;
    follow_up_note: string | null;
    follow_up_overdue: boolean;
    quotes: { id: number; number: string }[];
    client: { id: number; name: string } | null;
}

export interface Preset {
    label: string;
    subject: string;
    title: string;
    subtitle: string;
    message: string;
    services: boolean;
    meeting: boolean;
    whatsapp: string;
}

/** Mismas variables que reemplaza el servidor en los correos. */
export const personalize = (text: string, lead: Lead, company: string) =>
    text.replaceAll('{nombre}', lead.name).replaceAll('{rubro}', (lead.industry ?? 'su rubro').toLowerCase()).replaceAll('{ciudad}', lead.location ?? 'su zona').replaceAll('{empresa}', company);
