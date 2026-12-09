import axios from 'axios';
import { Bell, Lock } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';

type Channel = 'bell' | 'push' | 'mail';
export type NoticePrefs = Record<Channel, Record<string, boolean>>;
export interface NoticesProps {
    prefs: NoticePrefs;
    categories: { key: string; label: string; mail: boolean }[];
}

const CHANNELS: { key: Channel; label: string }[] = [
    { key: 'bell', label: 'Campana' },
    { key: 'push', label: 'Push' },
    { key: 'mail', label: 'Correo' },
];

/** Tabla «tipo de aviso × canal»: cada persona elige por dónde quiere recibir cada tipo. Seguridad es fija. */
export function NotificationPrefsCard({ notices }: { notices: NoticesProps }) {
    const [prefs, setPrefs] = useState<NoticePrefs>(notices.prefs);

    const toggle = async (channel: Channel, category: string, on: boolean) => {
        const before = prefs;
        setPrefs((p) => ({ ...p, [channel]: { ...p[channel], [category]: on } }));
        try {
            await axios.put('/perfil/avisos', { [channel]: { [category]: on } });
        } catch {
            setPrefs(before);
            toast.error('No se pudo guardar la preferencia.');
        }
    };

    const cell = (channel: Channel, c: { key: string; label: string; mail: boolean }) =>
        channel === 'mail' && !c.mail ? (
            <span className="text-xs text-muted-foreground" aria-label="No se envía por correo">—</span>
        ) : (
            <Switch checked={prefs[channel][c.key] ?? true} onCheckedChange={(on) => void toggle(channel, c.key, on)} aria-label={`${c.label}: ${CHANNELS.find((x) => x.key === channel)?.label}`} />
        );

    const fixed = (
        <span className="inline-flex items-center gap-1 text-xs text-muted-foreground"><Lock className="size-3" /> Siempre</span>
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2"><Bell className="size-4 text-primary" /> Qué avisos recibir y por dónde</CardTitle>
                <CardDescription>Elegí por cada tipo de aviso si lo querés en la campana, como push o por correo. Los avisos de seguridad de tu cuenta se envían siempre.</CardDescription>
            </CardHeader>
            <CardContent>
                {/* Pantallas medianas y grandes: tabla */}
                <table className="hidden w-full text-sm sm:table">
                    <thead>
                        <tr className="border-b text-left text-xs text-muted-foreground">
                            <th className="pb-2 font-medium">Tipo de aviso</th>
                            {CHANNELS.map((ch) => <th key={ch.key} className="w-24 pb-2 text-center font-medium">{ch.label}</th>)}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {notices.categories.map((c) => (
                            <tr key={c.key}>
                                <td className="py-3 pr-3">{c.label}</td>
                                {CHANNELS.map((ch) => <td key={ch.key} className="py-3 text-center">{cell(ch.key, c)}</td>)}
                            </tr>
                        ))}
                        <tr>
                            <td className="py-3 pr-3">Seguridad de tu cuenta</td>
                            {CHANNELS.map((ch) => <td key={ch.key} className="py-3 text-center">{fixed}</td>)}
                        </tr>
                    </tbody>
                </table>

                {/* Celular: una tarjeta por categoría */}
                <div className="flex flex-col gap-3 sm:hidden">
                    {notices.categories.map((c) => (
                        <div key={c.key} className="rounded-lg border p-3">
                            <p className="mb-2 text-sm font-medium">{c.label}</p>
                            <div className="flex flex-col gap-2">
                                {CHANNELS.map((ch) => (
                                    <div key={ch.key} className="flex items-center justify-between text-sm">
                                        <span className="text-muted-foreground">{ch.label}</span>
                                        {cell(ch.key, c)}
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                    <div className="flex items-center justify-between rounded-lg border p-3 text-sm">
                        <span className="font-medium">Seguridad de tu cuenta</span>
                        {fixed}
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
