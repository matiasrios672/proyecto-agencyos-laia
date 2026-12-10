import { Check, CheckCheck, Download, FileText, Pencil, Reply, SmilePlus, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Avatar } from '@/components/avatar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { MessageText } from './MessageText';
import { REACTIONS, type AttachmentDto, type MessageDto, type ReactionKey } from './types';

/** Cada persona tiene su color de nombre (de la paleta de marca), siempre el mismo. */
const NAME_TONES = ['text-navy', 'text-[#c2662b]', 'text-[#1f7f97]', 'text-[#6a3fb0]', 'text-[#1d7a4d]'];
const nameTone = (userId: number) => NAME_TONES[userId % NAME_TONES.length];

const time = (iso: string) => new Date(iso).toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' });
const size = (bytes: number) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

interface Props {
    message: MessageDto;
    me: number;
    /** Sigue a otro mensaje de la misma persona: sin avatar ni nombre. */
    grouped: boolean;
    /** Solo chats directos: ¿la otra persona ya lo vio? undefined = no corresponde mostrar tildes. */
    seen?: boolean;
    active: boolean;
    onToggleActions: () => void;
    onReply: () => void;
    onReact: (reaction: ReactionKey | null) => void;
    onEdit: () => void;
    onDelete: () => void;
    onOpenImage: (image: AttachmentDto) => void;
    onShowQuoted: (id: number) => void;
    onImageLoad: () => void;
    /** Reemplaza la burbuja mientras se edita. */
    editor?: ReactNode;
}

export function MessageItem({ message: m, me, grouped, seen, active, editor, ...on }: Props) {
    const mine = m.user.id === me;
    const [picking, setPicking] = useState(false);
    const myReaction = m.reactions.find((r) => r.users.some((u) => u.id === me))?.key ?? null;
    const react = (key: ReactionKey) => {
        setPicking(false);
        on.onReact(myReaction === key ? null : key);
    };

    return (
        <div className={cn('group flex items-end gap-2', mine && 'flex-row-reverse')}>
            {!mine && (grouped ? <span className="size-7 shrink-0" /> : <Avatar name={m.user.name} className="size-7 shrink-0 text-[10px]" />)}
            <div className={cn('flex min-w-0 max-w-[85%] flex-col sm:max-w-[75%]', mine ? 'items-end' : 'items-start')}>
                {editor ? (
                    editor
                ) : m.deleted ? (
                    <p className="rounded-2xl border border-dashed px-3 py-2 text-sm italic text-muted-foreground">Mensaje eliminado</p>
                ) : (
                    <div className="relative max-w-full" onMouseLeave={() => setPicking(false)}>
                        {/* Escritorio: aparecen al pasar el mouse o con el teclado; celular: al tocar el mensaje. */}
                        <div
                            className={cn(
                                'pointer-events-none absolute -top-5 z-10 flex rounded-full border bg-card p-0.5 text-foreground opacity-0 shadow-[var(--shadow-pop)] transition-opacity',
                                'focus-within:pointer-events-auto focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100',
                                active && 'pointer-events-auto opacity-100',
                                mine ? 'right-0' : 'left-0',
                            )}
                        >
                            {picking ? (
                                Object.entries(REACTIONS).map(([key, r]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-label={r.label}
                                        aria-pressed={myReaction === key}
                                        title={r.label}
                                        onClick={() => react(key as ReactionKey)}
                                        className={cn('grid size-7 place-items-center rounded-full text-base hover:bg-muted', myReaction === key && 'bg-accent')}
                                    >
                                        {r.emoji}
                                    </button>
                                ))
                            ) : (
                                <>
                                    <Action label="Reaccionar" onClick={() => setPicking(true)}>
                                        <SmilePlus className="size-3.5" />
                                    </Action>
                                    <Action label="Responder" onClick={on.onReply}>
                                        <Reply className="size-3.5" />
                                    </Action>
                                    {mine && (
                                        <>
                                            <Action label="Editar mensaje" onClick={on.onEdit}>
                                                <Pencil className="size-3.5" />
                                            </Action>
                                            <Action label="Eliminar mensaje" onClick={on.onDelete}>
                                                <Trash2 className="size-3.5" />
                                            </Action>
                                        </>
                                    )}
                                </>
                            )}
                        </div>

                        <div
                            onClick={on.onToggleActions}
                            className={cn('rounded-2xl px-3.5 pb-1.5 pt-2 text-sm shadow-xs', mine ? 'rounded-br-md bg-primary text-primary-foreground' : 'rounded-bl-md border bg-card')}
                        >
                            {!mine && !grouped && <span className={cn('mb-0.5 block text-xs font-semibold', nameTone(m.user.id))}>{m.user.name}</span>}

                            {m.reply_to && (
                                <button
                                    type="button"
                                    onClick={() => on.onShowQuoted(m.reply_to!.id)}
                                    className={cn('mb-1.5 block w-full rounded-lg border-l-4 px-2 py-1 text-left text-xs', mine ? 'border-white/60 bg-white/15' : 'border-sky bg-muted')}
                                >
                                    <span className="block font-semibold">{m.reply_to.author}</span>
                                    <span className={cn('line-clamp-2 break-words opacity-80', m.reply_to.deleted && 'italic')}>
                                        {m.reply_to.deleted ? 'Mensaje eliminado' : m.reply_to.preview}
                                    </span>
                                </button>
                            )}

                            {m.attachments.length > 0 && (
                                <div className="mb-1 flex flex-col gap-1.5">
                                    {m.attachments.map((a) =>
                                        a.is_image ? (
                                            <button key={a.id} type="button" onClick={() => on.onOpenImage(a)} aria-label={`Ver imagen ${a.name}`} className="block max-w-full overflow-hidden rounded-lg">
                                                <img
                                                    src={a.url}
                                                    alt={a.name}
                                                    width={a.width ?? undefined}
                                                    height={a.height ?? undefined}
                                                    loading="lazy"
                                                    onLoad={on.onImageLoad}
                                                    className="h-auto max-h-56 w-auto max-w-full object-contain"
                                                />
                                            </button>
                                        ) : (
                                            <a
                                                key={a.id}
                                                href={a.url}
                                                download={a.name}
                                                className={cn('flex min-w-0 items-center gap-2 rounded-lg px-2 py-1.5', mine ? 'bg-white/15 hover:bg-white/25' : 'bg-muted hover:bg-accent')}
                                            >
                                                <FileText className="size-5 shrink-0" />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-xs font-medium">{a.name}</span>
                                                    <span className="block text-[10px] opacity-70">{size(a.size)}</span>
                                                </span>
                                                <Download className="size-4 shrink-0" />
                                            </a>
                                        ),
                                    )}
                                </div>
                            )}

                            {m.body && (
                                <p className="whitespace-pre-wrap break-words [overflow-wrap:anywhere]">
                                    <MessageText body={m.body} mentions={m.mentions} mine={mine} />
                                </p>
                            )}
                            <span className={cn('mt-0.5 flex items-center justify-end gap-1 text-[10px] leading-none', mine ? 'text-primary-foreground/70' : 'text-muted-foreground')}>
                                {m.edited && 'editado · '}
                                {time(m.created_at)}
                                {mine && seen !== undefined && (seen ? <CheckCheck className="size-3.5 text-sky" aria-label="Visto" /> : <Check className="size-3.5" aria-label="Enviado" />)}
                            </span>
                        </div>
                    </div>
                )}

                {m.reactions.length > 0 && (
                    <ul className="mt-0.5 flex flex-wrap gap-1" aria-label="Reacciones">
                        {m.reactions.map((r) => (
                            <li key={r.key}>
                                <button
                                    type="button"
                                    onClick={() => react(r.key)}
                                    title={r.users.map((u) => u.name).join(', ')}
                                    aria-label={`${REACTIONS[r.key].label}: ${r.users.map((u) => u.name).join(', ')}`}
                                    aria-pressed={myReaction === r.key}
                                    className={cn('flex items-center gap-1 rounded-full border bg-card px-1.5 py-0.5 text-xs shadow-xs', myReaction === r.key && 'border-primary bg-accent')}
                                >
                                    <span>{REACTIONS[r.key].emoji}</span>
                                    {r.users.length > 1 && <span className="tabular-nums">{r.users.length}</span>}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}

function Action({ label, onClick, children }: { label: string; onClick: () => void; children: ReactNode }) {
    return (
        <Button variant="ghost" size="icon" className="size-7 rounded-full" aria-label={label} title={label} onClick={onClick}>
            {children}
        </Button>
    );
}
