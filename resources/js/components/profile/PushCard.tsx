import axios from 'axios';
import { BellRing, Loader2, Send, Smartphone } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { enablePush, PUSH_CHANGED, pushErrorMessage, pushNeedsInstall, pushSupported } from '@/lib/device-permissions';

interface PushState {
    enabled: boolean;
    problem: string | null;
    public_key: string | null;
    devices: number;
}

/** Push de este dispositivo: activar, probar y diagnóstico. Qué tipos llegan se elige en NotificationPrefsCard. */
export function PushCard() {
    const [state, setState] = useState<PushState | null>(null);
    const [subscribed, setSubscribed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [permission, setPermission] = useState<NotificationPermission | 'unsupported'>('unsupported');

    const supported = pushSupported();
    const needsInstall = pushNeedsInstall();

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
        const reload = () => void refresh().catch(() => undefined);
        reload();
        window.addEventListener(PUSH_CHANGED, reload);
        return () => window.removeEventListener(PUSH_CHANGED, reload);
    }, [refresh]);

    const activate = async () => {
        if (!state?.public_key) return;
        setBusy(true);
        try {
            const result = await enablePush(state.public_key);
            setPermission(result);
            if (result !== 'granted') {
                toast.error('El navegador bloqueó los avisos. Podés permitirlos desde la configuración del sitio.');
                return;
            }
            toast.success('Avisos activados en este dispositivo.');
        } catch (e) {
            toast.error(pushErrorMessage(e));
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

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2"><BellRing className="size-4 text-primary" /> Push en este dispositivo</CardTitle>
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
                    </>
                )}
            </CardContent>
        </Card>
    );
}
