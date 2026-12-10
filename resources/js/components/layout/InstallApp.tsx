import { Download } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { consumeInstallPrompt, INSTALL_CHANGED, installPrompt, isIos, isStandalone } from '@/lib/install';
import { cn } from '@/lib/utils';

const STEPS = {
    ios: ['Abrí Agency OS en Safari.', 'Tocá el botón Compartir (el cuadrado con la flecha).', 'Elegí «Agregar a pantalla de inicio» y confirmá con «Agregar».'],
    android: ['Abrí Agency OS en Chrome.', 'Tocá el menú ⋮ arriba a la derecha.', 'Elegí «Instalar app» o «Agregar a pantalla principal».'],
};

/** Botón de la barra superior. Si el navegador permite instalar solo, lo hace; si no, explica los pasos. No aparece dentro de la app instalada. */
export function InstallApp() {
    const [installed, setInstalled] = useState(isStandalone);
    const [open, setOpen] = useState(false);
    const [system, setSystem] = useState<'ios' | 'android'>(() => (isIos() ? 'ios' : 'android'));

    useEffect(() => {
        const update = () => setInstalled(isStandalone());
        window.addEventListener(INSTALL_CHANGED, update);
        return () => window.removeEventListener(INSTALL_CHANGED, update);
    }, []);

    if (installed) return null;

    const install = async () => {
        const prompt = installPrompt();
        if (!prompt) {
            setOpen(true);
            return;
        }
        consumeInstallPrompt(); // el aviso del navegador se puede usar una sola vez
        await prompt.prompt();
        if ((await prompt.userChoice).outcome === 'accepted') setInstalled(true);
    };

    return (
        <>
            <button type="button" onClick={install} aria-label="Instalar como app" title="Instalar como app en iPhone o Android" className="flex h-9 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <Download className="size-[18px]" />
                <span className="hidden xl:inline">Instalar app</span>
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Instalar como app</DialogTitle>
                        <DialogDescription>Queda con su ícono, a pantalla completa y con notificaciones.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <div className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1" role="tablist">
                            {(['ios', 'android'] as const).map((s) => (
                                <button key={s} type="button" role="tab" aria-selected={system === s} onClick={() => setSystem(s)} className={cn('rounded-md px-3 py-1.5 text-sm font-medium', system === s ? 'bg-card shadow-sm' : 'text-muted-foreground')}>
                                    {s === 'ios' ? 'iPhone / iPad' : 'Android'}
                                </button>
                            ))}
                        </div>
                        <ol className="flex list-decimal flex-col gap-2 pl-5 text-sm">
                            {STEPS[system].map((step) => <li key={step}>{step}</li>)}
                        </ol>
                        <Button variant="outline" onClick={() => setOpen(false)}>Entendido</Button>
                    </DialogBody>
                </DialogContent>
            </Dialog>
        </>
    );
}
