import { playChime } from '@/lib/sound';
import { usePage } from '@inertiajs/react';
import axios, { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { useEchoChannel, useRealtimeStatus } from '@/lib/echo';
import type { SharedProps } from '@/types';
import type { ChatUser, ConversationDto, MessageDto, ReactionDto, ReactionKey } from './types';

const API = '/mensajes/api';

/** Mensaje de error legible para mostrar al usuario a partir de una respuesta de la API. */
export function apiError(e: unknown, fallback = 'Algo salió mal. Probá de nuevo.'): string {
    if (!isAxiosError(e)) return fallback;
    if (e.response?.status === 429) return 'Estás enviando muy rápido. Esperá un momento y probá de nuevo.';
    if (e.response?.status === 403) return 'Ya no tenés acceso a esta conversación.';
    if (e.response?.status === 404) return 'Esto ya no existe.';
    if (e.response?.status === 413) return 'Los archivos son demasiado grandes.';
    const errors = e.response?.data?.errors as Record<string, string[]> | undefined;
    return errors ? (Object.values(errors)[0]?.[0] ?? fallback) : (e.response?.data?.message ?? fallback);
}

function upsert(list: MessageDto[], message: MessageDto): MessageDto[] {
    const i = list.findIndex((m) => m.id === message.id);
    if (i >= 0) {
        const next = [...list];
        next[i] = message;
        return next;
    }
    return [...list, message].sort((a, b) => a.id - b.id);
}

/* ─────────────────────────── Bandeja ─────────────────────────── */

/**
 * Lista de conversaciones con no leídos, compartida por la barra superior, la página y las ventanas acopladas
 * (una sola consulta y un solo sonido). `useInboxSync` la mantiene al día y se monta una única vez.
 */
interface InboxState {
    userId: number | null;
    conversations: ConversationDto[];
    loading: boolean;
    error: string | null;
}

const NO_INBOX: InboxState = { userId: null, conversations: [], loading: true, error: null };
let inbox = NO_INBOX;
let lastUnread: number | null = null;
let fetching: Promise<void> | null = null;
let again = false;
const inboxListeners = new Set<() => void>();

function setInbox(next: Partial<InboxState>) {
    inbox = { ...inbox, ...next };
    inboxListeners.forEach((l) => l());
}

export function refreshInbox(): Promise<void> {
    if (fetching) {
        again = true;
        return fetching;
    }
    const userId = inbox.userId;
    fetching = (async () => {
        do {
            again = false;
            try {
                const { data } = await axios.get<{ conversations: ConversationDto[] }>(`${API}/conversaciones`);
                if (inbox.userId !== userId) return;
                // Suena cuando llegan mensajes nuevos (la primera carga solo toma la foto inicial).
                const total = data.conversations.reduce((sum, c) => sum + c.unread, 0);
                if (lastUnread !== null && total > lastUnread) playChime();
                lastUnread = total;
                setInbox({ conversations: data.conversations, error: null, loading: false });
            } catch (e) {
                setInbox({ error: apiError(e, 'No se pudieron cargar las conversaciones.'), loading: false });
            }
        } while (again);
    })().finally(() => (fetching = null));

    return fetching;
}

export function useConversations() {
    const state = useSyncExternalStore(
        (cb) => {
            inboxListeners.add(cb);
            return () => void inboxListeners.delete(cb);
        },
        () => inbox,
        () => NO_INBOX,
    );
    const unread = state.conversations.reduce((sum, c) => sum + c.unread, 0);

    return { ...state, unread, refresh: refreshInbox };
}

/** Tiempo real (pista `inbox.updated`) y, como respaldo, consulta periódica: 30 s sin WebSocket, 2 min con él. */
export function useInboxSync(enabled: boolean) {
    const me = usePage<SharedProps>().props.auth!.user.id;
    const status = useRealtimeStatus();
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => {
        if (!enabled) return;
        if (inbox.userId !== me) {
            lastUnread = null;
            inbox = { ...NO_INBOX, userId: me };
        }
        void refreshInbox();
    }, [enabled, me]);

    // Varias pistas seguidas (ráfaga de mensajes) se agrupan en una sola consulta.
    const soon = () => {
        clearTimeout(timer.current);
        timer.current = setTimeout(() => void refreshInbox(), 250);
    };
    useEchoChannel(enabled ? `App.Models.User.${me}` : null, { '.inbox.updated': soon, '.conversation.changed': soon });

    useEffect(() => {
        if (!enabled) return;
        const every = status === 'connected' ? 120_000 : 30_000;
        const interval = setInterval(() => document.visibilityState === 'visible' && void refreshInbox(), every);
        const onFocus = () => void refreshInbox();
        window.addEventListener('focus', onFocus);
        return () => {
            clearInterval(interval);
            window.removeEventListener('focus', onFocus);
            clearTimeout(timer.current);
        };
    }, [enabled, status]);
}

/* ─────────────────────────── Conversación ─────────────────────────── */

interface ConversationState {
    loading: boolean;
    error: string | null;
    /** La conversación dejó de ser accesible (me sacaron, salí o ya no existe). */
    gone: boolean;
    conversation: ConversationDto | null;
    messages: MessageDto[];
    hasMore: boolean;
    mentionables: ChatUser[];
}

const EMPTY: ConversationState = { loading: true, error: null, gone: false, conversation: null, messages: [], hasMore: false, mentionables: [] };

interface ShowResponse {
    conversation: ConversationDto;
    messages: MessageDto[];
    has_more: boolean;
    mentionables: ChatUser[];
}

const isGone = (e: unknown) => isAxiosError(e) && (e.response?.status === 403 || e.response?.status === 404);

const asDeleted = (m: MessageDto, id: number): MessageDto => {
    if (m.id === id) return { ...m, body: null, deleted: true, mentions: [], edited: false, reply_to: null, reactions: [], attachments: [] };
    // Las citas de ese mensaje tampoco conservan su contenido.
    return m.reply_to?.id === id ? { ...m, reply_to: { ...m.reply_to, preview: null, deleted: true } } : m;
};

const applyUpdate = (list: MessageDto[], message: MessageDto) =>
    upsert(list, message).map((m) =>
        m.reply_to?.id === message.id && message.body ? { ...m, reply_to: { ...m.reply_to, preview: message.body.replace(/\s+/g, ' ').slice(0, 90) } } : m,
    );

/**
 * Mensajes de una conversación con tiempo real (su canal privado).
 * Sin WebSocket, consulta los últimos mensajes cada 10 s mientras la pestaña está visible.
 */
export function useConversation(id: number | null, onRead?: () => void) {
    const me = usePage<SharedProps>().props.auth!.user.id;
    const status = useRealtimeStatus();
    const [state, setState] = useState<ConversationState>(EMPTY);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [typers, setTypers] = useState<Record<number, string>>({});
    const typerTimers = useRef(new Map<number, ReturnType<typeof setTimeout>>());
    const lastTyping = useRef(0);
    const readTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
    const onReadRef = useRef(onRead);
    onReadRef.current = onRead;

    const gone = useCallback((e: unknown) => setState({ ...EMPTY, loading: false, gone: true, error: apiError(e, 'No se pudo cargar la conversación.') }), []);

    const load = useCallback(async () => {
        if (id === null) return;
        setState((s) => ({ ...s, loading: true, error: null }));
        try {
            const { data } = await axios.get<ShowResponse>(`${API}/conversaciones/${id}`);
            setState({ loading: false, error: null, gone: false, conversation: data.conversation, messages: data.messages, hasMore: data.has_more, mentionables: data.mentionables });
        } catch (e) {
            if (isGone(e)) gone(e);
            else setState({ ...EMPTY, loading: false, error: apiError(e, 'No se pudo cargar la conversación.') });
        }
    }, [id, gone]);

    /** Vuelve a pedir lo último sin parpadeo (respaldo, cambios del grupo, mensajes perdidos). */
    const sync = useCallback(async () => {
        if (id === null) return;
        try {
            const { data } = await axios.get<ShowResponse>(`${API}/conversaciones/${id}`);
            setState((s) => (s.conversation ? { ...s, conversation: data.conversation, mentionables: data.mentionables, messages: data.messages.reduce(upsert, s.messages) } : s));
        } catch (e) {
            if (isGone(e)) gone(e);
            /* otro error: se reintenta en el próximo ciclo */
        }
    }, [id, gone]);

    useEffect(() => {
        setState(EMPTY);
        setTypers({});
        void load();
    }, [load]);

    const stopTyping = useCallback((userId: number) => {
        clearTimeout(typerTimers.current.get(userId));
        typerTimers.current.delete(userId);
        setTypers((t) => {
            if (!(userId in t)) return t;
            const next = { ...t };
            delete next[userId];
            return next;
        });
    }, []);

    useEffect(() => {
        const timers = typerTimers.current;
        return () => {
            timers.forEach(clearTimeout);
            clearTimeout(readTimer.current);
        };
    }, []);

    const channel = state.conversation?.channel ?? null;

    useEchoChannel(channel, {
        '.message.sent': (d) => {
            const { message } = d as { message: MessageDto };
            stopTyping(message.user.id);
            setState((s) => ({ ...s, messages: upsert(s.messages, message) }));
        },
        '.message.updated': (d) => setState((s) => ({ ...s, messages: applyUpdate(s.messages, (d as { message: MessageDto }).message) })),
        '.message.deleted': (d) => setState((s) => ({ ...s, messages: s.messages.map((m) => asDeleted(m, (d as { id: number }).id)) })),
        '.message.reacted': (d) => {
            const { id: messageId, reactions } = d as { id: number; reactions: ReactionDto[] };
            setState((s) => ({ ...s, messages: s.messages.map((m) => (m.id === messageId ? { ...m, reactions } : m)) }));
        },
        '.typing': (d) => {
            const { user } = d as { user: { id: number; name: string } };
            if (user.id === me) return;
            clearTimeout(typerTimers.current.get(user.id));
            typerTimers.current.set(user.id, setTimeout(() => stopTyping(user.id), 5000));
            setTypers((t) => ({ ...t, [user.id]: user.name }));
        },
    });

    useEchoChannel(id !== null ? `App.Models.User.${me}` : null, {
        '.conversation.changed': (d) => {
            if ((d as { conversation_id: number }).conversation_id === id) void sync();
        },
    });

    // Lo que haya llegado entre la carga y la suscripción (o entre dos canales) se recupera una vez.
    useEffect(() => {
        if (!channel || status !== 'connected') return;
        const t = setTimeout(() => void sync(), 1000);
        return () => clearTimeout(t);
    }, [channel, status, sync]);

    // Respaldo sin tiempo real: se traen los últimos mensajes cada 10 s (solo con la pestaña visible).
    useEffect(() => {
        if (id === null || status === 'connected' || state.gone) return;
        const interval = setInterval(() => document.visibilityState === 'visible' && void sync(), 10_000);
        return () => clearInterval(interval);
    }, [id, status, state.gone, sync]);

    const loadOlder = useCallback(async () => {
        if (id === null || loadingOlder || !state.hasMore || state.messages.length === 0) return;
        setLoadingOlder(true);
        try {
            const { data } = await axios.get<ShowResponse>(`${API}/conversaciones/${id}`, { params: { before: state.messages[0].id } });
            setState((s) => ({ ...s, messages: data.messages.reduce(upsert, s.messages), hasMore: data.has_more }));
        } finally {
            setLoadingOlder(false);
        }
    }, [id, loadingOlder, state.hasMore, state.messages]);

    const send = useCallback(
        async (body: string, mentions: number[], files: File[] = [], replyTo: number | null = null) => {
            let payload: FormData | object = { body, mentions, reply_to_id: replyTo };
            if (files.length > 0) {
                const form = new FormData();
                form.append('body', body);
                mentions.forEach((m) => form.append('mentions[]', String(m)));
                if (replyTo !== null) form.append('reply_to_id', String(replyTo));
                files.forEach((f) => form.append('attachments[]', f));
                payload = form;
            }
            const { data } = await axios.post<{ message: MessageDto }>(`${API}/conversaciones/${id}/mensajes`, payload);
            lastTyping.current = 0;
            setState((s) => ({ ...s, messages: upsert(s.messages, data.message) }));
            void refreshInbox();
        },
        [id],
    );

    const edit = useCallback(async (messageId: number, body: string, mentions: number[]) => {
        const { data } = await axios.put<{ message: MessageDto }>(`${API}/mensajes/${messageId}`, { body, mentions });
        setState((s) => ({ ...s, messages: applyUpdate(s.messages, data.message) }));
    }, []);

    const remove = useCallback(async (messageId: number) => {
        await axios.delete(`${API}/mensajes/${messageId}`);
        setState((s) => ({ ...s, messages: s.messages.map((m) => asDeleted(m, messageId)) }));
        void refreshInbox();
    }, []);

    const react = useCallback(async (messageId: number, reaction: ReactionKey | null) => {
        const { data } = await axios.put<{ reactions: ReactionDto[] }>(`${API}/mensajes/${messageId}/reaccion`, { reaction });
        setState((s) => ({ ...s, messages: s.messages.map((m) => (m.id === messageId ? { ...m, reactions: data.reactions } : m)) }));
    }, []);

    /** Avisa que se está escribiendo (como mucho cada 3 s). Sin tiempo real no se manda nada. */
    const notifyTyping = useCallback(() => {
        if (id === null || status !== 'connected' || Date.now() - lastTyping.current < 3000) return;
        lastTyping.current = Date.now();
        void axios.post(`${API}/conversaciones/${id}/escribiendo`).catch(() => undefined);
    }, [id, status]);

    /** Marca como leída (agrupa llamadas seguidas). Solo tiene sentido si la conversación está a la vista. */
    const markRead = useCallback(() => {
        if (id === null) return;
        clearTimeout(readTimer.current);
        readTimer.current = setTimeout(async () => {
            if (document.visibilityState !== 'visible') return;
            try {
                await axios.post(`${API}/conversaciones/${id}/leer`);
                void refreshInbox();
                onReadRef.current?.();
            } catch {
                /* no es crítico: se reintenta con el próximo mensaje o al volver a la pestaña */
            }
        }, 400);
    }, [id]);

    return { ...state, typers: Object.values(typers), loadingOlder, reload: load, sync, loadOlder, send, edit, remove, react, notifyTyping, markRead };
}
