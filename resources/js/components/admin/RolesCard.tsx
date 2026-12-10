import { router, useForm } from '@inertiajs/react';
import { Check, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldError, Input, Label } from '@/components/ui/input';
import { Select } from '@/components/ui/select';

/** Crear, renombrar y borrar roles. Lo que puede hacer cada uno se define en la tabla de abajo. */
export function RolesCard({ roles, labels, baseRoles }: { roles: string[]; labels: Record<string, string>; baseRoles: string[] }) {
    const form = useForm({ label: '', copy_from: 'empleado' });
    const [editing, setEditing] = useState<string | null>(null);
    const [name, setName] = useState('');
    const [deleting, setDeleting] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const all = ['sysadmin', ...roles];

    const create = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/roles', { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
    };

    const rename = (e: FormEvent) => {
        e.preventDefault();
        router.put(`/admin/roles/${editing}`, { label: name }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setEditing(null),
            onError: (errors) => setError(errors.label),
        });
    };

    return (
        <Card className="mb-5">
            <CardHeader>
                <CardTitle>Roles</CardTitle>
                <CardDescription>Cambiales el nombre o creá los que necesites. El rol de cada persona se elige en Equipo.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <ul className="flex flex-wrap gap-2">
                    {all.map((r) => (
                        <li key={r} className="flex items-center gap-1 rounded-full border bg-card py-1 pl-3 pr-1 text-sm font-medium">
                            {editing === r ? (
                                <form onSubmit={rename} className="flex items-center gap-1">
                                    <input autoFocus required maxLength={60} aria-label={`Nombre del rol ${labels[r]}`} value={name} onChange={(e) => setName(e.target.value)} className="w-36 rounded-md border bg-card px-2 py-0.5 outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                    <Button type="submit" variant="ghost" size="icon" className="size-7" aria-label="Guardar nombre"><Check /></Button>
                                    <Button type="button" variant="ghost" size="icon" className="size-7" aria-label="Cancelar" onClick={() => setEditing(null)}><X /></Button>
                                </form>
                            ) : (
                                <>
                                    <span>{labels[r]}</span>
                                    <Button variant="ghost" size="icon" className="size-7" aria-label={`Cambiar el nombre de ${labels[r]}`} onClick={() => { setEditing(r); setName(labels[r]); setError(undefined); }}><Pencil /></Button>
                                    {!baseRoles.includes(r) && (
                                        <Button variant="ghost" size="icon" className="size-7" aria-label={`Borrar el rol ${labels[r]}`} onClick={() => setDeleting(r)}><Trash2 /></Button>
                                    )}
                                </>
                            )}
                        </li>
                    ))}
                </ul>
                <FieldError message={error} />
                <form onSubmit={create} className="flex flex-wrap items-end gap-3">
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="role-name">Rol nuevo</Label>
                        <Input id="role-name" required maxLength={60} placeholder="Diseñador" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} />
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="role-copy">Empieza con los permisos de</Label>
                        <Select id="role-copy" value={form.data.copy_from} onChange={(e) => form.setData('copy_from', e.target.value)}>
                            <option value="">Ninguno</option>
                            {roles.map((r) => <option key={r} value={r}>{labels[r]}</option>)}
                        </Select>
                    </div>
                    <Button type="submit" disabled={form.processing}><Plus /> Crear rol</Button>
                </form>
                <FieldError message={form.errors.label} />
            </CardContent>
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="¿Borrar este rol?"
                description={`Se borra «${deleting ? labels[deleting] : ''}». Solo se puede si nadie lo tiene.`}
                confirmLabel="Borrar rol"
                destructive
                onConfirm={() => {
                    router.delete(`/admin/roles/${deleting}`, { preserveScroll: true, preserveState: true, onStart: () => setError(undefined), onError: (e) => setError(e.role), onFinish: () => setDeleting(null) });
                }}
            />
        </Card>
    );
}
