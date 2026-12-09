import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

const tabs = [
    { label: 'Resumen', href: '/finanzas', anyOf: ['finance.view'] },
    { label: 'Cobros', href: '/cobros', anyOf: ['finance.view'] },
    { label: 'Cobranzas', hint: 'avisos', href: '/cobranzas', anyOf: ['finance.view'] },
    { label: 'Liquidaciones', href: '/liquidaciones', anyOf: ['payouts.view_own', 'finance.view'] },
    { label: 'Egresos', href: '/egresos', anyOf: ['finance.view'] },
];

/** Pestañas comunes de Finanzas: una sola «puerta» para Resumen, Cobros, Cobranzas (avisos), Liquidaciones y Egresos. */
export function FinanceTabs() {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const current = page.url.split('?')[0];
    const visible = tabs.filter((t) => auth!.user.is_sysadmin || t.anyOf.some((p) => auth!.permissions.includes(p)));
    if (visible.length < 2) return null;

    return (
        <nav aria-label="Secciones de Finanzas" className="-mx-4 mb-5 overflow-x-auto px-4 md:mx-0 md:px-0">
            <ul className="flex w-max gap-1 rounded-xl bg-muted p-1">
                {visible.map((t) => {
                    const active = current === t.href || current.startsWith(`${t.href}/`);
                    return (
                        <li key={t.href}>
                            <Link
                                href={t.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'block whitespace-nowrap rounded-lg px-3.5 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground',
                                    active && 'bg-card text-foreground shadow-xs',
                                )}
                            >
                                {t.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
