import { router } from '@inertiajs/react';
import axios from 'axios';
import { Loader2, MapPin, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { enableLocation, geoSupported } from '@/lib/device-permissions';

export interface LocationProps {
    enabled: boolean;
    place: { label: string; timezone: string; map_url: string; at: string | null } | null;
}

/** Ubicación aproximada, solo si la persona la activa. El navegador pide el permiso en ese momento. */
export function LocationCard({ location }: { location: LocationProps }) {
    const [busy, setBusy] = useState(false);
    const supported = geoSupported();

    const turnOn = async () => {
        setBusy(true);
        try {
            await enableLocation();
            toast.success('Ubicación activada.');
            router.reload({ only: ['location'] });
        } catch (e) {
            toast.error((e as Error).message);
        } finally {
            setBusy(false);
        }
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
                <CardDescription>Opcional. Dejá que el CEO vea desde qué ciudad te conectás, por ejemplo si trabajás en remoto.</CardDescription>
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
                    {busy ? <Loader2 className="size-5 animate-spin text-muted-foreground" /> : <Switch checked={location.enabled} disabled={!supported} onCheckedChange={(on) => void (on ? turnOn() : turnOff())} />}
                </label>
                <p className="flex gap-2 rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                    <ShieldCheck className="mt-0.5 size-4 shrink-0 text-success" />
                    <span>
                        Se guarda solo una zona de ~1 km (nunca tu dirección ni un recorrido) y se actualiza cuando abrís la app. La ven el CEO, el Desarrollador y vos. Al apagarla se borra.
                    </span>
                </p>
            </CardContent>
        </Card>
    );
}
