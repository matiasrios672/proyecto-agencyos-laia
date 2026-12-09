import { router } from '@inertiajs/react';
import axios from 'axios';
import { Loader2, MapPin, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';

export interface LocationProps {
    enabled: boolean;
    place: { label: string; timezone: string; map_url: string; at: string | null } | null;
}

const reasons: Record<number, string> = {
    1: 'El navegador tiene bloqueada la ubicación para este sitio. Habilitala desde el candado de la barra de direcciones.',
    2: 'No se pudo determinar la ubicación. Probá de nuevo con mejor señal.',
    3: 'Tardó demasiado en responder. Probá de nuevo.',
};

/** Ubicación aproximada, solo si la persona la activa. El navegador pide el permiso en ese momento. */
export function LocationCard({ location }: { location: LocationProps }) {
    const [busy, setBusy] = useState(false);
    const supported = typeof navigator !== 'undefined' && 'geolocation' in navigator;

    const turnOn = () => {
        setBusy(true);
        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                try {
                    await axios.put('/perfil/ubicacion', { lat: pos.coords.latitude, lng: pos.coords.longitude, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone });
                    toast.success('Ubicación activada.');
                    router.reload({ only: ['location'] });
                } catch {
                    toast.error('No se pudo guardar la ubicación.');
                } finally {
                    setBusy(false);
                }
            },
            (err) => {
                setBusy(false);
                toast.error(reasons[err.code] ?? 'No se pudo obtener la ubicación.');
            },
            { enableHighAccuracy: false, timeout: 12_000, maximumAge: 300_000 },
        );
    };

    const turnOff = async () => {
        setBusy(true);
        try {
            await axios.delete('/perfil/ubicacion');
            toast.success('Ubicación desactivada y borrada.');
            router.reload({ only: ['location'] });
        } catch {
            toast.error('No se pudo desactivar.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <MapPin className="size-4 text-muted-foreground" /> Mi ubicación
                </CardTitle>
                <CardDescription>Opcional. Dejá que Dirección vea desde qué ciudad te conectás, por ejemplo si trabajás en remoto.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <label className="flex items-center justify-between gap-4">
                    <span className="min-w-0">
                        <span className="block text-sm font-medium">Compartir mi ubicación aproximada</span>
                        {location.enabled && location.place ? (
                            <a href={location.place.map_url} target="_blank" rel="noreferrer noopener" className="mt-0.5 inline-flex items-center gap-1 text-xs text-primary hover:underline">
                                <MapPin className="size-3" /> {location.place.label}
                            </a>
                        ) : (
                            <span className="block text-xs text-muted-foreground">{supported ? 'Tu navegador te va a pedir permiso.' : 'Este navegador no permite obtener la ubicación.'}</span>
                        )}
                    </span>
                    {busy ? <Loader2 className="size-5 animate-spin text-muted-foreground" /> : <Switch checked={location.enabled} disabled={!supported} onCheckedChange={(on) => (on ? turnOn() : void turnOff())} />}
                </label>
                <p className="flex gap-2 rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                    <ShieldCheck className="mt-0.5 size-4 shrink-0 text-success" />
                    <span>
                        Se guarda solo una zona de ~1 km (nunca tu dirección ni un recorrido) y se actualiza cuando abrís la app. La ven Dirección y vos. Al apagarla se borra.
                    </span>
                </p>
            </CardContent>
        </Card>
    );
}
