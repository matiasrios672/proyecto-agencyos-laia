import axios from 'axios';
import { Loader2, LogOut, UserMinus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Avatar } from '@/components/avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { ChatUser, ConversationDto } from './types';
import { apiError, refreshInbox } from './useMessaging';

const API = '/mensajes/api';
const fold = (s: string) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

interface Props {
    open: boolean;
    onClose: () => void;
    /** Sin grupo = crear uno nuevo. Con grupo (detalle) = ver integrantes y administrar. */
    group?: ConversationDto | null;
    onCreated?: (group: ConversationDto) => void;
    onChanged?: () => void;
    onLeft?: () => void;
}

export function GroupDialog(props: Props) {
    return (
        <Dialog open={props.open} onOpenChange={(o) => !o && props.onClose()}>
            {/* El contenido se monta al abrir: cada apertura empieza limpia. */}
            <DialogContent className="max-w-md">
                <Body {...props} />
            </DialogContent>
        </Dialog>
    );
}

function Body({ group, onClose, onCreated, onChanged, onLeft }: Props) {
    const creating = !group;
    const canManage = creating || Boolean(group.can_manage);
    const [teammates, setTeammates] = useState<ChatUser[]>([]);
    const [name, setName] = useState(group?.title ?? '');
    const [selected, setSelected] = useState<number[]>([]);
    const [q, setQ] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [confirmLeave, setConfirmLeave] = useState(false);

    useEffect(() => {
        if (!canManage) return;
        axios
            .get<{ teammates: ChatUser[] }>(`${API}/companeros`)
            .then((r) => setTeammates(r.data.teammates))
            .catch((e) => setError(apiError(e, 'No se pudo cargar el equipo.')));
    }, [canManage]);

    const run = async (action: () => Promise<void>) => {
        setBusy(true);
        setError(null);
        try {
            await action();
            await refreshInbox();
        } catch (e) {
            setError(apiError(e, 'No se pudo guardar. Probá de nuevo.'));
        } finally {
            setBusy(false);
        }
    };

    const create = () =>
        run(async () => {
            const { data } = await axios.post<{ conversation: ConversationDto }>(`${API}/grupos`, { name, user_ids: selected });
            onCreated?.(data.conversation);
        });
    const rename = () =>
        run(async () => {
            await axios.put(`${API}/grupos/${group!.id}`, { name });
            onChanged?.();
        });
    const add = () =>
        run(async () => {
            await axios.post(`${API}/grupos/${group!.id}/miembros`, { user_ids: selected });
            setSelected([]);
            onChanged?.();
        });
    const remove = (id: number) =>
        run(async () => {
            await axios.delete(`${API}/grupos/${group!.id}/miembros/${id}`);
            onChanged?.();
        });
    const leave = () =>
        run(async () => {
            await axios.post(`${API}/grupos/${group!.id}/salir`);
            onClose();
            onLeft?.();
        });

    const members = group?.members ?? [];
    const candidates = teammates.filter((t) => !members.some((m) => m.id === t.id) && (q === '' || fold(t.name).includes(fold(q))));

    return (
        <>
            <DialogHeader>
                <DialogTitle>{creating ? 'Nuevo grupo' : group.title}</DialogTitle>
                <DialogDescription>
                    {creating ? 'Solo quienes estén en el grupo pueden leerlo.' : `${members.length} integrantes · solo ellos pueden leerlo.`}
                </DialogDescription>
            </DialogHeader>
            <DialogBody>
                {error && (
                    <p role="alert" className="text-sm text-danger">
                        {error}
                    </p>
                )}

                {canManage && (
                    <div className="flex gap-2">
                        <Input placeholder="Nombre del grupo" aria-label="Nombre del grupo" maxLength={80} value={name} onChange={(e) => setName(e.target.value)} />
                        {!creating && (
                            <Button variant="outline" disabled={busy || !name.trim() || name.trim() === group.title} onClick={() => void rename()}>
                                Cambiar
                            </Button>
                        )}
                    </div>
                )}

                {!creating && (
                    <ul className="max-h-48 shrink-0 overflow-y-auto rounded-lg border" aria-label="Integrantes">
                        {members.map((m) => (
                            <li key={m.id} className="flex items-center gap-3 border-b px-3 py-2 last:border-0">
                                <Avatar name={m.name} className="size-8" />
                                <span className="min-w-0 flex-1 truncate text-sm">
                                    {m.name}
                                    {m.id === group.admin_id && <span className="ml-2 text-xs text-muted-foreground">Administra</span>}
                                </span>
                                {canManage && m.id !== group.admin_id && (
                                    <Button variant="ghost" size="icon" className="size-8" disabled={busy} aria-label={`Sacar a ${m.name}`} onClick={() => void remove(m.id)}>
                                        <UserMinus />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {canManage && (
                    <div className="flex flex-col gap-2">
                        <p className="text-sm font-medium">{creating ? 'Integrantes' : 'Agregar personas'}</p>
                        {!creating && <p className="text-xs text-muted-foreground">Quienes agregues van a ver todo el historial del grupo.</p>}
                        <Input placeholder="Buscar por nombre…" aria-label="Buscar compañero" value={q} onChange={(e) => setQ(e.target.value)} />
                        <ul className="max-h-48 overflow-y-auto rounded-lg border">
                            {candidates.length === 0 && <li className="p-4 text-center text-sm text-muted-foreground">No hay nadie para agregar.</li>}
                            {candidates.map((t) => (
                                <li key={t.id} className="border-b last:border-0">
                                    <label className="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-muted">
                                        <input
                                            type="checkbox"
                                            className="size-4 accent-[var(--primary)]"
                                            checked={selected.includes(t.id)}
                                            onChange={(e) => setSelected((s) => (e.target.checked ? [...s, t.id] : s.filter((i) => i !== t.id)))}
                                        />
                                        <Avatar name={t.name} className="size-8" />
                                        <span className="min-w-0 flex-1 truncate text-sm">{t.name}</span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                        {!creating && (
                            <Button variant="outline" size="sm" className="self-end" disabled={busy || selected.length === 0} onClick={() => void add()}>
                                {busy && <Loader2 className="animate-spin" />} Agregar
                            </Button>
                        )}
                    </div>
                )}
            </DialogBody>
            <DialogFooter className={creating ? undefined : 'justify-between'}>
                {creating ? (
                    <>
                        <Button variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button disabled={busy || !name.trim() || selected.length === 0} onClick={() => void create()}>
                            {busy && <Loader2 className="animate-spin" />} Crear grupo
                        </Button>
                    </>
                ) : (
                    <>
                        <Button variant={confirmLeave ? 'danger' : 'ghost'} disabled={busy} onClick={() => (confirmLeave ? void leave() : setConfirmLeave(true))}>
                            <LogOut /> {confirmLeave ? '¿Seguro? Salir' : 'Salir del grupo'}
                        </Button>
                        <Button variant="outline" onClick={onClose}>
                            Cerrar
                        </Button>
                    </>
                )}
            </DialogFooter>
        </>
    );
}
