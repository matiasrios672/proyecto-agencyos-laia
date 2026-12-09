import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input, Label } from '@/components/ui/input';
import type { Lead } from './types';

const isoDay = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);

/** Programa el recordatorio de seguimiento: ese día llega un aviso (campanita y push) a quien lo programó. */
export default function FollowUpDialog({ lead, onClose }: { lead: Lead; onClose: () => void }) {
    const [date, setDate] = useState(lead.follow_up_at ?? '');
    const [note, setNote] = useState(lead.follow_up_note ?? '');
    const [busy, setBusy] = useState(false);
    const today = isoDay(new Date());

    const quick = (days: number) => setDate(isoDay(new Date(Date.now() + days * 86400000)));

    const send = (payload: { follow_up_at: string | null; follow_up_note: string | null }) => {
        setBusy(true);
        router.post(`/leads/${lead.id}/seguimiento`, payload, { preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        send({ follow_up_at: date || null, follow_up_note: note.trim() || null });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="flex min-h-0 flex-col">
                    <DialogHeader>
                        <DialogTitle>Seguimiento de {lead.name}</DialogTitle>
                        <DialogDescription>Elegí cuándo volver a contactarlo. Ese día te avisamos.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <div className="flex flex-wrap gap-2">
                            <Button type="button" variant="outline" size="sm" onClick={() => quick(1)}>Mañana</Button>
                            <Button type="button" variant="outline" size="sm" onClick={() => quick(3)}>En 3 días</Button>
                            <Button type="button" variant="outline" size="sm" onClick={() => quick(7)}>En una semana</Button>
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="fu-date">Fecha</Label>
                            <Input id="fu-date" type="date" min={today} value={date} onChange={(e) => setDate(e.target.value)} />
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="fu-note">Qué hay que hacer (opcional)</Label>
                            <Input id="fu-note" maxLength={200} placeholder="Ej.: llamar para mostrar el presupuesto" value={note} onChange={(e) => setNote(e.target.value)} />
                        </div>
                    </DialogBody>
                    <DialogFooter>
                        {lead.follow_up_at && <Button type="button" variant="ghost" className="mr-auto" disabled={busy} onClick={() => send({ follow_up_at: null, follow_up_note: null })}>Quitar seguimiento</Button>}
                        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
                        <Button type="submit" disabled={busy || !date}>Guardar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
