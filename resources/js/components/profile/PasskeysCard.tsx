import { router } from '@inertiajs/react';
import { Fingerprint, Loader2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { errorMessage, isCancel, passkeysSupported, registerPasskey } from '@/lib/passkeys';

export interface PasskeyItem {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string | null;
}

const deviceName = () => {
    const ua = navigator.userAgent;
    const os = /iphone|ipad/i.test(ua) ? 'iPhone/iPad' : /android/i.test(ua) ? 'Android' : /mac/i.test(ua) ? 'Mac' : /windows/i.test(ua) ? 'Windows' : /linux/i.test(ua) ? 'Linux' : 'Dispositivo';
    return `${os} · ${new Date().toLocaleDateString('es-AR')}`;
};

/** Ingresar con huella, rostro o PIN del dispositivo, sin contraseña. */
export function PasskeysCard({ passkeys }: { passkeys: PasskeyItem[] }) {
    const [busy, setBusy] = useState(false);
    const supported = passkeysSupported();

    const add = async () => {
        setBusy(true);
        try {
            await registerPasskey(deviceName());
            toast.success('Listo: la próxima vez ingresás con tu huella o rostro.');
            router.reload({ only: ['passkeys'] });
        } catch (e) {
            if (!isCancel(e)) toast.error(errorMessage(e));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Fingerprint className="size-4 text-muted-foreground" /> Huella o reconocimiento facial
                </CardTitle>
                <CardDescription>Ingresá sin contraseña con la huella, el rostro o el PIN de este dispositivo (passkey). Registrá cada celular o computadora que uses.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {passkeys.length > 0 && (
                    <ul className="divide-y rounded-lg border">
                        {passkeys.map((k) => (
                            <li key={k.id} className="flex items-center gap-3 px-3 py-2.5">
                                <Fingerprint className="size-5 shrink-0 text-primary" />
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium">{k.name}</p>
                                    <p className="text-xs text-muted-foreground">{k.last_used_at ? `Último uso: ${new Date(k.last_used_at).toLocaleDateString('es-AR')}` : 'Todavía sin usar'}</p>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Quitar ${k.name}`}
                                    className="text-danger hover:bg-danger/10 hover:text-danger"
                                    onClick={() => router.delete(`/passkeys/${k.id}`, { preserveScroll: true })}
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                {supported ? (
                    <div>
                        <Button type="button" onClick={add} disabled={busy}>
                            {busy ? <Loader2 className="animate-spin" /> : <Fingerprint />} Agregar este dispositivo
                        </Button>
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">Este navegador no admite passkeys.</p>
                )}
            </CardContent>
        </Card>
    );
}
