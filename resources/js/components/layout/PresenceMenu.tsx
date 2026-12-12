import axios from 'axios';
import { Clock, MapPin, Moon, UsersRound } from 'lucide-react';
import { useEffect, useRef, useState, type CSSProperties } from 'react';
import { toast } from 'sonner';
import { Avatar } from '@/components/avatar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import { playChime, setSoundEnabled, soundEnabled } from '@/lib/sound';
import { timeAgo } from '@/lib/theme';
import { cn } from '@/lib/utils';

type State = 'active' | 'away' | 'offline';

interface Member {
    id: number;
    name: string;
    job_title: string | null;
    state: State;
    online: boolean;
    last_seen_at: string | null;
    last_active_at: string | null;
    location: { label: string; timezone: string; map_url: string; at: string | null } | null;
}

type PresenceResponse = { users: Member[]; me: number; can_see_team?: boolean };

const POP_KEY = 'laia.presence.pop';
const BEAT_VISIBLE_MS = 25_000;
const BEAT_HIDDEN_MS = 55_000;
const IDLE_MS = 180_000;
const GEO_REFRESH_MS = 6 * 60 * 60 * 1000;

const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/** POST que sobrevive al cierre de la pestaña (fetch con keepalive). */
function postOnClose(url: string, body: Record<string, unknown> = {}) {
    try {
        void fetch(url, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
        });
    } catch {
        // si el navegador no lo permite, el latido vence solo
    }
}

/**
 * Presencia real. Cada pestaña informa si la persona está *usándola* (pestaña a la vista, ventana en foco y con
 * un clic, tecla o toque reciente) o solo la tiene abierta. Al cerrar la pestaña avisa al instante.
 */
function usePresence(pop: boolean) {
    const [members, setMembers] = useState<Member[]>([]);
    const [me, setMe] = useState<number | null>(null);
    const [canSeeTeam, setCanSeeTeam] = useState(false);
    const known = useRef<Map<number, boolean> | null>(null);
    const popRef = useRef(pop);
    popRef.current = pop;
    const lastActivity = useRef(Date.now());
    const wasIdle = useRef(false);
    const refreshRef = useRef<() => void>(() => {});

    useEffect(() => {
        let stopped = false;
        let timer: ReturnType<typeof setTimeout> | undefined;

        const isActive = () => !document.hidden && document.hasFocus() && Date.now() - lastActivity.current < IDLE_MS;

        const tick = async () => {
            clearTimeout(timer);
            try {
                const active = isActive();
                wasIdle.current = !active;
                // En «Ver como» el latido se rechaza (es solo lectura): ahí solo se consulta la lista.
                const res = await axios.post<PresenceResponse>('/presencia/latido', { active }).catch(() => axios.get<PresenceResponse>('/presencia'));
                if (stopped) return;
                const { users, me: myId, can_see_team } = res.data;
                setCanSeeTeam(Boolean(can_see_team));
                if (known.current && popRef.current) {
                    users
                        .filter((u) => u.id !== myId && u.online && known.current!.get(u.id) === false)
                        .forEach((u) => {
                            playChime();
                            toast(`${u.name} se conectó`, {
                                description: u.job_title ?? undefined,
                                icon: <span className="size-2.5 rounded-full bg-success" />,
                                duration: 5000,
                            });
                        });
                }
                known.current = new Map(users.map((u) => [u.id, u.online]));
                setMembers(users);
                setMe(myId);
                void refreshLocation(users.find((u) => u.id === myId));
            } catch {
                // Sin conexión: se reintenta en el próximo ciclo.
            } finally {
                if (!stopped) timer = setTimeout(tick, document.hidden ? BEAT_HIDDEN_MS : BEAT_VISIBLE_MS);
            }
        };
        refreshRef.current = () => void tick();

        // Si ya dio permiso y la ubicación quedó vieja, la renueva en silencio (nunca vuelve a pedir permiso).
        const refreshLocation = async (mine?: Member) => {
            if (!mine?.location || !('geolocation' in navigator)) return;
            const age = mine.location.at ? Date.now() - new Date(mine.location.at).getTime() : Infinity;
            if (age < GEO_REFRESH_MS) return;
            try {
                const perm = await navigator.permissions?.query({ name: 'geolocation' as PermissionName });
                if (perm?.state !== 'granted') return;
                navigator.geolocation.getCurrentPosition(
                    (pos) => void axios.put('/perfil/ubicacion', { lat: pos.coords.latitude, lng: pos.coords.longitude, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone }).catch(() => undefined),
                    () => undefined,
                    { maximumAge: 600_000, timeout: 8000 },
                );
            } catch {
                // sin API de permisos: no se toca
            }
        };

        let lastMove = 0;
        const onActivity = (e: Event) => {
            const now = Date.now();
            if (e.type === 'mousemove' && now - lastMove < 1000) return;
            lastMove = now;
            lastActivity.current = now;
            // Pasó de ausente a activo: se informa enseguida en vez de esperar al próximo latido.
            if (wasIdle.current && isActive()) {
                wasIdle.current = false;
                void tick();
            }
        };
        const onVisibility = () => {
            if (document.hidden) postOnClose('/presencia/latido', { active: false });
            else void tick();
        };
        const onPageHide = (e: PageTransitionEvent) => {
            if (!e.persisted) postOnClose('/presencia/salida');
        };

        void tick();
        const events = ['pointerdown', 'keydown', 'touchstart', 'wheel', 'mousemove', 'scroll'] as const;
        events.forEach((ev) => window.addEventListener(ev, onActivity, { passive: true }));
        window.addEventListener('focus', onActivity);
        window.addEventListener('blur', onVisibility);
        document.addEventListener('visibilitychange', onVisibility);
        window.addEventListener('pagehide', onPageHide);
        return () => {
            stopped = true;
            clearTimeout(timer);
            events.forEach((ev) => window.removeEventListener(ev, onActivity));
            window.removeEventListener('focus', onActivity);
            window.removeEventListener('blur', onVisibility);
            document.removeEventListener('visibilitychange', onVisibility);
            window.removeEventListener('pagehide', onPageHide);
        };
    }, []);

    return { members, me, canSeeTeam, refresh: () => refreshRef.current() };
}

const STATE_META: Record<State, { label: string; dot: string }> = {
    active: { label: 'Activos ahora', dot: 'bg-success' },
    away: { label: 'Ausentes', dot: 'bg-warning' },
    offline: { label: 'Desconectados', dot: 'bg-muted-foreground/40' },
};

function idleLabel(m: Member): string {
    if (m.last_active_at) return `Sin actividad ${timeAgo(m.last_active_at).replace(/^hace /, 'hace ')}`;
    return 'Con la app abierta';
}

function localTime(tz: string): string | null {
    try {
        return new Intl.DateTimeFormat('es-AR', { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date());
    } catch {
        return null;
    }
}

function StatusDot({ state, className }: { state: State; className?: string }) {
    return (
        <span className={cn('absolute grid size-3.5 place-items-center rounded-full ring-2 ring-popover', STATE_META[state].dot, className)}>
            {state === 'active' && <span className="absolute inline-flex size-full animate-ping rounded-full bg-success/50" />}
            {state === 'away' && <Moon className="relative size-2 fill-white text-white" />}
        </span>
    );
}

function Row({ m, me, index }: { m: Member; me: number | null; index: number }) {
    const time = m.location ? localTime(m.location.timezone) : null;
    return (
        <li className="anim-rise px-4 py-2.5 transition-colors hover:bg-muted/60" style={{ '--i': Math.min(index, 8) } as CSSProperties}>
            <div className={cn('flex items-center gap-3', m.state === 'offline' && 'opacity-70')}>
                <span className="relative shrink-0">
                    <Avatar name={m.name} className="size-9 text-xs" />
                    <StatusDot state={m.state} className="-bottom-0.5 -right-0.5" />
                </span>
                <span className="min-w-0 flex-1 leading-tight">
                    <span className="block truncate text-sm font-medium">
                        {m.name}
                        {m.id === me && <span className="font-normal text-muted-foreground"> (vos)</span>}
                    </span>
                    <span className="mt-0.5 flex items-center gap-1 truncate text-xs text-muted-foreground">
                        {m.state === 'active' && (m.job_title ?? 'Trabajando ahora')}
                        {m.state === 'away' && (
                            <>
                                <Clock className="size-3 shrink-0" /> {idleLabel(m)}
                            </>
                        )}
                        {m.state === 'offline' && (m.last_seen_at ? `Visto ${timeAgo(m.last_seen_at)}` : 'Sin conexión reciente')}
                    </span>
                </span>
            </div>
            {m.location && (
                <a
                    href={m.location.map_url}
                    target="_blank"
                    rel="noreferrer noopener"
                    className="mt-1.5 ml-12 inline-flex max-w-[calc(100%-3rem)] items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-[11px] text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    title="Ubicación aproximada (≈1 km). Abrir en el mapa"
                >
                    <MapPin className="size-3 shrink-0 text-primary" />
                    <span className="truncate">{m.location.label}</span>
                    {time && <span className="shrink-0 tabular-nums">· {time} h</span>}
                </a>
            )}
        </li>
    );
}

export function PresenceMenu() {
    const [pop, setPop] = useState(() => {
        try {
            return localStorage.getItem(POP_KEY) !== 'off';
        } catch {
            return true;
        }
    });
    const [sound, setSound] = useState(soundEnabled);
    const { members, me, canSeeTeam, refresh } = usePresence(pop);

    useEffect(() => {
        const sync = () => setSound(soundEnabled());
        window.addEventListener('laia:sound', sync);
        return () => window.removeEventListener('laia:sound', sync);
    }, []);

    const by = (s: State) => members.filter((m) => m.state === s);
    const active = by('active');
    const away = by('away');
    const offline = by('offline');

    const togglePop = (on: boolean) => {
        setPop(on);
        try {
            localStorage.setItem(POP_KEY, on ? 'on' : 'off');
        } catch {
            // la preferencia vale hasta recargar
        }
    };

    // Sin el permiso employees.presence solo se informa el propio latido: no hay panel del equipo.
    if (!canSeeTeam || members.length === 0) return null;

    let i = 0;
    const sections = ([['active', active], ['away', away], ['offline', offline]] as [State, Member[]][]).filter(([, list]) => list.length > 0);

    return (
        <Popover onOpenChange={(o) => o && refresh()}>
            <PopoverTrigger className={triggerClass} aria-label={`Equipo: ${active.length} activos, ${away.length} ausentes`}>
                <UsersRound className="size-[18px]" />
                {active.length > 0 && (
                    <span className="absolute -right-0.5 -top-0.5 grid min-w-[18px] place-items-center rounded-full bg-success px-1 text-[10px] font-bold leading-[18px] text-white ring-2 ring-background">{active.length}</span>
                )}
            </PopoverTrigger>
            <PopoverContent className="w-[min(24rem,calc(100vw-1.5rem))] overflow-hidden p-0">
                <div className="relative overflow-hidden bg-gradient-to-br from-navy to-[#22389a] px-4 py-3.5 text-white">
                    <span aria-hidden className="pointer-events-none absolute -right-8 -top-10 size-28 rounded-full bg-sky/20 blur-2xl" />
                    <p className="relative font-display text-sm font-semibold">Equipo</p>
                    <p className="relative mt-0.5 text-xs text-white/75">
                        {active.length} {active.length === 1 ? 'activo' : 'activos'}
                        {away.length > 0 && ` · ${away.length} ${away.length === 1 ? 'ausente' : 'ausentes'}`}
                        {` · ${offline.length} ${offline.length === 1 ? 'desconectado' : 'desconectados'}`}
                    </p>
                    <div className="relative mt-3 flex h-1.5 gap-0.5 overflow-hidden rounded-full bg-white/15" aria-hidden>
                        <span className="bg-success transition-all duration-500" style={{ width: `${(active.length / members.length) * 100}%` }} />
                        <span className="bg-warning transition-all duration-500" style={{ width: `${(away.length / members.length) * 100}%` }} />
                    </div>
                </div>

                <div className="max-h-[22rem] overflow-y-auto">
                    {sections.map(([state, list]) => (
                        <section key={state}>
                            <h3 className="sticky top-0 z-10 flex items-center gap-2 bg-popover/95 px-4 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground backdrop-blur">
                                <span className={cn('size-1.5 rounded-full', STATE_META[state].dot)} /> {STATE_META[state].label}
                                <span className="font-normal tabular-nums">{list.length}</span>
                            </h3>
                            <ul>
                                {list.map((m) => (
                                    <Row key={m.id} m={m} me={me} index={i++} />
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>

                <div className="divide-y border-t bg-muted/40">
                    <label className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                        Avisarme cuando alguien se conecte
                        <Switch checked={pop} onCheckedChange={togglePop} />
                    </label>
                    <label className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                        Sonido de mensajes y avisos
                        <Switch checked={sound} onCheckedChange={(on) => { setSound(on); setSoundEnabled(on); }} />
                    </label>
                </div>
            </PopoverContent>
        </Popover>
    );
}

const triggerClass =
    'relative grid size-9 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-muted data-[state=open]:text-foreground';
