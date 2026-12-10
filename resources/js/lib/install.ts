/** Instalación como app. El navegador avisa una sola vez y temprano: hay que guardar el aviso apenas carga. */

export interface InstallPrompt extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export const INSTALL_CHANGED = 'laia:install-changed';

let deferred: InstallPrompt | null = null;

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e as InstallPrompt;
        window.dispatchEvent(new Event(INSTALL_CHANGED));
    });
    window.addEventListener('appinstalled', () => {
        deferred = null;
        window.dispatchEvent(new Event(INSTALL_CHANGED));
    });
}

export const installPrompt = () => deferred;
export const consumeInstallPrompt = () => {
    deferred = null;
};

export const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
/** Los iPad nuevos se presentan como Mac: se distinguen porque tienen pantalla táctil. */
export const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (/macintosh/i.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
