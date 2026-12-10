import '../css/app.css';
import '@/lib/install';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType, ReactNode } from 'react';
import { AppShell } from '@/layouts/AppLayout';

type Page = ComponentType & { layout?: (page: ReactNode) => ReactNode };
const pages = import.meta.glob<{ default: Page }>('./pages/**/*.tsx', { eager: false });

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

createInertiaApp({
    title: (title) => (title ? `${title} · Agency OS` : 'Agency OS'),
    resolve: async (name) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) throw new Error(`Página no encontrada: ${name}`);
        const page = (await loader()).default;
        // Layout persistente: el menú y la barra superior se montan una sola vez y no parpadean al navegar. El acceso (Auth/*) queda sin él.
        if (page.layout === undefined && !name.startsWith('Auth/')) page.layout = (p) => <AppShell>{p}</AppShell>;
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: 'var(--primary)', showSpinner: false },
});
