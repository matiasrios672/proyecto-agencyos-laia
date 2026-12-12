import { usePage } from '@inertiajs/react';
import axios from 'axios';
import { Download, FileSpreadsheet, FileText, Loader2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Column {
    key: string;
    label: string;
    group: string;
    default: boolean;
}

interface Props {
    /** Conjunto a exportar: clientes, leads, cobros, egresos, equipo. */
    dataset: string;
    /** Permiso que habilita el botón (el servidor lo vuelve a comprobar). */
    permission: string;
    /** Filtros activos de la pantalla: se exporta lo que se está viendo. */
    filters?: Record<string, string | undefined>;
    /** Texto que describe qué se exporta (se muestra en el cuadro). */
    scope?: string;
}

type Format = 'xlsx' | 'pdf';

/** «Exportar» a Excel o PDF eligiendo las columnas. La lista de columnas la entrega el servidor según los permisos. */
export function ExportButton({ dataset, permission, filters = {}, scope }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [columns, setColumns] = useState<Column[]>([]);
    const [pdfLimit, setPdfLimit] = useState(1500);
    const [chosen, setChosen] = useState<string[]>([]);
    const [format, setFormat] = useState<Format>('xlsx');

    if (!auth?.permissions.includes(permission)) return null;

    const load = async () => {
        setLoading(true);
        try {
            const { data } = await axios.get<{ columns: Column[]; pdf_limit: number }>(`/exportar/${dataset}/columnas`);
            setColumns(data.columns);
            setPdfLimit(data.pdf_limit);
            setChosen(data.columns.filter((c) => c.default).map((c) => c.key));
        } catch {
            toast.error('No se pudo abrir la exportación.');
            setOpen(false);
        } finally {
            setLoading(false);
        }
    };

    const groups = columns.reduce<Record<string, Column[]>>((acc, c) => ({ ...acc, [c.group]: [...(acc[c.group] ?? []), c] }), {});
    const toggle = (key: string) => setChosen((cur) => (cur.includes(key) ? cur.filter((k) => k !== key) : [...cur, key]));

    const download = () => {
        const params = new URLSearchParams({ formato: format });
        chosen.forEach((k) => params.append('columnas[]', k));
        Object.entries(filters).forEach(([k, v]) => v && params.set(k, v));
        // Navegar al enlace baja el archivo y la página queda donde está (la respuesta es una descarga).
        window.location.assign(`/exportar/${dataset}?${params.toString()}`);
        toast.success('Descargando… la exportación queda registrada.');
        setOpen(false);
    };

    return (
        <>
            <Button
                variant="outline"
                onClick={() => {
                    setOpen(true);
                    void load();
                }}
            >
                <Download /> Exportar
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Exportar datos</DialogTitle>
                        <DialogDescription>{scope ?? 'Se exporta lo que ves ahora, con los filtros activos.'} Elegí qué columnas incluir.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Formato">
                            {([['xlsx', FileSpreadsheet, 'Excel (.xlsx)'], ['pdf', FileText, 'PDF']] as const).map(([value, Icon, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={format === value}
                                    onClick={() => setFormat(value)}
                                    className={cn('flex items-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition-colors hover:bg-muted', format === value && 'border-primary bg-accent ring-1 ring-primary')}
                                >
                                    <Icon className="size-4 text-primary" /> {label}
                                </button>
                            ))}
                        </div>
                        {format === 'pdf' && <p className="-mt-2 text-xs text-muted-foreground">El PDF incluye hasta {pdfLimit.toLocaleString('es-AR')} registros; para más, usá Excel.</p>}

                        {loading ? (
                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Loader2 className="size-4 animate-spin" /> Cargando columnas…
                            </p>
                        ) : (
                            <>
                                <div className="flex items-center justify-between text-sm">
                                    <span className="font-medium">
                                        {chosen.length} de {columns.length} columnas
                                    </span>
                                    <span className="flex gap-3">
                                        <button type="button" className="text-primary underline-offset-2 hover:underline" onClick={() => setChosen(columns.map((c) => c.key))}>
                                            Todas
                                        </button>
                                        <button type="button" className="text-primary underline-offset-2 hover:underline" onClick={() => setChosen([])}>
                                            Ninguna
                                        </button>
                                    </span>
                                </div>
                                {Object.entries(groups).map(([group, cols]) => (
                                    <fieldset key={group}>
                                        <legend className="mb-1.5 text-xs font-medium uppercase tracking-wide text-muted-foreground">{group}</legend>
                                        <div className="grid gap-1 sm:grid-cols-2">
                                            {cols.map((c) => (
                                                <label key={c.key} className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted">
                                                    <input type="checkbox" className="size-4 accent-[var(--color-primary)]" checked={chosen.includes(c.key)} onChange={() => toggle(c.key)} />
                                                    {c.label}
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                ))}
                            </>
                        )}
                    </DialogBody>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            Cancelar
                        </Button>
                        <Button disabled={loading || chosen.length === 0} onClick={download}>
                            <Download /> Descargar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
