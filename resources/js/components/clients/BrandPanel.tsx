import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, FolderOpen, Image as ImageIcon, Loader2, Palette, Pencil, Plus, Trash2, Type, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogBody, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FieldError, Input, Label } from '@/components/ui/input';
import { Select, Textarea } from '@/components/ui/select';

export interface AssetLink {
    id: number;
    category: string;
    label: string;
    url: string | null;
    note: string | null;
}
export interface Assets {
    links: AssetLink[];
    brand: { colors: { name: string; hex: string }[]; tone: string; hashtags: string };
    categories: Record<string, string>;
    canEdit: boolean;
}

const ICONS: Record<string, typeof FolderOpen> = { carpeta: FolderOpen, logo: ImageIcon, tipografia: Type, otro: ExternalLink };
const GROUPS: [string, string][] = [
    ['carpeta', 'Carpetas y archivos de Drive'],
    ['logo', 'Logos'],
    ['tipografia', 'Tipografías'],
    ['otro', 'Otros'],
];

async function copyText(text: string, what: string) {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(`${what} copiado.`);
    } catch {
        toast.error('No se pudo copiar.');
    }
}

export function BrandPanel({ clientId, assets }: { clientId: number; assets: Assets }) {
    const [editing, setEditing] = useState<AssetLink | 'new' | null>(null);
    const [removing, setRemoving] = useState<AssetLink | null>(null);

    return (
        <div className="flex flex-col gap-5">
            <ColorsAndTone clientId={clientId} assets={assets} />

            <Card>
                <div className="flex items-center justify-between gap-3 border-b px-5 py-3">
                    <div>
                        <h3 className="font-display text-sm font-bold">Archivos y recursos</h3>
                        <p className="text-xs text-muted-foreground">Todo vive en Drive: acá solo se guardan los links.</p>
                    </div>
                    {assets.canEdit && <Button size="sm" onClick={() => setEditing('new')}><Plus /> Agregar link</Button>}
                </div>
                {assets.links.length === 0 ? (
                    <p className="px-5 py-8 text-center text-sm text-muted-foreground">Todavía no hay links. Pegá la carpeta de Drive del cliente para tener todo a mano.</p>
                ) : (
                    <div className="divide-y">
                        {GROUPS.map(([cat, title]) => {
                            const rows = assets.links.filter((l) => l.category === cat);
                            if (rows.length === 0) return null;
                            const Icon = ICONS[cat];
                            return (
                                <section key={cat} className="px-5 py-3">
                                    <h4 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</h4>
                                    <ul className="flex flex-col gap-1">
                                        {rows.map((l) => (
                                            <li key={l.id} className="flex items-center gap-3 rounded-md px-2 py-1.5 hover:bg-muted/60">
                                                <Icon className="size-4 shrink-0 text-muted-foreground" />
                                                <div className="min-w-0 flex-1">
                                                    {l.url ? (
                                                        <a href={l.url} target="_blank" rel="noopener noreferrer" className="font-medium hover:underline">{l.label}</a>
                                                    ) : (
                                                        <span className="font-medium">{l.label}</span>
                                                    )}
                                                    {l.note && <p className="truncate text-xs text-muted-foreground">{l.note}</p>}
                                                </div>
                                                {l.url && (
                                                    <>
                                                        <Button variant="ghost" size="icon" className="size-8" aria-label={`Copiar link de ${l.label}`} onClick={() => copyText(l.url!, 'Link')}><Copy /></Button>
                                                        <a href={l.url} target="_blank" rel="noopener noreferrer" aria-label={`Abrir ${l.label}`} className="grid size-8 place-items-center rounded-md hover:bg-accent"><ExternalLink className="size-4" /></a>
                                                    </>
                                                )}
                                                {assets.canEdit && (
                                                    <>
                                                        <Button variant="ghost" size="icon" className="size-8" aria-label={`Editar ${l.label}`} onClick={() => setEditing(l)}><Pencil /></Button>
                                                        <Button variant="ghost" size="icon" className="size-8 text-destructive" aria-label={`Quitar ${l.label}`} onClick={() => setRemoving(l)}><Trash2 /></Button>
                                                    </>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}
                    </div>
                )}
            </Card>

            <LinkDialog clientId={clientId} target={editing} categories={assets.categories} onClose={() => setEditing(null)} />
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(o) => !o && setRemoving(null)}
                title="Quitar link"
                description={`Se quita «${removing?.label}» de esta lista. El archivo en Drive no se toca.`}
                confirmLabel="Quitar"
                destructive
                onConfirm={() => {
                    if (removing) router.delete(`/clientes/${clientId}/enlaces/${removing.id}`, { preserveScroll: true });
                    setRemoving(null);
                }}
            />
        </div>
    );
}

function LinkDialog({ clientId, target, categories, onClose }: { clientId: number; target: AssetLink | 'new' | null; categories: Record<string, string>; onClose: () => void }) {
    const link = target && target !== 'new' ? target : null;
    const [data, setData] = useState({ category: 'carpeta', label: '', url: '', note: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [seen, setSeen] = useState<typeof target>(null);

    // Al abrir con otro objetivo se recarga el formulario.
    if (target !== seen) {
        setSeen(target);
        setErrors({});
        setData({ category: link?.category ?? 'carpeta', label: link?.label ?? '', url: link?.url ?? '', note: link?.note ?? '' });
    }

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        const opts = {
            preserveScroll: true,
            onSuccess: () => onClose(),
            onError: (errs: Record<string, string>) => setErrors(errs),
            onFinish: () => setBusy(false),
        };
        if (link) router.put(`/clientes/${clientId}/enlaces/${link.id}`, data, opts);
        else router.post(`/clientes/${clientId}/enlaces`, data, opts);
    };

    return (
        <Dialog open={target !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="flex min-h-0 flex-col">
                    <DialogHeader>
                        <DialogTitle>{link ? 'Editar link' : 'Agregar link'}</DialogTitle>
                        <DialogDescription>Pegá el link de Drive (o de Fonts, Canva, Figma, Dropbox). Verificá que la carpeta esté compartida con quien la necesite.</DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-cat">Tipo</Label>
                            <Select id="l-cat" value={data.category} onChange={(e) => setData({ ...data, category: e.target.value })}>
                                {Object.entries(categories).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                            </Select>
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-label">Nombre *</Label>
                            <Input id="l-label" required value={data.label} onChange={(e) => setData({ ...data, label: e.target.value })} placeholder="Carpeta de contenido 2026" />
                            <FieldError message={errors.label} />
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-url">Link {data.category === 'tipografia' ? '(opcional)' : '*'}</Label>
                            <Input id="l-url" type="url" value={data.url} onChange={(e) => setData({ ...data, url: e.target.value })} placeholder="https://drive.google.com/…" />
                            <FieldError message={errors.url} />
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="l-note">Nota</Label>
                            <Input id="l-note" value={data.note} onChange={(e) => setData({ ...data, note: e.target.value })} placeholder={data.category === 'tipografia' ? 'Títulos · Bold' : 'Solo lectura para el equipo'} />
                        </div>
                    </DialogBody>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
                        <Button type="submit" disabled={busy}>{busy && <Loader2 className="animate-spin" />} Guardar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ColorsAndTone({ clientId, assets }: { clientId: number; assets: Assets }) {
    const [colors, setColors] = useState(assets.brand.colors);
    const [tone, setTone] = useState(assets.brand.tone ?? '');
    const [hashtags, setHashtags] = useState(assets.brand.hashtags ?? '');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [copied, setCopied] = useState<string | null>(null);
    const edit = assets.canEdit;

    const save = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        router.put(`/clientes/${clientId}/marca`, { colors, tone, hashtags }, {
            preserveScroll: true,
            onError: (errs) => setErrors(errs),
            onSuccess: () => setErrors({}),
            onFinish: () => setBusy(false),
        });
    };

    const copyHex = async (hex: string) => {
        await copyText(hex, hex);
        setCopied(hex);
        setTimeout(() => setCopied(null), 1500);
    };

    const firstError = Object.values(errors)[0];

    return (
        <Card>
            <form onSubmit={save}>
                <div className="flex items-center justify-between gap-3 border-b px-5 py-3">
                    <div className="flex items-center gap-2">
                        <span className="grid size-7 place-items-center rounded-md bg-accent text-accent-foreground"><Palette className="size-4" /></span>
                        <h3 className="font-display text-sm font-bold">Colores y tono de marca</h3>
                    </div>
                    {edit && <Button type="submit" size="sm" disabled={busy}>{busy && <Loader2 className="animate-spin" />} Guardar</Button>}
                </div>
                <div className="flex flex-col gap-5 p-5">
                    <div>
                        <Label>Paleta</Label>
                        {colors.length === 0 && <p className="mt-1 text-sm text-muted-foreground">Sin colores cargados.</p>}
                        <ul className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {colors.map((c, i) => (
                                <li key={i} className="flex items-center gap-2 rounded-lg border p-2">
                                    <button type="button" onClick={() => copyHex(c.hex)} aria-label={`Copiar ${c.hex}`} title="Copiar código" className="size-10 shrink-0 rounded-md border" style={{ backgroundColor: c.hex }} />
                                    {edit ? (
                                        <div className="flex min-w-0 flex-1 flex-col gap-1">
                                            <Input aria-label="Nombre del color" value={c.name} placeholder="Nombre" onChange={(e) => setColors(colors.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} className="h-7 text-sm" />
                                            <Input aria-label="Código HEX" value={c.hex} placeholder="#1A2B5F" onChange={(e) => setColors(colors.map((x, j) => (j === i ? { ...x, hex: e.target.value } : x)))} className="h-7 font-mono text-sm" />
                                        </div>
                                    ) : (
                                        <div className="min-w-0 flex-1 text-sm">
                                            <p className="truncate font-medium">{c.name || 'Sin nombre'}</p>
                                            <p className="font-mono text-xs text-muted-foreground">{c.hex}</p>
                                        </div>
                                    )}
                                    {!edit && (copied === c.hex ? <Check className="size-4 text-success" /> : <Copy className="size-4 text-muted-foreground" />)}
                                    {edit && <Button type="button" variant="ghost" size="icon" className="size-7" aria-label="Quitar color" onClick={() => setColors(colors.filter((_, j) => j !== i))}><X /></Button>}
                                </li>
                            ))}
                        </ul>
                        {edit && colors.length < 20 && (
                            <Button type="button" variant="outline" size="sm" className="mt-2" onClick={() => setColors([...colors, { name: '', hex: '#' }])}><Plus /> Agregar color</Button>
                        )}
                        {firstError && <FieldError message={firstError} />}
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="b-tone">Tono de voz y reglas</Label>
                        {edit ? (
                            <Textarea id="b-tone" rows={4} value={tone} onChange={(e) => setTone(e.target.value)} placeholder="Cercano, con humor. No usar emojis en títulos. Tutear." />
                        ) : (
                            <p className="whitespace-pre-line text-sm">{tone || <span className="text-muted-foreground">—</span>}</p>
                        )}
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="b-tags">Hashtags habituales</Label>
                        {edit ? (
                            <Input id="b-tags" value={hashtags} onChange={(e) => setHashtags(e.target.value)} placeholder="#vivero #parana" />
                        ) : (
                            <p className="text-sm">{hashtags || <span className="text-muted-foreground">—</span>}</p>
                        )}
                    </div>
                </div>
            </form>
        </Card>
    );
}
