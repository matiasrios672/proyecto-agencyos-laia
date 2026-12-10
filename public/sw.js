// Service worker mínimo: habilita la instalación como PWA y recibe los avisos push.
// No cachea datos ni páginas (la app es autenticada); solo muestra un aviso sin conexión.
const CACHE = 'agencyos-offline-v1';
const OFFLINE_HTML = `<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sin conexión</title><body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;margin:0;background:#162660;color:#fff;text-align:center"><div><h1 style="font-size:1.4rem">Sin conexión</h1><p>Revisá tu internet y volvé a intentar.</p><button onclick="location.reload()" style="padding:.6rem 1.2rem;border:0;border-radius:8px;font-size:1rem">Reintentar</button></div></body></html>`;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});
self.addEventListener('fetch', (e) => {
    if (e.request.mode !== 'navigate') return;
    e.respondWith(
        fetch(e.request).catch(() => new Response(OFFLINE_HTML, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })),
    );
});

// Avisos push: el servidor manda {title, body, url, tag, unread}. Solo se abren rutas internas.
self.addEventListener('push', (e) => {
    let data = {};
    try { data = e.data ? e.data.json() : {}; } catch { data = {}; }
    const title = data.title || 'Agency OS';
    e.waitUntil(Promise.all([
        self.registration.showNotification(title, {
            body: data.body || '',
            icon: '/brand/icon-192.png',
            badge: '/brand/icon-192.png',
            tag: data.tag || undefined,
            renotify: !!data.tag, // otro mensaje del mismo chat vuelve a sonar
            data: { url: typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/' },
        }),
        typeof data.unread === 'number' && self.navigator && 'setAppBadge' in self.navigator
            ? (data.unread > 0 ? self.navigator.setAppBadge(data.unread) : self.navigator.clearAppBadge()).catch(() => {})
            : Promise.resolve(),
    ]));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = new URL((e.notification.data && e.notification.data.url) || '/', self.location.origin).href;
    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            const open = list.find((c) => c.url.startsWith(self.location.origin));
            if (open) return open.focus().then(() => ('navigate' in open ? open.navigate(url) : undefined));
            return self.clients.openWindow(url);
        }),
    );
});
