import axios from 'axios';
import { BellRing, Loader2, Send, Smartphone } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';

interface PushState {
    enabled: boolean;
    problem: string | null;
    public_key: string | null;
    devices: number;
    categories: { key: string; label: string; on: boolean }[];
}

/** La clave pública VAPID viaja en base64 URL-safe; el navegador la pide como bytes. */
function keyToBytes(key: string): Uint8Array<ArrayBuffer> {
    const padded = (key + '='.repeat((4 - (key.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
}

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent);
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;

/** Avisos push de este dispositivo: activar, probar y elegir qué tipos llegan. */
export function PushCard() {
    const [state, setState] = useState<PushState | null>(null);
    const [subscribed, setSubscribed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [permission, setPermission] = useState<NotificationPermission | 'unsupported'>('unsupported');

    const supported = typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    // En iPhone y iPad el push solo existe con la app instalada en la pantalla de inicio.
    const needsInstall = isIos() && !isStandalone();

    const refresh = useCallback(async () => {
        const { data } = await axios.get<PushState>('/push');
        setState(data);
        if (supported) {
            setPermission(Notification.permission);
            const reg = await navigator.serviceWorker.getRegistration();
            setSubscribed(!!(await reg?.pushManager.getSubscription()));
        }
    }, [supported]);

    useEffect(() => {
        void refresh().catch(() => undefined);
    }, [refresh]);

    const activate = async () => {
        if (!state?.public_key) return;
        setBusy(true);
        try {
            const result = await Notification.requestPermission();
            setPermission(result);
            if (result !== 'granted') {
                toast.error('El navegador bloqueó los avisos. Podés permitirlos desde la configuración del sitio.');
                return;
            }
            const reg = (await navigator.serviceWorker.getRegistration()) ?? (await navigator.serviceWorker.register('/sw.js'));
            await navigator.serviceWorker.ready;
            const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(state.public_key) }));
            await axios.post('/push/suscribir', sub.toJSON());
            toast.success('Avisos activados en este dispositivo.');
            await refresh();
        } catch (e) {
            const status = (e as { response?: { status?: number } }).response?.status;
            const why = status === 503 ? 'El servidor no tiene las claves de avisos.' : e instanceof Error ? `${e.name}: ${e.message}` : 'Error desconocido.';
            toast.error(`No se pudieron activar los avisos en este dispositivo. ${why}`);
        } finally {
            setBusy(false);
        }
    };

    const deactivate = async () => {
        setBusy(true);
        try {
            const reg = await navigator.serviceWorker.getRegistration();
            const sub = await reg?.pushManager.getSubscription();
            if (sub) {
                await axios.post('/push/baja', { endpoint: sub.endpoint }).catch(() => undefined);
                await sub.unsubscribe();
            }
            toast.success('Avisos desactivados en este dispositivo.');
            await refresh();
        } finally {
            setBusy(false);
        }
    };

    const test = async () => {
        setBusy(true);
        try {
            const { data } = await axios.post<{ sent: number; problems?: string[] }>('/push/prueba');
            if (data.sent === 0) toast.error(`No llegó ningún aviso. ${data.problems?.length ? data.problems.join(' · ') : 'Probá desactivar y volver a activar.'}`);
        } finally {
            setBusy(false);
        }
    };

    const toggle = async (key: string, on: boolean) => {
        setState((s) => (s ? { ...s, categories: s.categories.map((c) => (c.key === key ? { ...c, on } : c)) } : s));
        await axios.put('/push/preferencias', { [key]: on }).catch(() => void refresh());
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2"><BellRing className="size-4 text-primary" /> Avisos en el celular y la computadora</CardTitle>
                <CardDescription>Recibí un aviso cuando te asignan algo, te mencionan o hay un seguimiento para hacer, aunque no tengas la app abierta.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-5">
                {!state ? (
                    <Loader2 className="size-5 animate-spin text-muted-foreground" />
                ) : !state.enabled || state.problem ? (
                    <p className="text-sm text-muted-foreground">{state.problem ?? 'Los avisos push todavía no están configurados en este servidor.'} Quien administra el sistema puede cargarlas en las variables del servidor.</p>
                ) : !supported || needsInstall ? (
                    <p className="flex items-start gap-2 text-sm text-muted-foreground">
                        <Smartphone className="mt-0.5 size-4 shrink-0" />
                        {needsInstall
                            ? 'En iPhone y iPad, primero instalá la app: tocá Compartir y después «Agregar a pantalla de inicio». Abrila desde ese ícono y volvé acá para activar los avisos.'
                            : 'Este navegador no admite avisos push.'}
                    </p>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-3">
                            {subscribed ? (
                                <>
                                    <span className="text-sm font-medium text-success">Activados en este dispositivo</span>
                                    <Button variant="outline" size="sm" onClick={test} disabled={busy}><Send /> Enviar prueba</Button>
                                    <Button variant="ghost" size="sm" onClick={deactivate} disabled={busy}>Desactivar</Button>
                                </>
                            ) : (
                                <Button onClick={activate} disabled={busy || permission === 'denied'}>
                                    {busy ? <Loader2 className="animate-spin" /> : <BellRing />} Activar avisos en este dispositivo
                                </Button>
                            )}
                            {permission === 'denied' && !subscribed && <span className="text-xs text-danger">Bloqueados en el navegador: habilitalos desde la configuración del sitio.</span>}
                        </div>
                        <fieldset className="flex flex-col gap-3 border-t pt-4">
                            <legend className="sr-only">Qué avisos recibir</legend>
                            <p className="text-xs text-muted-foreground">Elegí qué tipos de aviso recibir. Los de seguridad de tu cuenta se envían siempre.</p>
                            {state.categories.map((c) => (
                                <label key={c.key} className="flex items-center justify-between gap-3 text-sm">
                                    <span>{c.label}</span>
                                    <Switch checked={c.on} onCheckedChange={(on) => void toggle(c.key, on)} aria-label={c.label} />
                                </label>
                            ))}
                        </fieldset>
                    </>
                )}
            </CardContent>
        </Card>
    );
}
