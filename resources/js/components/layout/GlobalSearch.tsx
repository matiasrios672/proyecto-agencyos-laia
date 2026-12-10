import { router } from '@inertiajs/react';
import axios from 'axios';
import { Loader2, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Avatar } from '@/components/avatar';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

interface Result {
    type: string;
    label: string;
    sub: string | null;
    href: string;
    /** Solo en clientes: foto o logo (null = iniciales). */
    image?: string | null;
}

/** Búsqueda global (Ctrl+K o la lupa): clientes, leads y presupuestos. */
export function GlobalSearch() {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Result[]>([]);
    const [loading, setLoading] = useState(false);
    const [active, setActive] = useState(0);
    const seq = useRef(0);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        if (q.trim().length < 2) {
            setResults([]);
            return;
        }
        const id = ++seq.current;
        setLoading(true);
        const t = setTimeout(async () => {
            try {
                const { data } = await axios.get<{ results: Result[] }>('/buscar', { params: { q } });
                if (id === seq.current) {
                    setResults(data.results);
                    setActive(0);
                }
            } finally {
                if (id === seq.current) setLoading(false);
            }
        }, 200);
        return () => clearTimeout(t);
    }, [q]);

    const go = (r: Result) => {
        setOpen(false);
        setQ('');
        router.visit(r.href);
    };

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((a) => Math.min(a + 1, results.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
        } else if (e.key === 'Enter' && results[active]) {
            e.preventDefault();
            go(results[active]);
        }
    };

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label="Buscar (Ctrl+K)"
                className="relative grid size-9 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <Search className="size-[18px]" />
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="top-[20%] max-w-xl -translate-y-0 gap-0 p-0">
                    <DialogTitle className="sr-only">Buscar</DialogTitle>
                    <DialogDescription className="sr-only">Buscá clientes, leads y presupuestos.</DialogDescription>
                    <div className="flex items-center gap-3 border-b px-4 py-3 pr-12">
                        {loading ? <Loader2 className="size-4 animate-spin text-muted-foreground" /> : <Search className="size-4 text-muted-foreground" />}
                        <input
                            autoFocus
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            onKeyDown={onKeyDown}
                            placeholder="Buscar clientes, leads, presupuestos…"
                            aria-label="Buscar"
                            className="w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                        />
                    </div>
                    <ul className="max-h-80 overflow-y-auto p-2" role="listbox">
                        {q.trim().length >= 2 && !loading && results.length === 0 && <li className="px-3 py-6 text-center text-sm text-muted-foreground">Sin resultados.</li>}
                        {q.trim().length < 2 && <li className="px-3 py-6 text-center text-sm text-muted-foreground">Escribí al menos 2 letras.</li>}
                        {results.map((r, i) => (
                            <li key={`${r.type}-${r.href}`} role="option" aria-selected={i === active}>
                                <button
                                    type="button"
                                    onClick={() => go(r)}
                                    onMouseEnter={() => setActive(i)}
                                    className={`flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-sm ${i === active ? 'bg-muted' : ''}`}
                                >
                                    <span className="w-24 shrink-0 text-xs font-medium text-muted-foreground">{r.type}</span>
                                    {r.image !== undefined && <Avatar name={r.label} src={r.image} className="size-8 rounded-lg" />}
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{r.label}</span>
                                        {r.sub && <span className="block truncate text-xs text-muted-foreground">{r.sub}</span>}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </DialogContent>
            </Dialog>
        </>
    );
}
