import axios from 'axios';

/** Activación de push y ubicación en este dispositivo. La usan el Perfil y el aviso que aparece al entrar. */

export const pushSupported = () => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
export const geoSupported = () => typeof navigator !== 'undefined' && 'geolocation' in navigator;

/** En iPhone y iPad el push solo existe con la app instalada en la pantalla de inicio. */
export const pushNeedsInstall = () =>
    /iphone|ipad|ipod/i.test(navigator.userAgent) &&
    !(window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true);

/** Avisa a las pantallas abiertas que cambió la suscripción de este dispositivo. */
export const PUSH_CHANGED = 'laia:push-changed';

export const geoErrors: Record<number, string> = {
    1: 'El navegador tiene bloqueada la ubicación para este sitio. Habilitala desde el candado de la barra de direcciones.',
    2: 'No se pudo determinar la ubicación. Probá de nuevo con mejor señal.',
    3: 'Tardó demasiado en responder. Probá de nuevo.',
};

/** La clave pública VAPID viaja en base64 URL-safe; el navegador la pide como bytes. */
function keyToBytes(key: string): Uint8Array<ArrayBuffer> {
    const padded = (key + '='.repeat((4 - (key.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
}

/** Pide el permiso y suscribe este dispositivo. Devuelve la respuesta del navegador; lanza si falla la suscripción. */
export async function enablePush(publicKey: string): Promise<NotificationPermission> {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return permission;

    const reg = (await navigator.serviceWorker.getRegistration()) ?? (await navigator.serviceWorker.register('/sw.js'));
    await navigator.serviceWorker.ready;
    const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(publicKey) }));
    await axios.post('/push/suscribir', sub.toJSON());
    window.dispatchEvent(new Event(PUSH_CHANGED));
    return permission;
}

export function pushErrorMessage(e: unknown): string {
    const status = (e as { response?: { status?: number } }).response?.status;
    const why = status === 503 ? 'El servidor no tiene las claves de avisos.' : e instanceof Error ? `${e.name}: ${e.message}` : 'Error desconocido.';
    return `No se pudieron activar los avisos en este dispositivo. ${why}`;
}

/** Pide la ubicación al navegador y la guarda. Rechaza con un mensaje listo para mostrar. */
export function enableLocation(): Promise<void> {
    return new Promise((resolve, reject) => {
        navigator.geolocation.getCurrentPosition(
            (pos) =>
                axios
                    .put('/perfil/ubicacion', { lat: pos.coords.latitude, lng: pos.coords.longitude, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone })
                    .then(() => resolve(), () => reject(new Error('No se pudo guardar la ubicación.'))),
            (err) => reject(new Error(geoErrors[err.code] ?? 'No se pudo obtener la ubicación.')),
            { enableHighAccuracy: false, timeout: 12_000, maximumAge: 300_000 },
        );
    });
}
