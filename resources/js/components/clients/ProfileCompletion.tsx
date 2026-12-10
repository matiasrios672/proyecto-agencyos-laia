import { CheckCircle2, ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { PendingItem } from '@/types';

/** «Perfil NN % completo»: al tocarlo muestra lo que falta, y cada dato lleva a donde se completa. */
export function ProfileCompletion({ percent, items, onPick }: { percent: number; items: PendingItem[]; onPick: (tab: string) => void }) {
    const [open, setOpen] = useState(false);
    const pill = 'inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white';

    if (items.length === 0) {
        return <span className={pill}><CheckCircle2 className="size-4" /> Perfil completo</span>;
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger className={`${pill} transition-colors hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white`}>
                <svg viewBox="0 0 36 36" className="size-4 -rotate-90" aria-hidden>
                    <circle cx="18" cy="18" r="15" fill="none" strokeWidth="6" className="stroke-white/25" />
                    <circle cx="18" cy="18" r="15" fill="none" strokeWidth="6" pathLength="100" strokeDasharray={`${percent} 100`} className="stroke-peach" />
                </svg>
                Perfil {percent} % completo
                <ChevronDown className="size-3.5" />
            </PopoverTrigger>
            <PopoverContent align="start" className="p-4">
                <p className="text-sm font-semibold">Pendiente de completar ({items.length})</p>
                <ul className="mt-3 flex flex-wrap gap-2">
                    {items.map((p) => (
                        <li key={p.key}>
                            <button
                                type="button"
                                onClick={() => { setOpen(false); onPick(p.tab); }}
                                className="rounded-full border bg-card px-3 py-1 text-left text-xs font-medium transition-colors hover:border-primary hover:text-primary"
                            >
                                {p.label} →
                            </button>
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}
