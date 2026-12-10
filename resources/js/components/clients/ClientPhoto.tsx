import { router } from '@inertiajs/react';
import { Camera, ImageUp, Loader2, Trash2 } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { toast } from 'sonner';
import { Avatar } from '@/components/avatar';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

const MAX_BYTES = 4 * 1024 * 1024;
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** Foto o logo del negocio en la cabecera; con permiso de edición se puede subir, cambiar o quitar. */
export function ClientPhoto({ clientId, name, src, canEdit }: { clientId: number; name: string; src: string | null; canEdit: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const url = `/clientes/${clientId}/foto`;

    const upload = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = ''; // permite volver a elegir el mismo archivo
        if (!file) return;
        // Aviso inmediato; el servidor vuelve a validar todo.
        if (!TYPES.includes(file.type)) return void toast.error('Solo se aceptan imágenes JPG, PNG o WebP.');
        if (file.size > MAX_BYTES) return void toast.error('La imagen puede pesar hasta 4 MB.');

        setBusy(true);
        router.post(url, { photo: file }, {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => toast.error(errors.photo ?? 'No se pudo subir la imagen.'),
            onFinish: () => setBusy(false),
        });
    };

    const remove = () => {
        setConfirm(false);
        setBusy(true);
        router.delete(url, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    const pick = () => input.current?.click();
    const trigger = 'absolute -bottom-2 -right-2 grid size-8 place-items-center rounded-full border bg-card text-foreground shadow-md transition-transform hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-70';
    const icon = busy ? <Loader2 className="size-4 animate-spin" /> : <Camera className="size-4" />;

    return (
        <div className="relative shrink-0">
            <Avatar name={name} src={src} className="size-20 rounded-2xl text-2xl shadow-lg ring-4 ring-white/25 sm:size-24" />
            {canEdit && (
                <>
                    <input ref={input} type="file" accept={TYPES.join(',')} className="hidden" onChange={upload} aria-label="Elegir foto o logo" />
                    {src ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger className={trigger} disabled={busy} aria-label="Opciones de la foto">{icon}</DropdownMenuTrigger>
                            <DropdownMenuContent align="start">
                                <DropdownMenuItem onSelect={pick}><ImageUp /> Cambiar foto</DropdownMenuItem>
                                <DropdownMenuItem onSelect={() => setConfirm(true)}><Trash2 /> Quitar foto</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : (
                        <button type="button" className={trigger} disabled={busy} onClick={pick} aria-label="Subir foto o logo" title="Subir foto o logo">{icon}</button>
                    )}
                    <ConfirmDialog
                        open={confirm}
                        onOpenChange={setConfirm}
                        title="¿Quitar la foto?"
                        description={`${name} vuelve a mostrarse con sus iniciales.`}
                        confirmLabel="Quitar foto"
                        destructive
                        onConfirm={remove}
                    />
                </>
            )}
        </div>
    );
}
