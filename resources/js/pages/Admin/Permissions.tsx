import { router } from '@inertiajs/react';
import axios from 'axios';
// axios envía el token XSRF automáticamente desde la cookie de Laravel.
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { RolesCard } from '@/components/admin/RolesCard';
import { Badge } from '@/components/ui/badge';
import { Search } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout';
import { timeAgo } from '@/lib/theme';
import { cn } from '@/lib/utils';

interface UserRow {
    id: number;
    name: string;
    role: string | null;
    direct: string[];
    inherited: string[];
}

interface Props {
    catalog: Record<string, Record<string, string>>;
    roles: Record<string, string[]>;
    roleLabels: Record<string, string>;
    baseRoles: string[];
    users: UserRow[];
    dependencies: Record<string, string[]>;
    presets: { key: string; label: string; description: string; permissions: string[] }[];
    history: { id: number; text: string; by: string | null; at: string }[];
    /** Permisos que quien mira puede dar o quitar (el Desarrollador, todos). */
    grantable: string[];
    /** Roles que quien mira no puede modificar. */
    lockedRoles: string[];
}

type Tab = 'roles' | 'users';

export default function Permissions({ catalog, roles, baseRoles, roleLabels, users, dependencies, presets, history, grantable, lockedRoles }: Props) {
    const [tab, setTab] = useState<Tab>('roles');
    const [roleState, setRoleState] = useState(roles);
    // Al crear o borrar un rol cambian las columnas: se vuelve a tomar lo que manda el servidor.
    useEffect(() => setRoleState(roles), [roles]);
    const [userState, setUserState] = useState(users);
    const [selected, setSelected] = useState<number | null>(users[0]?.id ?? null);
    const [busy, setBusy] = useState<string | null>(null);
    const [query, setQuery] = useState('');

    const labelOf = (key: string) => Object.values(catalog).find((g) => key in g)?.[key] ?? key;
    /** Si tiene el permiso pero le falta lo que necesita para usarlo, devuelve qué le falta (alcanza con uno). */
    const missingFor = (key: string, has: string[]): string[] | null => {
        const deps = dependencies[key];
        return has.includes(key) && deps && !deps.some((d) => has.includes(d)) ? deps : null;
    };

    const applyPreset = async (u: UserRow, preset: Props['presets'][number]) => {
        setBusy(`${u.id}:preset:${preset.key}`);
        try {
            const { data } = await axios.post<{ direct: string[] }>(`/admin/permisos/usuario/${u.id}/plantilla`, { preset: preset.key });
            setUserState((st) => st.map((x) => (x.id === u.id ? { ...x, direct: data.direct } : x)));
            router.reload({ only: ['history'] });
            toast.success(`Plantilla «${preset.label}» aplicada a ${u.name}.`);
        } catch {
            toast.error('No se pudo aplicar la plantilla.');
        } finally {
            setBusy(null);
        }
    };

    // Filtro por texto: nombre del permiso, clave o grupo. Los grupos sin coincidencias se ocultan.
    const needle = query.trim().toLowerCase();
    const filtered = Object.entries(catalog)
        .map(([group, perms]) => [group, Object.entries(perms).filter(([key, label]) => !needle || `${group} ${key} ${label}`.toLowerCase().includes(needle))] as const)
        .filter(([, rows]) => rows.length > 0);

    const toggleGroup = async (role: string, group: string, enabled: boolean) => {
        const keys = Object.keys(catalog[group]);
        const prev = roleState;
        setRoleState({ ...roleState, [role]: enabled ? Array.from(new Set([...roleState[role], ...keys])) : roleState[role].filter((p) => !keys.includes(p)) });
        setBusy(`${role}:group:${group}`);
        try {
            await axios.post('/admin/permisos/rol/grupo', { role, group, enabled });
            router.reload({ only: ['users'] });
        } catch {
            setRoleState(prev);
            toast.error('No se pudo guardar el grupo de permisos.');
        } finally {
            setBusy(null);
        }
    };

    const toggleRole = async (role: string, permission: string, enabled: boolean) => {
        const prev = roleState;
        setRoleState({ ...roleState, [role]: enabled ? [...roleState[role], permission] : roleState[role].filter((p) => p !== permission) });
        setBusy(`${role}:${permission}`);
        try {
            await axios.post('/admin/permisos/rol', { role, permission, enabled });
            router.reload({ only: ['users'] });
        } catch {
            setRoleState(prev);
            toast.error('No se pudo guardar el permiso.');
        } finally {
            setBusy(null);
        }
    };

    const toggleUser = async (user: UserRow, permission: string, enabled: boolean) => {
        const prev = userState;
        setUserState((s) =>
            s.map((u) =>
                u.id !== user.id
                    ? u
                    : { ...u, direct: enabled ? [...u.direct, permission] : u.direct.filter((p) => p !== permission) },
            ),
        );
        setBusy(`${user.id}:${permission}`);
        try {
            await axios.post(`/admin/permisos/usuario/${user.id}`, { permission, enabled });
        } catch {
            setUserState(prev);
            toast.error('No se pudo guardar el permiso.');
        } finally {
            setBusy(null);
        }
    };

    const user = userState.find((u) => u.id === selected) ?? null;

    return (
        <AppLayout title="Matriz de permisos">
            <div className="mb-5 inline-flex rounded-md border bg-muted p-0.5" role="tablist">
                {(['roles', 'users'] as Tab[]).map((t) => (
                    <button
                        key={t}
                        role="tab"
                        aria-selected={tab === t}
                        onClick={() => setTab(t)}
                        className={cn(
                            'rounded px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors',
                            tab === t && 'bg-card text-foreground shadow-sm',
                        )}
                    >
                        {t === 'roles' ? 'Por rol' : 'Por usuario'}
                    </button>
                ))}
            </div>

            <div className="relative mb-4 max-w-sm">
                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    type="search"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Buscar un permiso…"
                    aria-label="Buscar un permiso"
                    className="h-9 w-full rounded-md border bg-card pl-9 pr-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                />
            </div>
            {filtered.length === 0 && <p className="mb-4 text-sm text-muted-foreground">Ningún permiso coincide con «{query}».</p>}

            {tab === 'roles' && <RolesCard roles={Object.keys(roleState)} labels={roleLabels} baseRoles={baseRoles} />}

            {tab === 'roles' && (
                <Card>
                    <CardHeader>
                        <CardTitle>Permisos por rol</CardTitle>
                        <CardDescription>El Desarrollador siempre tiene acceso total y no se puede restringir. Solo se pueden dar o quitar permisos que vos tenés; lo demás aparece bloqueado.</CardDescription>
                    </CardHeader>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-xs text-muted-foreground">
                                    <th className="px-5 py-2.5 font-medium">Permiso</th>
                                    {Object.keys(roleState).map((r) => (
                                        <th key={r} className="px-5 py-2.5 text-center font-medium">
                                            {roleLabels[r]}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {filtered.map(([group, perms]) => (
                                    <GroupRows
                                        key={group}
                                        group={group}
                                        roles={Object.keys(roleState)}
                                        total={Object.keys(catalog[group]).length}
                                        countFor={(r) => Object.keys(catalog[group]).filter((k) => roleState[r].includes(k)).length}
                                        busy={busy}
                                        locked={(r) => lockedRoles.includes(r) || !Object.keys(catalog[group]).every((k) => grantable.includes(k))}
                                        onToggle={(r, on) => toggleGroup(r, group, on)}
                                        label={(r) => roleLabels[r]}
                                    >
                                        {perms.map(([key, label]) => (
                                            <tr key={key} className="border-b last:border-0">
                                                <td className="px-5 py-2.5">
                                                    <div>{label}</div>
                                                    <code className="text-xs text-muted-foreground">{key}</code>
                                                    {Object.keys(roleState).map((r) => {
                                                        const miss = missingFor(key, roleState[r]);
                                                        return miss ? (
                                                            <p key={r} className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-warning">
                                                                <span>Para {roleLabels[r]} no sirve sin «{labelOf(miss[0])}».</span>
                                                                <button type="button" className="font-medium underline" onClick={() => toggleRole(r, miss[0], true)}>Agregar</button>
                                                            </p>
                                                        ) : null;
                                                    })}
                                                </td>
                                                {Object.keys(roleState).map((r) => (
                                                    <td key={r} className="px-5 py-2.5 text-center">
                                                        <Switch
                                                            aria-label={`${label} para ${roleLabels[r]}`}
                                                            checked={roleState[r].includes(key)}
                                                            disabled={busy === `${r}:${key}` || lockedRoles.includes(r) || !grantable.includes(key)}
                                                            onCheckedChange={(c) => toggleRole(r, key, c)}
                                                        />
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </GroupRows>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            {tab === 'users' && (
                <div className="grid gap-5 md:grid-cols-[240px_1fr]">
                    <Card className="h-fit">
                        <CardContent className="flex flex-col gap-0.5 p-2">
                            {userState.map((u) => (
                                <button
                                    key={u.id}
                                    onClick={() => setSelected(u.id)}
                                    className={cn(
                                        'flex flex-col rounded-md px-3 py-2 text-left transition-colors hover:bg-muted',
                                        selected === u.id && 'bg-accent text-accent-foreground hover:bg-accent',
                                    )}
                                >
                                    <span className="text-sm font-medium">{u.name}</span>
                                    <span className="text-xs text-muted-foreground">{u.role ? roleLabels[u.role] : 'Sin rol'}</span>
                                </button>
                            ))}
                        </CardContent>
                    </Card>

                    {user && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{user.name}</CardTitle>
                                <CardDescription>
                                    Los permisos heredados del rol se muestran como <Badge variant="primary">rol</Badge>. Activá uno
                                    extra para otorgarlo solo a esta persona.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-5">
                                <div className="rounded-lg border bg-muted/40 p-4">
                                    <p className="text-sm font-medium">Plantillas por puesto</p>
                                    <p className="mb-3 text-xs text-muted-foreground">Suman permisos a {user.name}; no le quitan ninguno. Después podés ajustar uno por uno.</p>
                                    <div className="flex flex-wrap gap-2">
                                        {presets.map((pr) => (
                                            <button
                                                key={pr.key}
                                                type="button"
                                                title={pr.description}
                                                disabled={busy === `${user.id}:preset:${pr.key}`}
                                                onClick={() => applyPreset(user, pr)}
                                                className="rounded-md border bg-card px-3 py-1.5 text-sm font-medium transition-colors hover:bg-accent disabled:opacity-50"
                                            >
                                                {pr.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                {filtered.map(([group, perms]) => (
                                    <div key={group}>
                                        <p className="mb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">{group}</p>
                                        <div className="flex flex-col divide-y rounded-md border">
                                            {perms.map(([key, label]) => {
                                                const inherited = user.inherited.includes(key);
                                                return (
                                                    <div key={key} className="flex items-center justify-between gap-3 px-4 py-2.5">
                                                        <div className="flex items-center gap-2">
                                                            <span>{label}</span>
                                                            {inherited && <Badge variant="primary">rol</Badge>}
                                                            {(() => {
                                                                const miss = missingFor(key, [...user.inherited, ...user.direct]);
                                                                return miss ? (
                                                                    <span className="flex items-center gap-1.5 text-xs text-warning">
                                                                        Necesita «{labelOf(miss[0])}».
                                                                        <button type="button" className="font-medium underline" onClick={() => toggleUser(user, miss[0], true)}>Agregar</button>
                                                                    </span>
                                                                ) : null;
                                                            })()}
                                                        </div>
                                                        <Switch
                                                            aria-label={`${label} para ${user.name}`}
                                                            checked={inherited || user.direct.includes(key)}
                                                            disabled={inherited || busy === `${user.id}:${key}` || !grantable.includes(key)}
                                                            onCheckedChange={(c) => toggleUser(user, key, c)}
                                                        />
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    )}
                </div>
            )}
            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>Últimos cambios</CardTitle>
                    <CardDescription>Quién modificó permisos y cuándo.</CardDescription>
                </CardHeader>
                <CardContent>
                    {history.length === 0 ? (
                        <p className="text-sm text-muted-foreground">Todavía no se modificó ningún permiso.</p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {history.map((h) => (
                                <li key={h.id} className="flex items-start justify-between gap-3 py-2">
                                    <span>
                                        <span className="font-medium">{h.by ?? 'Sistema'}</span> {h.text}.
                                    </span>
                                    <time className="shrink-0 text-xs text-muted-foreground">{timeAgo(h.at)}</time>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}

function GroupRows({
    group,
    roles,
    total,
    countFor,
    busy,
    locked,
    onToggle,
    label,
    children,
}: {
    group: string;
    roles: string[];
    total: number;
    countFor: (role: string) => number;
    busy: string | null;
    locked: (role: string) => boolean;
    onToggle: (role: string, on: boolean) => void;
    label: (role: string) => string;
    children: React.ReactNode;
}) {
    return (
        <>
            <tr className="bg-muted/50">
                <td className="px-5 py-1.5 text-xs font-medium uppercase tracking-wide text-muted-foreground">{group}</td>
                {roles.map((r) => {
                    const n = countFor(r);
                    return (
                        <td key={r} className="px-5 py-1.5 text-center">
                            <button
                                type="button"
                                disabled={busy === `${r}:group:${group}` || locked(r)}
                                onClick={() => onToggle(r, n < total)}
                                aria-label={`${n < total ? 'Activar' : 'Quitar'} todo ${group} para ${label(r)}`}
                                className="rounded px-2 py-0.5 text-xs font-medium text-primary hover:bg-accent disabled:opacity-50"
                            >
                                {n}/{total} · {n < total ? 'activar todo' : 'quitar todo'}
                            </button>
                        </td>
                    );
                })}
            </tr>
            {children}
        </>
    );
}
