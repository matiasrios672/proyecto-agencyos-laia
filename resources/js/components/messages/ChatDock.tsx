import { Link, router, usePage } from '@inertiajs/react';
import { Info, Maximize2, Minus, X } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent, type RefObject } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { ConversationAvatar } from './ConversationAvatar';
import { ConversationView } from './ConversationView';
import { closeChat, consumeFocus, maxWindows, minimizeAll, MOBILE_QUERY, renameChat, setMinimized, useDockWindows, useMediaQuery, WIDE_QUERY, type DockWindow } from './dock';
import { useConversations, useInboxSync } from './useMessaging';

/** Medidas en px del dock de escritorio (la raíz usa 14 px por rem). */
const SIDEBAR = 224;
const WINDOW = 320;
const GAP = 12;

/**
 * La tarjeta «Terminá de configurar este dispositivo» también vive abajo a la derecha. Se la observa (es hermana
 * del dock) para que las ventanas se corran y no se tapen.
 */
function usePromptSize(ref: RefObject<HTMLElement | null>) {
    const [size, setSize] = useState<{ width: number; height: number } | null>(null);

    useEffect(() => {
        const parent = ref.current?.parentElement;
        if (!parent) return;
        let observed: HTMLElement | null = null;
        const measure = () => setSize(observed ? { width: observed.offsetWidth, height: observed.offsetHeight } : null);
        const resize = new ResizeObserver(measure);
        const find = () => {
            const el = parent.querySelector<HTMLElement>(':scope > section[aria-label="Activar notificaciones y ubicación"]');
            if (el === observed) return;
            resize.disconnect();
            observed = el;
            if (el) resize.observe(el);
            measure();
        };
        const mutations = new MutationObserver(find);
        mutations.observe(parent, { childList: true });
        find();
        return () => {
            mutations.disconnect();
            resize.disconnect();
        };
    }, [ref]);

    return size;
}

/** Ventanas de chat acopladas abajo a la derecha (en el celular, una hoja). Se monta una sola vez en AppShell. */
export function ChatDock() {
    const { auth } = usePage<SharedProps>().props;
    const user = auth!.user;
    const allowed = user.is_sysadmin || auth!.permissions.includes('messages.use');
    useInboxSync(allowed);

    const page = usePage();
    const windows = useDockWindows(user.id);
    const { conversations } = useConversations();
    const mobile = useMediaQuery(MOBILE_QUERY);
    useMediaQuery(WIDE_QUERY); // vuelve a calcular el máximo al cambiar el ancho
    const ref = useRef<HTMLDivElement>(null);
    const prompt = usePromptSize(ref);
    const [viewport, setViewport] = useState(() => window.innerWidth);

    useEffect(() => {
        const onResize = () => setViewport(window.innerWidth);
        window.addEventListener('resize', onResize);
        return () => window.removeEventListener('resize', onResize);
    }, []);

    // En el celular la hoja tapa la pantalla: al ir a otra sección se minimiza.
    const path = page.url.split('?')[0];
    const lastPath = useRef(path);
    useEffect(() => {
        if (lastPath.current !== path && window.matchMedia(MOBILE_QUERY).matches) minimizeAll();
        lastPath.current = path;
    }, [path]);

    // El título se mantiene al día con la bandeja (también para las ventanas minimizadas).
    useEffect(() => {
        windows.forEach((w) => {
            const c = conversations.find((x) => x.id === w.id);
            if (c) renameChat(w.id, c.title);
        });
    }, [conversations, windows]);

    // En /mensajes ya está la conversación a pantalla completa: el dock se esconde (y se conserva).
    const hidden = !allowed || page.component === 'Messages/Index';
    const unreadOf = (id: number) => conversations.find((c) => c.id === id)?.unread ?? 0;

    const recent = [...windows].sort((a, b) => b.focusedAt - a.focusedAt);
    const sheet = mobile ? recent.find((w) => !w.minimized) : undefined;
    const shown = mobile ? windows : windows.filter((w) => recent.slice(0, maxWindows()).includes(w));
    const bubbles = mobile ? windows.filter((w) => w !== sheet) : [];

    // Escritorio: a la izquierda de la tarjeta de permisos si entra; si no, arriba de ella.
    const needed = shown.reduce((sum, w) => sum + (w.minimized ? 224 : WINDOW) + GAP, 0);
    const beside = prompt !== null && viewport - SIDEBAR >= prompt.width + 40 + needed;
    const style = mobile ? undefined : { right: beside ? prompt!.width + 28 : 16, bottom: prompt && !beside ? prompt.height + 28 : 0 };

    return (
        <div ref={ref}>
            {!hidden && !mobile && shown.length > 0 && (
                <div className="pointer-events-none fixed z-30 flex flex-row-reverse items-end gap-3" style={style}>
                    {[...shown].reverse().map((w) =>
                        w.minimized ? (
                            <div key={w.id} className="pointer-events-auto flex w-56 items-center gap-2 rounded-t-xl border border-b-0 bg-card py-1.5 pl-2 pr-1 shadow-[var(--shadow-pop)]">
                                <button type="button" className="flex min-w-0 flex-1 items-center gap-2 text-left" aria-label={`Abrir chat: ${w.title}`} onClick={() => setMinimized(w.id, false)}>
                                    <ConversationAvatar type={w.type} title={w.title} className="size-7 text-[10px]" />
                                    <span className="truncate text-sm font-semibold">{w.title}</span>
                                    <Badge count={unreadOf(w.id)} />
                                </button>
                                <Button variant="ghost" size="icon" className="size-7" aria-label={`Cerrar chat: ${w.title}`} onClick={() => closeChat(w.id)}>
                                    <X />
                                </Button>
                            </div>
                        ) : (
                            <ChatWindow key={w.id} win={w} className="pointer-events-auto h-[30rem] w-80 rounded-t-xl border border-b-0" maxHeight={`calc(100dvh - 5rem - ${style!.bottom}px)`} />
                        ),
                    )}
                </div>
            )}

            {!hidden && mobile && sheet && (
                <div className="fixed inset-0 z-[45]">
                    <div className="absolute inset-0 bg-black/40" onClick={() => setMinimized(sheet.id, true)} />
                    <ChatWindow key={sheet.id} win={sheet} className="absolute inset-x-0 bottom-0 h-[85dvh] rounded-t-3xl pb-[env(safe-area-inset-bottom)]" />
                </div>
            )}

            {!hidden && mobile && !sheet && bubbles.length > 0 && (
                <div className="fixed right-3 z-30 flex flex-col items-end gap-2" style={{ bottom: `calc(4.75rem + env(safe-area-inset-bottom) + ${prompt ? prompt.height + 8 : 0}px)` }}>
                    {bubbles.map((w) => (
                        <div key={w.id} className="relative">
                            <button type="button" className="rounded-full bg-card p-1 shadow-[var(--shadow-pop)] ring-1 ring-border" aria-label={`Abrir chat: ${w.title}`} onClick={() => setMinimized(w.id, false)}>
                                <ConversationAvatar type={w.type} title={w.title} className="size-11" />
                            </button>
                            <span className="pointer-events-none absolute -left-1 -top-1">
                                <Badge count={unreadOf(w.id)} />
                            </span>
                            <button type="button" className="absolute -right-1 -top-1 grid size-5 place-items-center rounded-full border bg-card" aria-label={`Cerrar chat: ${w.title}`} onClick={() => closeChat(w.id)}>
                                <X className="size-3" />
                            </button>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

function Badge({ count }: { count: number }) {
    if (count === 0) return null;

    return (
        <span className="grid min-w-5 shrink-0 place-items-center rounded-full bg-peach px-1.5 text-[11px] font-bold leading-5 text-navy" aria-label={`${count} sin leer`}>
            {count > 9 ? '9+' : count}
        </span>
    );
}

function ChatWindow({ win, className, maxHeight }: { win: DockWindow; className: string; maxHeight?: string }) {
    // En el celular no se enfoca solo: el teclado taparía la conversación.
    const [autoFocus] = useState(() => consumeFocus(win.id) && !window.matchMedia(MOBILE_QUERY).matches);
    const onKeyDown = (e: KeyboardEvent) => {
        // Escape minimiza (salvo que lo haya usado otra cosa: menciones, edición o un diálogo).
        if (e.key === 'Escape' && !e.defaultPrevented && e.currentTarget.contains(e.target as Node)) setMinimized(win.id, true);
    };

    return (
        <div role="dialog" aria-label={`Chat: ${win.title}`} onKeyDown={onKeyDown} className={cn('flex flex-col overflow-hidden bg-card shadow-[var(--shadow-pop)]', className)} style={{ maxHeight }}>
            <ConversationView
                conversationId={win.id}
                embedded
                compact
                autoFocus={autoFocus}
                className="min-h-0 flex-1"
                onGone={() => closeChat(win.id)}
                header={(conversation, openInfo) => {
                    const title = conversation?.title ?? win.title;
                    return (
                        <header className="flex items-center gap-2 border-b py-1.5 pl-3 pr-1.5">
                            <ConversationAvatar type={win.type} title={title} className="size-8 text-[11px]" />
                            <div className="min-w-0 flex-1">
                                <h2 className="truncate font-display text-sm font-bold">{title}</h2>
                                {conversation?.type === 'thread' && (
                                    <Link href={conversation.subject?.url ?? '#'} className="text-xs text-primary hover:underline">
                                        Ver ficha
                                    </Link>
                                )}
                            </div>
                            {conversation?.type === 'group' && (
                                <Button variant="ghost" size="icon" className="size-7" aria-label="Integrantes del grupo" title="Integrantes del grupo" onClick={openInfo}>
                                    <Info />
                                </Button>
                            )}
                            <Button variant="ghost" size="icon" className="size-7" aria-label="Abrir en Mensajes" title="Abrir en Mensajes" onClick={() => router.visit(`/mensajes?c=${win.id}`)}>
                                <Maximize2 />
                            </Button>
                            <Button variant="ghost" size="icon" className="size-7" aria-label="Minimizar" title="Minimizar" onClick={() => setMinimized(win.id, true)}>
                                <Minus />
                            </Button>
                            <Button variant="ghost" size="icon" className="size-7" aria-label="Cerrar chat" title="Cerrar" onClick={() => closeChat(win.id)}>
                                <X />
                            </Button>
                        </header>
                    );
                }}
            />
        </div>
    );
}
