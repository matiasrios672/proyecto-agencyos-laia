/**
 * Sonido de aviso (mensaje, notificación). Se genera con WebAudio: dos notas suaves, sin archivos que cargar.
 * Los navegadores solo dejan sonar audio después de que la persona toca algo en la página; por eso se «desbloquea»
 * con la primera interacción y, hasta entonces, el aviso es silencioso (no hay forma de saltarse esa regla).
 */
const KEY = 'laia.sound';
let ctx: AudioContext | null = null;
let lastPlayed = 0;

export function soundEnabled(): boolean {
    try {
        return localStorage.getItem(KEY) !== 'off';
    } catch {
        return true;
    }
}

export function setSoundEnabled(on: boolean): void {
    try {
        localStorage.setItem(KEY, on ? 'on' : 'off');
    } catch {
        // sin almacenamiento: vale hasta recargar
    }
    window.dispatchEvent(new CustomEvent('laia:sound'));
    if (on) playChime(true);
}

function context(): AudioContext | null {
    if (typeof window === 'undefined') return null;
    const Ctor = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    if (!Ctor) return null;
    ctx ??= new Ctor();
    return ctx;
}

if (typeof window !== 'undefined') {
    const unlock = () => {
        const c = context();
        if (c && c.state === 'suspended') void c.resume().catch(() => undefined);
    };
    ['pointerdown', 'keydown', 'touchstart'].forEach((e) => window.addEventListener(e, unlock, { passive: true }));
}

/** @param force reproducir aunque haya sonado hace instantes (vista previa al activar el sonido). */
export function playChime(force = false): void {
    if (!force && !soundEnabled()) return;
    const now = Date.now();
    // Varias señales juntas (notificación + mensaje) suenan una sola vez.
    if (!force && now - lastPlayed < 1500) return;
    lastPlayed = now;

    const c = context();
    if (!c || c.state !== 'running') return;

    const t0 = c.currentTime + 0.01;
    [
        { f: 880, at: 0, len: 0.2 },
        { f: 1318.5, at: 0.11, len: 0.34 },
    ].forEach(({ f, at, len }) => {
        const osc = c.createOscillator();
        const gain = c.createGain();
        osc.type = 'sine';
        osc.frequency.value = f;
        gain.gain.setValueAtTime(0.0001, t0 + at);
        gain.gain.exponentialRampToValueAtTime(0.16, t0 + at + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, t0 + at + len);
        osc.connect(gain).connect(c.destination);
        osc.start(t0 + at);
        osc.stop(t0 + at + len + 0.02);
    });
}
