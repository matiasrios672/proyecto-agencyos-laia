import { router } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight, Download, ScrollText, Search, ShieldAlert, Users, Activity as ActivityIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout';
import type { Paginated } from '@/types';

interface Entry {
    id: number;
    at: string | null;
    log: string | null;
    event: string | null;
    description: string;
    causer: { id: number; name: string } | null;
    subject: { type: string; label: string; id: number; name: string | null; url: string | null } | null;
    properties: Record<string, unknown>;
}

interface Filters { q: string; user: string; log: string; event: string; subject: string; from: string; to: string }

interface Props {
    entries: Paginated<Entry>;
    filters: Filters;
    users: { id: number; name: string }[];
    logs: { value: string; label: string }[];
    subjects: { value: string; label: string }[];
    stats: { today: number; people: number; failed_logins: number; total: number };
}

const EVENT_LABEL: Record<string, string> = {
    created: 'Alta', updated: 'Cambio', deleted: 'Baja', restored: 'Restaurado', login: 'Ingreso', logout: 'Salida',
    login_failed: 'Ingreso fallido', locked_out: 'Bloqueo', password_reset: 'Nueva contraseña', post: 'POST', put: 'PUT', patch: 'PATCH', delete: 'DELETE', get: 'GET',
};

function tone(e: Entry): 'danger' | 'success' | 'warning' | 'default' {
    if (e.event === 'login_failed' || e.event === 'locked_out' || e.event === 'deleted') return 'danger';
    if (e.event === 'created' || e.event === 'login') return 'success';
    if (e.event === 'updated') return 'warning';
    const status = Number((e.properties as { status?: number }).status ?? 0);
    return status >= 400 ? 'danger' : 'default';
}

const show = (v: unknown): string => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

function Detail({ e }: { e: Entry }) {
    const p = e.properties as { attributes?: Record<string, unknown>; old?: Record<string, unknown> } & Record<string, unknown>;
    const changes = p.attributes ? Object.keys(p.attributes) : [];
    const rest = Object.fromEntries(Object.entries(p).filter(([k]) => k !== 'attributes' && k !== 'old'));
    return (
        <div className="grid gap-3 bg-muted/40 px-4 py-3 text-sm">
            {e.subject && (
                <p className="text-muted-foreground">
                    Sobre: <span className="font-medium text-foreground">{e.subject.label} #{e.subject.id}{e.subject.name ? ` · ${e.subject.name}` : ''}</span>
                    {e.subject.url && <> · <a className="text-primary underline" href={e.subject.url}>abrir</a></>}
                </p>
            )}
            {changes.length > 0 && (
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="w-full text-left text-xs">
                        <thead className="text-muted-foreground"><tr><th className="px-3 py-1.5">Campo</th><th className="px-3 py-1.5">Antes</th><th className="px-3 py-1.5">Después</th></tr></thead>
                        <tbody>
                            {changes.map((k) => (
                                <tr key={k} className="border-t">
                                    <td className="px-3 py-1.5 font-medium">{k}</td>
                                    <td className="px-3 py-1.5 text-muted-foreground break-all">{e.event === 'created' ? '—' : show(p.old?.[k])}</td>
                                    <td className="px-3 py-1.5 break-all">{show(p.attributes?.[k])}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {Object.keys(rest).length > 0 && (
                <dl className="grid gap-x-4 gap-y-1 text-xs sm:grid-cols-[auto_1fr]">
                    {Object.entries(rest).map(([k, v]) => (
                        <div key={k} className="contents">
                            <dt className="font-medium text-muted-foreground">{k}</dt>
                            <dd className="break-all font-mono">{show(v)}</dd>
                        </div>
                    ))}
                </dl>
            )}
            {changes.length === 0 && Object.keys(rest).length === 0 && <p className="text-xs text-muted-foreground">Sin más detalle.</p>}
        </div>
    );
}

export default function Audit({ entries, filters, users, logs, subjects, stats }: Props) {
    const [f, setF] = useState<Filters>(filters);
    const [open, setOpen] = useState<number | null>(null);
    const first = useRef(true);

    const apply = (next: Filters) => {
        const clean = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== ''));
        router.get('/admin/auditoria', clean, { preserveState: true, preserveScroll: true, replace: true });
    };
    // La búsqueda de texto espera a que termines de escribir.
    useEffect(() => {
        if (first.current) { first.current = false; return; }
        const t = setTimeout(() => apply(f), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [f.q]);
    const set = (k: keyof Filters, v: string) => { const next = { ...f, [k]: v }; setF(next); if (k !== 'q') apply(next); };
    const exportUrl = '/admin/auditoria/exportar?' + new URLSearchParams(Object.entries(f).filter(([, v]) => v !== '')).toString();
    const active = Object.values(f).some((v) => v !== '');

    return (
        <AppLayout title="Auditoría">
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {[
                    { icon: ActivityIcon, label: 'Registros hoy', value: stats.today },
                    { icon: Users, label: 'Personas activas (24 h)', value: stats.people },
                    { icon: ShieldAlert, label: 'Ingresos fallidos (24 h)', value: stats.failed_logins, warn: stats.failed_logins > 0 },
                    { icon: ScrollText, label: 'Registros en total', value: stats.total },
                ].map((s) => (
                    <Card key={s.label}>
                        <CardContent className="flex items-center gap-3 p-4">
                            <s.icon className={`size-5 ${s.warn ? 'text-danger' : 'text-muted-foreground'}`} />
                            <div><p className="text-2xl font-semibold leading-none">{s.value}</p><p className="mt-1 text-xs text-muted-foreground">{s.label}</p></div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <Card className="mb-4">
                <CardContent className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input className="pl-9" placeholder="Buscar en descripción y detalle…" aria-label="Buscar" value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} />
                    </div>
                    <Select aria-label="Persona" value={f.user} onChange={(e) => set('user', e.target.value)}>
                        <option value="">Todas las personas</option>
                        <option value="system">Sistema (automático)</option>
                        {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                    </Select>
                    <Select aria-label="Tipo de registro" value={f.log} onChange={(e) => set('log', e.target.value)}>
                        <option value="">Todos los tipos</option>
                        {logs.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}
                    </Select>
                    <Select aria-label="Sobre qué" value={f.subject} onChange={(e) => set('subject', e.target.value)}>
                        <option value="">Sobre cualquier cosa</option>
                        {subjects.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                    </Select>
                    <Select aria-label="Evento" value={f.event} onChange={(e) => set('event', e.target.value)}>
                        <option value="">Todos los eventos</option>
                        {Object.entries(EVENT_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </Select>
                    <label className="flex items-center gap-2 text-xs text-muted-foreground">Desde
                        <Input type="date" value={f.from} onChange={(e) => set('from', e.target.value)} />
                    </label>
                    <label className="flex items-center gap-2 text-xs text-muted-foreground">Hasta
                        <Input type="date" value={f.to} onChange={(e) => set('to', e.target.value)} />
                    </label>
                    <div className="flex items-center gap-2 sm:col-span-2 sm:justify-end">
                        {active && <Button variant="ghost" size="sm" onClick={() => { const empty = { q: '', user: '', log: '', event: '', subject: '', from: '', to: '' }; setF(empty); apply(empty); }}>Limpiar filtros</Button>}
                        <Button variant="outline" size="sm" onClick={() => { window.location.href = exportUrl; }}><Download /> Exportar CSV</Button>
                    </div>
                </CardContent>
            </Card>

            <Card>
                {entries.data.length === 0 ? (
                    <EmptyState icon={ScrollText} title="Sin registros" description={active ? 'Ningún registro coincide con los filtros.' : 'Todavía no se registró actividad.'} />
                ) : (
                    <ul className="divide-y">
                        {entries.data.map((e) => (
                            <li key={e.id}>
                                <button type="button" className="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-muted/50" aria-expanded={open === e.id} onClick={() => setOpen(open === e.id ? null : e.id)}>
                                    <ChevronDown className={`mt-1 size-4 shrink-0 text-muted-foreground transition-transform ${open === e.id ? '' : '-rotate-90'}`} />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium break-words">
                                            {e.description}
                                            {e.subject && e.log !== 'http' && <span className="font-normal text-muted-foreground"> · {e.subject.label}{e.subject.name ? ` “${e.subject.name}”` : ` #${e.subject.id}`}</span>}
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">{e.causer?.name ?? 'Sistema'} · {e.at}</p>
                                    </div>
                                    <div className="flex shrink-0 flex-wrap justify-end gap-1.5">
                                        {e.event && <Badge variant={tone(e)}>{EVENT_LABEL[e.event] ?? e.event}</Badge>}
                                        {e.log && <Badge>{logs.find((l) => l.value === e.log)?.label ?? e.log}</Badge>}
                                    </div>
                                </button>
                                {open === e.id && <Detail e={e} />}
                            </li>
                        ))}
                    </ul>
                )}
                {entries.last_page > 1 && (
                    <div className="flex items-center justify-between border-t px-4 py-3 text-sm text-muted-foreground">
                        <span>{entries.from}–{entries.to} de {entries.total}</span>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" disabled={!entries.prev_page_url} onClick={() => entries.prev_page_url && router.get(entries.prev_page_url, {}, { preserveState: true })}><ChevronLeft /> Anterior</Button>
                            <Button variant="outline" size="sm" disabled={!entries.next_page_url} onClick={() => entries.next_page_url && router.get(entries.next_page_url, {}, { preserveState: true })}>Siguiente <ChevronRight /></Button>
                        </div>
                    </div>
                )}
            </Card>
        </AppLayout>
    );
}
