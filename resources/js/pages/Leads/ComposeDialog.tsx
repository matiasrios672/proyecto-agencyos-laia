import { useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { Loader2, Send } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FieldError, Input, Label } from '@/components/ui/input';
import { Textarea } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { Lead, Preset } from './types';

interface Props {
    leads: Lead[];
    presets: Record<string, Preset>;
    services: { id: number; name: string }[];
    meetingUrl: string | null;
    remainingToday: number;
    onClose: () => void;
    onSent: () => void;
}

export default function ComposeDialog({ leads, presets, services, meetingUrl, remainingToday, onClose, onSent }: Props) {
    const first = Object.keys(presets)[0];
    const fromPreset = (key: string) => {
        const p = presets[key];
        return {
            subject: p.subject,
            title: p.title,
            subtitle: p.subtitle,
            message: p.message,
            service_ids: p.services ? services.slice(0, 4).map((s) => s.id) : [],
            meeting: p.meeting,
        };
    };

    const [preset, setPreset] = useState(first);
    const form = useForm({ ...fromPreset(first), meeting_url: meetingUrl ?? '' });
    const [preview, setPreview] = useState<{ subject: string; html: string } | null>(null);
    const errors = { ...(usePage().props.errors as Record<string, string>), ...(form.errors as Record<string, string>) };

    const recipients = leads.filter((l) => l.email && !l.unsubscribed);
    const campaign = JSON.stringify(form.data);

    // Vista previa en vivo con los datos del primer destinatario.
    useEffect(() => {
        const timer = setTimeout(async () => {
            try {
                const { data } = await axios.post<{ subject: string; html: string }>('/leads/vista-previa', { ...JSON.parse(campaign), lead_id: recipients[0]?.id });
                setPreview(data);
            } catch {
                /* se conserva la última vista previa válida (p. ej. mientras se escribe el enlace) */
            }
        }, 500);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [campaign]);

    const choose = (key: string) => {
        setPreset(key);
        form.setData({ ...fromPreset(key), meeting_url: form.data.meeting_url });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lead_ids: recipients.map((l) => l.id) }));
        form.post('/leads/enviar', { preserveScroll: true, preserveState: true, onSuccess: onSent });
    };

    const toggleService = (id: number) =>
        form.setData('service_ids', form.data.service_ids.includes(id) ? form.data.service_ids.filter((x) => x !== id) : [...form.data.service_ids, id]);

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-w-5xl">
                <form onSubmit={submit} className="flex min-h-0 flex-col">
                    <DialogHeader>
                        <DialogTitle>
                            Correo para {recipients.length === 1 ? recipients[0].name : `${recipients.length} leads`}
                        </DialogTitle>
                        <DialogDescription>
                            Cada uno lo recibe por separado, con su nombre. Usá {'{nombre}'}, {'{rubro}'} y {'{empresa}'} para personalizar.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogBody className="grid gap-5 lg:grid-cols-2">
                        <div className="flex flex-col gap-4">
                            <div className="flex flex-wrap gap-2" role="group" aria-label="Punto de partida">
                                {Object.entries(presets).map(([key, p]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-pressed={preset === key}
                                        onClick={() => choose(key)}
                                        className={cn('rounded-full border px-3 py-1.5 text-xs font-medium transition-colors hover:bg-muted', preset === key && 'border-primary bg-accent text-accent-foreground')}
                                    >
                                        {p.label}
                                    </button>
                                ))}
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="m-subject">Asunto</Label>
                                <Input id="m-subject" required maxLength={150} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                                <FieldError message={errors.subject} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="m-title">Titular de la cabecera</Label>
                                <Input id="m-title" required maxLength={90} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                                <FieldError message={errors.title} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="m-subtitle">Bajada</Label>
                                <Input id="m-subtitle" maxLength={160} value={form.data.subtitle} onChange={(e) => form.setData('subtitle', e.target.value)} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="m-message">Mensaje</Label>
                                <Textarea id="m-message" required rows={7} maxLength={3000} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} />
                                <FieldError message={errors.message} />
                            </div>
                            <fieldset className="flex flex-col gap-1">
                                <legend className="mb-1 text-sm font-medium">Servicios a mostrar (sin precios)</legend>
                                {services.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Todavía no hay servicios. Cargalos en <a href="/catalogo" className="underline">Catálogo</a> y aparecen acá.
                                    </p>
                                ) : (
                                    <div className="max-h-36 overflow-y-auto rounded-md border">
                                        {services.map((s) => (
                                            <label key={s.id} className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-muted">
                                                <input type="checkbox" className="size-4 accent-[var(--primary)]" checked={form.data.service_ids.includes(s.id)} onChange={() => toggleService(s.id)} />
                                                {s.name}
                                            </label>
                                        ))}
                                    </div>
                                )}
                            </fieldset>
                            <label className="flex items-center gap-3 text-sm font-medium">
                                <input type="checkbox" className="size-4 accent-[var(--primary)]" checked={form.data.meeting} onChange={(e) => form.setData('meeting', e.target.checked)} />
                                Invitar a una reunión
                            </label>
                            {form.data.meeting && (
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="m-url">Enlace para agendar (opcional)</Label>
                                    <Input id="m-url" type="url" placeholder="https://…" value={form.data.meeting_url} onChange={(e) => form.setData('meeting_url', e.target.value)} />
                                    <p className="text-xs text-muted-foreground">Sin enlace, el botón abre tu WhatsApp comercial o un correo de respuesta.</p>
                                    <FieldError message={errors.meeting_url} />
                                </div>
                            )}
                        </div>
                        <div className="flex min-h-96 flex-col overflow-hidden rounded-md border">
                            <p className="border-b bg-muted px-3 py-2 text-xs">
                                <span className="text-muted-foreground">Asunto: </span>
                                <strong>{preview?.subject}</strong>
                            </p>
                            <iframe title="Vista previa del correo" sandbox="" srcDoc={preview?.html ?? ''} className="min-h-[620px] w-full flex-1 bg-white" />
                        </div>
                    </DialogBody>
                    <DialogFooter className="flex-wrap items-center">
                        <p className="mr-auto text-xs text-muted-foreground">
                            Hoy podés enviar {remainingToday} más. Escribí solo a quienes tenga sentido contactar.
                        </p>
                        <FieldError message={errors.send} />
                        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
                        <Button type="submit" disabled={form.processing || recipients.length === 0 || remainingToday === 0}>
                            {form.processing ? <Loader2 className="animate-spin" /> : <Send />} Enviar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
