import { Link, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, Download, Info, Loader2, MessageSquareText, RefreshCw, WifiOff, X } from 'lucide-react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useRealtimeStatus } from '@/lib/echo';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Composer } from './Composer';
import { ConversationAvatar } from './ConversationAvatar';
import { replies } from './drafts';
import { GroupDialog } from './GroupDialog';
import { MessageItem } from './MessageItem';
import type { AttachmentDto, ConversationDto, MessageDto } from './types';
import { apiError, useConversation } from './useMessaging';

interface Props {
    conversationId: number;
    /** Se llama cuando el servidor registró la lectura. */
    onRead?: () => void;
    /** En móvil, volver a la lista. */
    onBack?: () => void;
    /** Dentro de otra pantalla (p. ej. ficha del cliente): sin encabezado grande. */
    embedded?: boolean;
    /** Ventana acoplada: márgenes chicos y sin ayudas. */
    compact?: boolean;
    autoFocus?: boolean;
    /** Encabezado propio (ventanas acopladas). `openInfo` abre los integrantes del grupo. */
    header?: (conversation: ConversationDto | null, openInfo: () => void) => ReactNode;
    /** La conversación dejó de ser accesible (salió, lo sacaron o se borró). */
    onGone?: () => void;
    className?: string;
}

const dayKey = (iso: string) => new Date(iso).toDateString();

function dayLabel(iso: string): string {
    const d = new Date(iso);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);
    if (d.toDateString() === today.toDateString()) return 'Hoy';
    if (d.toDateString() === yesterday.toDateString()) return 'Ayer';
    return d.toLocaleDateString('es-AR', { weekday: 'long', day: 'numeric', month: 'long' });
}

function typingLabel(names: string[]) {
    const first = names.map((n) => n.split(' ')[0]);
    if (first.length === 1) return `${first[0]} está escribiendo…`;
    if (first.length === 2) return `${first[0]} y ${first[1]} están escribiendo…`;
    return 'Varias personas están escribiendo…';
}

export function ConversationView({ conversationId, onRead, onBack, embedded, compact, autoFocus, header, onGone, className }: Props) {
    const me = usePage<SharedProps>().props.auth!.user.id;
    const status = useRealtimeStatus();
    const c = useConversation(conversationId, onRead);
    const draftKey = `${me}:${conversationId}`;
    const [editing, setEditing] = useState<number | null>(null);
    const [actionsFor, setActionsFor] = useState<number | null>(null);
    const [replying, setReplying] = useState<MessageDto | null>(() => replies.get(draftKey) ?? null);
    const [deleting, setDeleting] = useState<MessageDto | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const [image, setImage] = useState<AttachmentDto | null>(null);
    const [info, setInfo] = useState(false);
    const [newBelow, setNewBelow] = useState(false);
    const scroller = useRef<HTMLDivElement>(null);
    const stickToBottom = useRef(true);
    const prevCount = useRef(0);
    const prevFirstId = useRef<number | null>(null);
    const prevHeight = useRef(0);

    const scrollToBottom = useCallback((smooth = false) => {
        const el = scroller.current;
        if (el) el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
        setNewBelow(false);
    }, []);

    // Posición del scroll: al cargar → abajo; mensaje nuevo → abajo si ya estaba abajo (si no, aviso); anteriores → sin saltos.
    useLayoutEffect(() => {
        const el = scroller.current;
        if (!el || c.loading) return;
        const firstId = c.messages[0]?.id ?? null;
        const prepended = prevFirstId.current !== null && firstId !== null && firstId < prevFirstId.current;

        if (prepended) {
            el.scrollTop += el.scrollHeight - prevHeight.current;
        } else if (prevCount.current === 0) {
            scrollToBottom();
        } else if (c.messages.length > prevCount.current) {
            const last = c.messages[c.messages.length - 1];
            if (stickToBottom.current || last.user.id === me) scrollToBottom(true);
            else setNewBelow(true);
        }
        prevCount.current = c.messages.length;
        prevFirstId.current = firstId;
        prevHeight.current = el.scrollHeight;
    }, [c.messages, c.loading, me, scrollToBottom]);

    useEffect(() => {
        prevCount.current = 0;
        prevFirstId.current = null;
        stickToBottom.current = true;
        setEditing(null);
        setReplying(replies.get(draftKey) ?? null);
        setNewBelow(false);
    }, [conversationId, draftKey]);

    const reply = (message: MessageDto | null) => {
        if (message) replies.set(draftKey, message);
        else replies.delete(draftKey);
        setReplying(message);
    };

    // Marcar como leído cuando el último mensaje es de otra persona y la pestaña está a la vista.
    const lastMessage = c.messages[c.messages.length - 1];
    useEffect(() => {
        if (!c.loading && c.conversation && (c.conversation.unread > 0 || (lastMessage && lastMessage.user.id !== me))) c.markRead();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [c.loading, lastMessage?.id, c.conversation?.unread]);

    const { markRead } = c;
    useEffect(() => {
        const onVisible = () => document.visibilityState === 'visible' && markRead();
        document.addEventListener('visibilitychange', onVisible);
        return () => document.removeEventListener('visibilitychange', onVisible);
    }, [markRead]);

    const onGoneRef = useRef(onGone);
    onGoneRef.current = onGone;
    useEffect(() => {
        if (c.gone) onGoneRef.current?.();
    }, [c.gone]);

    const onScroll = () => {
        const el = scroller.current;
        if (!el) return;
        stickToBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 120;
        if (stickToBottom.current) setNewBelow(false);
    };

    const showQuoted = (id: number) => {
        const el = scroller.current?.querySelector<HTMLElement>(`[data-message="${id}"]`);
        if (!el) return;
        el.scrollIntoView({ block: 'center', behavior: 'smooth' });
        el.animate([{ background: 'var(--accent)' }, { background: 'transparent' }], { duration: 1600 });
    };

    const confirmDelete = async () => {
        if (!deleting) return;
        try {
            await c.remove(deleting.id);
            if (replying?.id === deleting.id) reply(null);
            setDeleting(null);
            setDeleteError(null);
        } catch (e) {
            setDeleteError(apiError(e, 'No se pudo eliminar el mensaje.'));
        }
    };

    const conversation = c.conversation;
    const openInfo = () => setInfo(true);
    const placeholder =
        conversation?.type === 'thread'
            ? 'Escribí una nota para el equipo del cliente…'
            : conversation?.type === 'group'
              ? 'Escribí en el grupo…'
              : `Escribile a ${conversation?.other?.name ?? 'tu compañero'}…`;

    return (
        <section className={cn('flex min-h-0 flex-col', className)} aria-label={conversation ? `Conversación: ${conversation.title}` : 'Conversación'}>
            {header?.(conversation, openInfo)}
            {!header && !embedded && (
                <header className="flex items-center gap-3 border-b px-4 py-3">
                    {onBack && (
                        <Button variant="ghost" size="icon" className="-ml-2 lg:hidden" aria-label="Volver a la lista" onClick={onBack}>
                            <ArrowLeft />
                        </Button>
                    )}
                    {conversation && (
                        <>
                            <ConversationAvatar type={conversation.type} title={conversation.title} className="size-9" />
                            <div className="min-w-0 flex-1">
                                <h2 className="truncate font-display text-sm font-bold">{conversation.title}</h2>
                                <p className="truncate text-xs text-muted-foreground">
                                    {conversation.type === 'thread' ? (
                                        <>
                                            Visible para el equipo de este cliente ·{' '}
                                            <Link className="text-primary hover:underline" href={conversation.subject?.url ?? '#'}>
                                                Ver ficha
                                            </Link>
                                        </>
                                    ) : conversation.type === 'group' ? (
                                        (conversation.members ?? []).map((m) => m.name.split(' ')[0]).join(', ')
                                    ) : (
                                        (conversation.other?.job_title ?? 'Chat directo')
                                    )}
                                </p>
                            </div>
                            {conversation.type === 'group' && (
                                <Button variant="ghost" size="icon" aria-label="Integrantes del grupo" title="Integrantes del grupo" onClick={openInfo}>
                                    <Info />
                                </Button>
                            )}
                        </>
                    )}
                </header>
            )}

            {status === 'unavailable' && (
                <p role="status" className="flex items-center gap-2 border-b bg-warning/10 px-4 py-1.5 text-xs text-warning">
                    <WifiOff className="size-3.5 shrink-0" /> Sin conexión en tiempo real: los mensajes nuevos se actualizan cada 10 segundos.
                </p>
            )}

            <div className="relative min-h-0 flex-1">
                <div
                    ref={scroller}
                    onScroll={onScroll}
                    role="log"
                    aria-live="polite"
                    aria-relevant="additions"
                    aria-label="Mensajes"
                    className={cn('h-full overflow-y-auto overflow-x-hidden bg-muted/50 py-4', compact ? 'px-2.5' : 'px-4')}
                >
                    {c.loading && (
                        <div className="flex flex-col gap-4" aria-busy="true" aria-label="Cargando mensajes">
                            {[0, 1, 2].map((i) => (
                                <div key={i} className={cn('h-12 animate-pulse rounded-2xl bg-muted', i % 2 ? 'ml-auto w-2/5' : 'w-3/5')} />
                            ))}
                        </div>
                    )}

                    {c.error && (
                        <div role="alert" className="flex flex-col items-center gap-3 py-10 text-center">
                            <p className="text-sm text-danger">{c.error}</p>
                            <Button variant="outline" size="sm" onClick={() => void c.reload()}>
                                <RefreshCw /> Reintentar
                            </Button>
                        </div>
                    )}

                    {!c.loading && !c.error && (
                        <>
                            {c.hasMore && (
                                <div className="mb-3 text-center">
                                    <Button variant="ghost" size="sm" disabled={c.loadingOlder} onClick={() => void c.loadOlder()}>
                                        {c.loadingOlder && <Loader2 className="animate-spin" />} Cargar mensajes anteriores
                                    </Button>
                                </div>
                            )}

                            {c.messages.length === 0 && (
                                <div className="flex flex-col items-center gap-2 py-12 text-center">
                                    <span className="grid size-11 place-items-center rounded-full bg-muted text-muted-foreground">
                                        <MessageSquareText className="size-5" />
                                    </span>
                                    <p className="text-sm font-medium">Todavía no hay mensajes</p>
                                    <p className="text-sm text-muted-foreground">Escribí el primero. Con @ podés mencionar a alguien del equipo.</p>
                                </div>
                            )}

                            <ul className="flex flex-col gap-1">
                                {c.messages.map((m, i) => {
                                    const prev = c.messages[i - 1];
                                    const newDay = !prev || dayKey(prev.created_at) !== dayKey(m.created_at);
                                    const grouped = !newDay && prev?.user.id === m.user.id && !prev.deleted;
                                    return (
                                        <li key={m.id} data-message={m.id} className={cn('rounded-xl', grouped ? 'mt-0' : 'mt-3', m.reactions.length > 0 && 'mb-1')}>
                                            {newDay && (
                                                <p className="my-4 flex justify-center">
                                                    <span className="rounded-full bg-card px-3 py-1 text-xs font-medium capitalize text-muted-foreground shadow-xs ring-1 ring-border">{dayLabel(m.created_at)}</span>
                                                </p>
                                            )}
                                            <MessageItem
                                                message={m}
                                                me={me}
                                                grouped={grouped}
                                                seen={conversation?.type === 'direct' ? (conversation.other?.read_id ?? 0) >= m.id : undefined}
                                                active={actionsFor === m.id}
                                                onToggleActions={() => setActionsFor((cur) => (cur === m.id ? null : m.id))}
                                                onReply={() => reply(m)}
                                                onReact={(r) => {
                                                    setActionsFor(null);
                                                    setActionError(null);
                                                    void c.react(m.id, r).catch((e) => setActionError(apiError(e, 'No se pudo reaccionar.')));
                                                }}
                                                onEdit={() => setEditing(m.id)}
                                                onDelete={() => {
                                                    setDeleteError(null);
                                                    setDeleting(m);
                                                }}
                                                onOpenImage={setImage}
                                                onShowQuoted={showQuoted}
                                                onImageLoad={() => stickToBottom.current && scrollToBottom()}
                                                editor={
                                                    editing === m.id && m.body !== null ? (
                                                        <div className={cn('rounded-xl border bg-card p-3', compact ? 'w-64' : 'w-[min(32rem,70vw)]')}>
                                                            <Composer
                                                                mentionables={c.mentionables}
                                                                initialValue={m.body}
                                                                initialMentions={m.mentions}
                                                                allowEmpty={m.attachments.length > 0}
                                                                compact={compact}
                                                                autoFocus
                                                                submitLabel="Guardar"
                                                                onCancel={() => setEditing(null)}
                                                                onSubmit={async (body, mentions) => {
                                                                    await c.edit(m.id, body, mentions);
                                                                    setEditing(null);
                                                                }}
                                                            />
                                                        </div>
                                                    ) : undefined
                                                }
                                            />
                                        </li>
                                    );
                                })}
                            </ul>
                        </>
                    )}
                </div>

                {newBelow && (
                    <Button size="sm" className="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full shadow-lg" onClick={() => scrollToBottom(true)}>
                        <ArrowDown /> Mensajes nuevos
                    </Button>
                )}
            </div>

            <div className={cn('border-t', compact ? 'p-2' : 'p-3')}>
                <p aria-live="polite" className={cn('truncate px-3 text-xs italic text-muted-foreground', c.typers.length > 0 && 'mb-1')}>
                    {c.typers.length > 0 && typingLabel(c.typers)}
                </p>
                {actionError && (
                    <p role="alert" className="mb-1 px-3 text-xs text-danger">
                        {actionError}
                    </p>
                )}
                {replying && (
                    <div className="mb-2 flex items-start gap-2 rounded-lg border-l-4 border-sky bg-muted px-2 py-1.5 text-xs">
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">Respondiendo a {replying.user.id === me ? 'tu mensaje' : replying.user.name}</p>
                            <p className="truncate text-muted-foreground">{replying.body || (replying.attachments[0]?.is_image ? 'Foto' : replying.attachments[0]?.name)}</p>
                        </div>
                        <button type="button" className="rounded p-1 hover:bg-card" aria-label="Cancelar respuesta" onClick={() => reply(null)}>
                            <X className="size-3.5" />
                        </button>
                    </div>
                )}
                {conversation && (
                    <Composer
                        key={conversationId}
                        draftKey={draftKey}
                        mentionables={c.mentionables}
                        attachments
                        compact={compact}
                        autoFocus={autoFocus}
                        focusKey={replying?.id}
                        onTyping={c.notifyTyping}
                        onSubmit={async (body, mentions, files) => {
                            await c.send(body, mentions, files, replying?.id ?? null);
                            reply(null);
                        }}
                        placeholder={placeholder}
                        disabled={conversation.other?.active === false}
                    />
                )}
                {!conversation && !c.error && <div className="h-10" />}
            </div>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="¿Eliminar este mensaje?"
                description={deleteError ?? 'Va a verse como “Mensaje eliminado” para todos, y sus archivos se borran. No se puede deshacer.'}
                confirmLabel="Eliminar"
                destructive
                onConfirm={() => void confirmDelete()}
            />

            <Dialog open={image !== null} onOpenChange={(o) => !o && setImage(null)}>
                <DialogContent className="max-w-3xl" aria-describedby={undefined}>
                    <DialogHeader>
                        <DialogTitle className="truncate">{image?.name}</DialogTitle>
                    </DialogHeader>
                    <DialogBody className="items-center">
                        {image && (
                            <>
                                <img src={image.url} alt={image.name} className="max-h-[65dvh] max-w-full object-contain" />
                                <a href={`${image.url}?descargar=1`} download={image.name} className="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline">
                                    <Download className="size-4" /> Descargar
                                </a>
                            </>
                        )}
                    </DialogBody>
                </DialogContent>
            </Dialog>

            {conversation?.type === 'group' && (
                <GroupDialog open={info} group={conversation} onClose={() => setInfo(false)} onChanged={() => void c.sync()} onLeft={() => onGone?.()} />
            )}
        </section>
    );
}
