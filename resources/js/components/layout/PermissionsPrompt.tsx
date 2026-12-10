import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { BellRing, Check, Loader2, MapPin, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { enableLocation, enablePush, geoSupported, pushErrorMessage, pushNeedsInstall, pushSupported } from '@/lib/device-permissions';
import type { SharedProps } from '@/types';

/** Después de «Ahora no» (o cerrar), no se vuelve a ofrecer en este dispositivo por este tiempo. */
const SNOOZE_MS = 7 * 24 * 60 * 60 * 1000;

type Offer = 'offer' | 'install' | 'done' | 'hidden';

const snoozeKey = (userId: number) => `laia.permisos.${userId}`;

function snoozed(userId: number) {
    try {
        return Date.now() - Number(localStorage.getItem(snoozeKey(userId)) ?? 0) < SNOOZE_MS;
    } catch {
        return false;
    }
}

async function pushOffer(): Promise<{ offer: Offer; key: string | null }> {
    const none = { offer: 'hidden' as Offer, key: null };
    try {
        const { data } = await axios.get<{ enabled: boolean; problem: string | null; public_key: string | null }>('/push');
        if (!data.enabled || data.problem) return none;
        if (pushNeedsInstall()) return { offer: 'install', key: data.public_key };
        if (!pushSupported() || Notification.permission === 'denied') return none;
        const reg = await navigator.serviceWorker.getRegistration();
        return (await reg?.pushManager.getSubscription()) ? none : { offer: 'offer', key: data.public_key };
    } catch {
        return none;
    }
}

async function locationOffer(alreadyOn: boolean): Promise<Offer> {
    if (alreadyOn || !geoSupported()) return 'hidden';
    try {
        const status = await navigator.permissions?.query({ name: 'geolocation' as PermissionName });
        return status?.state === 'denied' ? 'hidden' : 'offer';
    } catch {
        return 'offer';
    }
}

/**
 * Al entrar, ofrece activar avisos y ubicación en este dispositivo. No pide ningún permiso hasta que la persona toca
 * «Activar» (los navegadores penalizan pedirlo solos) y no insiste si ya está activo, bloqueado o si dijo que no.
 */
export function PermissionsPrompt() {
    const { auth, view_as: viewAs } = usePage<SharedProps>().props;
    const user = auth!.user;
    const paused = Boolean(viewAs) || user.must_change_password;
    const [push, setPush] = useState<Offer>('hidden');
    const [place, setPlace] = useState<Offer>('hidden');
    const [publicKey, setPublicKey] = useState<string | null>(null);
    const [busy, setBusy] = useState<'push' | 'place' | null>(null);
    const [closed, setClosed] = useState(false);

    useEffect(() => {
        if (paused || snoozed(user.id)) return;
        let stale = false;
        void Promise.all([pushOffer(), locationOffer(user.geo_enabled)]).then(([p, l]) => {
            if (stale) return;
            setPush(p.offer);
            setPublicKey(p.key);
            setPlace(l);
        });
        return () => {
            stale = true;
        };
        // geo_enabled queda fuera a propósito: activar desde acá no debe volver a evaluar la tarjeta.
    }, [user.id, paused]); // eslint-disable-line react-hooks/exhaustive-deps

    const dismiss = () => {
        try {
            localStorage.setItem(snoozeKey(user.id), String(Date.now()));
        } catch {
            // sin almacenamiento (modo privado): vuelve a aparecer en la próxima visita
        }
        setClosed(true);
    };

    const activatePush = async () => {
        if (!publicKey) return;
        setBusy('push');
        try {
            const permission = await enablePush(publicKey);
            if (permission === 'granted') {
                setPush('done');
                toast.success('Avisos activados en este dispositivo.');
            } else if (permission === 'denied') {
                setPush('hidden');
                toast.error('El navegador bloqueó los avisos. Podés permitirlos desde la configuración del sitio.');
            }
        } catch (e) {
            toast.error(pushErrorMessage(e));
        } finally {
            setBusy(null);
        }
    };

    const activatePlace = async () => {
        setBusy('place');
        try {
            await enableLocation();
            setPlace('done');
            toast.success('Ubicación activada.');
            router.reload();
        } catch (e) {
            toast.error((e as Error).message);
        } finally {
            setBusy(null);
        }
    };

    const pending = [push, place].some((o) => o === 'offer' || o === 'install');
    const anything = [push, place].some((o) => o !== 'hidden');
    if (paused || closed || !anything) return null;

    const rows = [
        { id: 'push' as const, state: push, icon: BellRing, title: 'Notificaciones', text: 'Tareas, menciones y seguimientos, aunque no tengas la app abierta.', onClick: activatePush },
        { id: 'place' as const, state: place, icon: MapPin, title: 'Ubicación', text: 'El CEO ve desde qué ciudad te conectás. Zona aproximada, nunca tu dirección.', onClick: activatePlace },
    ].filter((r) => r.state !== 'hidden');

    return (
        <section
            aria-label="Activar notificaciones y ubicación"
            className="anim-page fixed inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-30 rounded-2xl border bg-card p-4 shadow-[var(--shadow-pop)] sm:left-auto sm:w-96 lg:bottom-5 lg:right-5"
        >
            <div className="mb-3 flex items-start justify-between gap-3">
                <div>
                    <h2 className="font-display text-sm font-bold">{pending ? 'Terminá de configurar este dispositivo' : '¡Listo!'}</h2>
                    <p className="text-xs text-muted-foreground">Son opcionales y los cambiás cuando quieras en tu Perfil.</p>
                </div>
                <Button variant="ghost" size="icon" className="-mr-1 -mt-1 size-7 shrink-0" aria-label="Cerrar" onClick={dismiss}>
                    <X />
                </Button>
            </div>
            <ul className="flex flex-col gap-3">
                {rows.map((r) => (
                    <li key={r.id} className="flex items-center gap-3">
                        <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-accent text-accent-foreground"><r.icon className="size-4" /></span>
                        <div className="min-w-0 flex-1">
                            <p className="text-sm font-medium">{r.title}</p>
                            <p className="text-xs text-muted-foreground">
                                {r.state === 'install' ? 'En iPhone y iPad: tocá Compartir, «Agregar a pantalla de inicio» y abrí la app desde ese ícono.' : r.text}
                            </p>
                        </div>
                        {r.state === 'done' && <Check className="size-5 shrink-0 text-success" aria-label="Activado" />}
                        {r.state === 'offer' && (
                            <Button size="sm" className="shrink-0" aria-label={`Activar ${r.title.toLowerCase()}`} disabled={busy !== null} onClick={r.onClick}>
                                {busy === r.id && <Loader2 className="animate-spin" />} Activar
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {pending && (
                <div className="mt-3 text-right">
                    <Button variant="ghost" size="sm" onClick={dismiss}>Ahora no</Button>
                </div>
            )}
        </section>
    );
}
