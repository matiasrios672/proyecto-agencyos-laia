import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Building2, CalendarClock, ChevronLeft, ChevronRight, Download, FileText, Globe, Loader2, Mail, MapPin, MessageCircle, Pencil, Plus, Search, SlidersHorizontal, Target, Trash2, Upload } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FieldError, Input, Label } from '@/components/ui/input';
import { Select, Textarea } from '@/components/ui/select';
import { ExportButton } from '@/components/ExportButton';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';
import type { Options, Paginated, SharedProps } from '@/types';
import ComposeDialog from './ComposeDialog';
import FollowUpDialog from './FollowUpDialog';
import { personalize, type Lead, type Preset } from './types';

interface Props {
    leads: Paginated<Lead>;
    filters: { q: string; status: string; industry: string; location: string };
    statuses: Options;
    counts: Record<string, number>;
    industries: string[];
    locations: string[];
    services: { id: number; name: string }[];
    presets: Record<string, Preset>;
    company: string;
    meetingUrl: string | null;
    remainingToday: number;
    can: { create: boolean; edit: boolean; contact: boolean; delete: boolean };
}

const fmt = (iso: string) => new Date(iso).toLocaleDateString('es-AR', { day: 'numeric', month: 'short' });

export default function Index({ leads, filters, statuses, counts, industries, locations, services, presets, company, meetingUrl, remainingToday, can }: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const [search, setSearch] = useState(filters.q);
    const [importing, setImporting] = useState(false);
    const [editing, setEditing] = useState<Lead | 'new' | null>(null);
    const [mailing, setMailing] = useState<Lead[] | null>(null);
    const [chatting, setChatting] = useState<Lead | null>(null);
    const [deleting, setDeleting] = useState<Lead | null>(null);
    const [following, setFollowing] = useState<Lead | null>(null);
    const canQuote = usePage<SharedProps>().props.auth!.permissions.includes('quotes.create');

    const filter = (changes: Partial<Props['filters']>) => {
        setSelected([]);
        const next = { ...filters, q: search, ...changes };
        router.get('/leads', Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '')), { preserveState: true, replace: true });
    };

    const mailable = leads.data.filter((l) => l.email && !l.unsubscribed);
    const chosen = mailable.filter((l) => selected.includes(l.id));
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);

    return (
        <AppLayout title="Leads">
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">Posibles clientes: cargalos, escribiles y seguí en qué están.</p>
                <div className="flex flex-wrap gap-2">
                <ExportButton dataset="leads" permission="leads.export" filters={{ q: search || undefined, status: filters.status || undefined, industry: filters.industry || undefined, location: filters.location || undefined }} scope="Se exportan los leads que coinciden con la búsqueda y los filtros actuales." />
                {can.create && (
                    <>
                        {can.edit && <Link href="/leads/ajustes"><Button variant="ghost"><SlidersHorizontal /> Ajustes</Button></Link>}
                        <Button variant="outline" onClick={() => setImporting(true)}><Upload /> Importar CSV</Button>
                        <Button onClick={() => setEditing('new')}><Plus /> Nuevo lead</Button>
                    </>
                )}
                </div>
            </div>

            <div className="mb-4 flex flex-wrap gap-2">
                {[['', 'Todos', total] as const, ...Object.entries(statuses).map(([v, l]) => [v, l, Number(counts[v] ?? 0)] as const)].map(([value, label, n]) => (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={filters.status === value}
                        onClick={() => filter({ status: value })}
                        className={cn('flex min-w-28 flex-col rounded-xl border bg-card px-4 py-2.5 text-left transition-colors hover:bg-muted', filters.status === value && 'border-primary ring-1 ring-primary')}
                    >
                        <span className="text-xl font-bold tabular-nums">{n}</span>
                        <span className="text-xs text-muted-foreground">{label}</span>
                    </button>
                ))}
            </div>

            <form className="mb-4 flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); filter({}); }}>
                <div className="relative min-w-56 flex-1">
                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input className="pl-9" placeholder="Buscar por nombre, email o teléfono" aria-label="Buscar" value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>
                {industries.length > 0 && (
                    <div className="w-56">
                        <Select aria-label="Rubro" value={filters.industry} onChange={(e) => filter({ industry: e.target.value })}>
                            <option value="">Todos los rubros</option>
                            {industries.map((i) => <option key={i} value={i}>{i}</option>)}
                        </Select>
                    </div>
                )}
                {locations.length > 0 && (
                    <div className="w-56">
                        <Select aria-label="Ubicación" value={filters.location} onChange={(e) => filter({ location: e.target.value })}>
                            <option value="">Todas las ubicaciones</option>
                            {locations.map((i) => <option key={i} value={i}>{i}</option>)}
                        </Select>
                    </div>
                )}
                <Button type="submit" variant="secondary">Buscar</Button>
            </form>

            {can.contact && mailable.length > 0 && (
                <div className="mb-3 flex flex-wrap items-center gap-3 rounded-lg border bg-card px-4 py-2.5 text-sm">
                    <label className="flex items-center gap-3">
                        <input
                            type="checkbox"
                            className="size-4 accent-[var(--primary)]"
                            checked={chosen.length === mailable.length}
                            onChange={(e) => setSelected(e.target.checked ? mailable.map((l) => l.id) : [])}
                        />
                        {chosen.length === 0 ? 'Elegir todos los que tienen email' : `${chosen.length} elegidos`}
                    </label>
                    <Button size="sm" className="ml-auto" disabled={chosen.length === 0} onClick={() => setMailing(chosen)}><Mail /> Enviar correo</Button>
                </div>
            )}

            <Card className="overflow-hidden">
                {leads.data.length === 0 ? (
                    <EmptyState
                        icon={Target}
                        title={total === 0 ? 'Todavía no hay leads' : 'Nada coincide con la búsqueda'}
                        description={total === 0 ? 'Importá un CSV con las columnas nombre, rubro, ciudad o provincia, email y telefono, o cargalos de a uno.' : 'Probá con otro texto o quitá los filtros.'}
                    />
                ) : (
                    <ul className="divide-y">
                        {leads.data.map((lead) => (
                            <li key={lead.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                                {can.contact && (
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-[var(--primary)]"
                                        aria-label={`Elegir ${lead.name}`}
                                        disabled={!lead.email || lead.unsubscribed}
                                        checked={selected.includes(lead.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, lead.id] : selected.filter((x) => x !== lead.id))}
                                    />
                                )}
                                <div className="min-w-52 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{lead.name}</span>
                                        {lead.industry && <Badge variant="primary">{lead.industry}</Badge>}
                                        {lead.location && <Badge><MapPin className="mr-1 size-3" />{lead.location}</Badge>}
                                        {lead.source === 'web' && <Badge variant="success"><Globe className="mr-1 size-3" />Desde la web</Badge>}
                                        {lead.unsubscribed && <Badge variant="danger">Pidió la baja</Badge>}
                                    </div>
                                    <p className="mt-0.5 break-all text-sm text-muted-foreground">{[lead.email, lead.phone].filter(Boolean).join(' · ')}</p>
                                    {lead.follow_up_at && (
                                        <p className={cn('mt-0.5 flex items-center gap-1 text-xs', lead.follow_up_overdue ? 'font-medium text-danger' : 'text-muted-foreground')}>
                                            <CalendarClock className="size-3.5" /> Seguimiento {fmt(`${lead.follow_up_at}T12:00:00`)}{lead.follow_up_note ? ` · ${lead.follow_up_note}` : ''}
                                        </p>
                                    )}
                                    {(lead.quotes.length > 0 || lead.client) && (
                                        <p className="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs">
                                            {lead.quotes.map((q) => (
                                                <Link key={q.id} href={`/presupuestos/${q.id}`} className="inline-flex items-center gap-1 text-primary hover:underline"><FileText className="size-3.5" /> {q.number}</Link>
                                            ))}
                                            {lead.client && <Link href={`/clientes/${lead.client.id}`} className="inline-flex items-center gap-1 font-medium text-success hover:underline"><Building2 className="size-3.5" /> Ya es cliente: {lead.client.name}</Link>}
                                        </p>
                                    )}
                                    {lead.notes && <p className="mt-0.5 line-clamp-1 text-xs text-muted-foreground">{lead.notes}</p>}
                                </div>
                                <p className="w-28 text-xs text-muted-foreground">{lead.last_contacted_at ? `Contactado ${fmt(lead.last_contacted_at)}` : 'Sin contactar'}</p>
                                {can.edit ? (
                                    <div className="w-36">
                                        <Select aria-label={`Estado de ${lead.name}`} value={lead.status} onChange={(e) => router.post(`/leads/${lead.id}/estado`, { status: e.target.value }, { preserveScroll: true, preserveState: true })}>
                                            {Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                        </Select>
                                    </div>
                                ) : (
                                    <Badge>{statuses[lead.status]}</Badge>
                                )}
                                <div className="flex gap-1">
                                    {can.contact && (
                                        <>
                                            <Button variant="outline" size="sm" disabled={!lead.whatsapp || lead.unsubscribed} title={lead.whatsapp ? 'Escribir por WhatsApp' : 'Sin un celular válido'} onClick={() => setChatting(lead)}>
                                                <MessageCircle /> WhatsApp
                                            </Button>
                                            <Button variant="outline" size="sm" disabled={!lead.email || lead.unsubscribed} onClick={() => setMailing([lead])}><Mail /> Email</Button>
                                        </>
                                    )}
                                    {can.edit && <Button variant="ghost" size="icon" aria-label={`Programar seguimiento de ${lead.name}`} title="Programar seguimiento" onClick={() => setFollowing(lead)}><CalendarClock /></Button>}
                                    {canQuote && <Button variant="ghost" size="icon" aria-label={`Crear presupuesto para ${lead.name}`} title="Crear presupuesto" onClick={() => router.visit(`/presupuestos/create?lead=${lead.id}`)}><FileText /></Button>}
                                    {can.edit && <Button variant="ghost" size="icon" aria-label={`Editar ${lead.name}`} onClick={() => setEditing(lead)}><Pencil /></Button>}
                                    {can.delete && <Button variant="ghost" size="icon" aria-label={`Eliminar ${lead.name}`} onClick={() => setDeleting(lead)}><Trash2 /></Button>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            {leads.last_page > 1 && (
                <div className="mt-4 flex items-center justify-between text-sm text-muted-foreground">
                    <span>{leads.from}–{leads.to} de {leads.total}</span>
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" disabled={!leads.prev_page_url} onClick={() => { setSelected([]); if (leads.prev_page_url) router.get(leads.prev_page_url, {}, { preserveState: true }); }}><ChevronLeft /> Anterior</Button>
                        <Button variant="outline" size="sm" disabled={!leads.next_page_url} onClick={() => { setSelected([]); if (leads.next_page_url) router.get(leads.next_page_url, {}, { preserveState: true }); }}>Siguiente <ChevronRight /></Button>
                    </div>
                </div>
            )}

            {importing && <ImportDialog onClose={() => setImporting(false)} />}
            {editing && <LeadDialog lead={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            {mailing && (
                <ComposeDialog
                    leads={mailing}
                    presets={presets}
                    services={services}
                    meetingUrl={meetingUrl}
                    remainingToday={remainingToday}
                    onClose={() => setMailing(null)}
                    onSent={() => { setMailing(null); setSelected([]); }}
                />
            )}
            {following && <FollowUpDialog lead={following} onClose={() => setFollowing(null)} />}
            {chatting && <WhatsappDialog lead={chatting} presets={presets} company={company} onClose={() => setChatting(null)} />}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Eliminar lead"
                description={`Se quita ${deleting?.name ?? ''} de la lista.`}
                confirmLabel="Eliminar"
                destructive
                onConfirm={() => { if (deleting) router.delete(`/leads/${deleting.id}`, { preserveScroll: true }); setDeleting(null); }}
            />
        </AppLayout>
    );
}

function ImportDialog({ onClose }: { onClose: () => void }) {
    const form = useForm<{ file: File | null }>({ file: null });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/leads/importar', { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>Importar leads</DialogTitle>
                        <DialogDescription>Un CSV con las columnas nombre, rubro, ciudad o provincia (opcional), email y telefono. Los repetidos se saltean, pero si les falta la ubicación se completa.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <a href="/leads/plantilla.csv" className="flex items-center gap-2 text-sm font-medium underline"><Download className="size-4" /> Descargar plantilla de ejemplo</a>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-file">Archivo (hasta 2 MB)</Label>
                            <input id="l-file" type="file" accept=".csv,.txt,text/csv" required className="text-sm" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                            <FieldError message={form.errors.file} />
                        </div>
                    </DialogBody>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
                        <Button type="submit" disabled={form.processing || !form.data.file}>{form.processing ? <Loader2 className="animate-spin" /> : <Upload />} Importar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function LeadDialog({ lead, onClose }: { lead: Lead | null; onClose: () => void }) {
    const form = useForm({ name: lead?.name ?? '', industry: lead?.industry ?? '', location: lead?.location ?? '', email: lead?.email ?? '', phone: lead?.phone ?? '', notes: lead?.notes ?? '' });
    const errors = { ...(usePage().props.errors as Record<string, string>), ...(form.errors as Record<string, string>) };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, preserveState: true, onSuccess: onClose };
        if (lead) form.put(`/leads/${lead.id}`, options);
        else form.post('/leads', options);
    };

    const field = (key: 'name' | 'industry' | 'location' | 'email' | 'phone', label: string, type = 'text') => (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={`l-${key}`}>{label}</Label>
            <Input id={`l-${key}`} type={type} required={key === 'name'} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
            <FieldError message={errors[key]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="flex min-h-0 flex-col">
                    <DialogHeader>
                        <DialogTitle>{lead ? 'Editar lead' : 'Nuevo lead'}</DialogTitle>
                        <DialogDescription>Con un email o un teléfono alcanza.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        {field('name', 'Nombre *')}
                        {field('industry', 'Rubro')}
                        {field('location', 'Ubicación (ciudad, provincia)')}
                        {field('email', 'Email', 'email')}
                        {field('phone', 'Teléfono')}
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-notes">Notas</Label>
                            <Textarea id="l-notes" rows={3} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </div>
                    </DialogBody>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
                        <Button type="submit" disabled={form.processing}>Guardar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function WhatsappDialog({ lead, presets, company, onClose }: { lead: Lead; presets: Record<string, Preset>; company: string; onClose: () => void }) {
    const keys = Object.keys(presets);
    const [preset, setPreset] = useState(lead.last_contacted_at && presets.seguimiento ? 'seguimiento' : keys[0]);
    const [text, setText] = useState(personalize(presets[preset].whatsapp, lead, company));

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>WhatsApp a {lead.name}</DialogTitle>
                    <DialogDescription>Se abre el chat con el mensaje escrito; lo enviás vos desde WhatsApp.</DialogDescription>
                </DialogHeader>
                <DialogBody>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="w-preset">Punto de partida</Label>
                        <Select id="w-preset" value={preset} onChange={(e) => { setPreset(e.target.value); setText(personalize(presets[e.target.value].whatsapp, lead, company)); }}>
                            {keys.map((k) => <option key={k} value={k}>{presets[k].label}</option>)}
                        </Select>
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="w-text">Mensaje</Label>
                        <Textarea id="w-text" rows={6} value={text} onChange={(e) => setText(e.target.value)} />
                    </div>
                    <p className="text-xs text-muted-foreground">Número: +{lead.whatsapp}</p>
                </DialogBody>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>Cancelar</Button>
                    <Button
                        disabled={text.trim() === ''}
                        onClick={() => {
                            window.open(`https://wa.me/${lead.whatsapp}?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
                            router.post(`/leads/${lead.id}/whatsapp`, {}, { preserveScroll: true, preserveState: true });
                            onClose();
                        }}
                    >
                        <MessageCircle /> Abrir WhatsApp
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
