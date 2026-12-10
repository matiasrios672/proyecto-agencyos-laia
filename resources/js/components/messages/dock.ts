import { useEffect, useSyncExternalStore } from 'react';
import type { ConversationType } from './types';

/**
 * Ventanas de chat acopladas. Es un almacén fuera de React: así sobrevive a la navegación de Inertia,
 * y se guarda en localStorage por usuario para que sobreviva a la recarga.
 */
export interface DockWindow {
    id: number;
    title: string;
    type: ConversationType;
    minimized: boolean;
    /** Última vez que se abrió: decide cuál se cierra al pasar el máximo. */
    focusedAt: number;
}

export const MOBILE_QUERY = '(max-width: 1023px)';
export const WIDE_QUERY = '(min-width: 1536px)';

const NONE: DockWindow[] = [];
let windows: DockWindow[] = [];
let owner: number | null = null;
let focusRequest: number | null = null;
const listeners = new Set<() => void>();

const matches = (q: string) => typeof window !== 'undefined' && window.matchMedia(q).matches;
export const maxWindows = () => (matches(WIDE_QUERY) ? 3 : 2);
const key = (userId: number) => `laia.chats.${userId}`;

function set(next: DockWindow[]) {
    windows = next;
    if (owner !== null) {
        try {
            localStorage.setItem(key(owner), JSON.stringify(next));
        } catch {
            /* sin almacenamiento: viven solo en memoria */
        }
    }
    listeners.forEach((l) => l());
}

function load(userId: number) {
    if (owner === userId) return;
    owner = userId;
    try {
        const raw = JSON.parse(localStorage.getItem(key(userId)) ?? '[]') as DockWindow[];
        windows = Array.isArray(raw) ? raw.filter((w) => Number.isInteger(w?.id)).slice(0, 3) : [];
        // En el celular vuelven como burbujas: una hoja abierta taparía la página que se acaba de cargar.
        if (matches(MOBILE_QUERY)) windows = windows.map((w) => ({ ...w, minimized: true }));
    } catch {
        windows = [];
    }
    listeners.forEach((l) => l());
}

export function openChat(c: { id: number; title: string; type: ConversationType }) {
    const mobile = matches(MOBILE_QUERY);
    const rest = windows.filter((w) => w.id !== c.id);
    // En el celular se ve una sola hoja: las demás quedan minimizadas (y por lo tanto sin marcar nada como leído).
    const others = mobile ? rest.map((w) => ({ ...w, minimized: true })) : rest;
    const existing = windows.find((w) => w.id === c.id);
    const win: DockWindow = { id: c.id, title: c.title, type: c.type, minimized: false, focusedAt: Date.now() };
    focusRequest = c.id;

    // Se conserva la posición si ya estaba abierta.
    let next = existing ? windows.map((w) => (w.id === c.id ? win : (others.find((o) => o.id === w.id) ?? w))) : [...others, win];
    const max = mobile ? 3 : maxWindows();
    while (next.length > max) {
        const oldest = next.filter((w) => w.id !== c.id).sort((a, b) => a.focusedAt - b.focusedAt)[0];
        next = next.filter((w) => w !== oldest);
    }
    set(next);
}

/** ¿Hay que enfocar el compositor? Solo cuando la persona abrió la ventana (no al recargar ni al llegar mensajes). */
export function consumeFocus(id: number): boolean {
    if (focusRequest !== id) return false;
    focusRequest = null;
    return true;
}

export const closeChat = (id: number) => set(windows.filter((w) => w.id !== id));

export function setMinimized(id: number, minimized: boolean) {
    if (!minimized) {
        const w = windows.find((x) => x.id === id);
        if (w) openChat(w);
        return;
    }
    set(windows.map((w) => (w.id === id ? { ...w, minimized } : w)));
}

export function minimizeAll() {
    if (windows.some((w) => !w.minimized)) set(windows.map((w) => ({ ...w, minimized: true })));
}

export function renameChat(id: number, title: string) {
    if (windows.some((w) => w.id === id && w.title !== title)) set(windows.map((w) => (w.id === id ? { ...w, title } : w)));
}

const subscribe = (cb: () => void) => {
    listeners.add(cb);
    return () => void listeners.delete(cb);
};

export function useDockWindows(userId: number): DockWindow[] {
    useEffect(() => load(userId), [userId]);
    const current = useSyncExternalStore(subscribe, () => windows, () => windows);

    // Nunca las ventanas de otra persona (cambio de usuario sin recargar).
    return owner === userId ? current : NONE;
}

export function useMediaQuery(query: string): boolean {
    return useSyncExternalStore(
        (cb) => {
            const m = window.matchMedia(query);
            m.addEventListener('change', cb);
            return () => m.removeEventListener('change', cb);
        },
        () => matches(query),
        () => false,
    );
}
