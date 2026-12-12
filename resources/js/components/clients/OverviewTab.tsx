import { Link } from '@inertiajs/react';
import { AlertTriangle, ExternalLink, FileStack, Globe, KanbanSquare, Link2, Mail, MapPin, MessageCircle, Phone, Receipt, UserRound, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { AssetLink } from '@/components/clients/BrandPanel';
import { ContentStatusBadge } from '@/components/content/ContentStatusBadge';
import { InvoiceStatusBadge } from '@/components/status-badge';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import type { ClientDetail } from '@/types';

export interface Overview {
    /** null: sin permiso de finanzas o sin cobros pendientes. */
    next_invoice: { number: string; description: string; amount_label: string; due_date: string; status: string } | null;
    /** null: sin permiso de contenido. */
    tasks: { total: number; items: { id: number; title: string; column: string; due_date: string | null; overdue: boolean; assignees: string[] }[] } | null;
    grids: { id: number; title: string; month_label: string; status: string }[] | null;
}

const shortDate = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('es-AR', { day: 'numeric', month: 'short' });

function Block({ icon: Icon, title, href, linkLabel, children }: { icon: LucideIcon; title: string; href?: string; linkLabel?: string; children: ReactNode }) {
    return (
        <Card className="flex min-w-0 flex-col overflow-hidden">
            <div className="flex items-center gap-2 border-b px-5 py-3">
                <span className="grid size-7 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground"><Icon className="size-4" /></span>
                <h3 className="min-w-0 flex-1 font-display text-sm font-bold">{title}</h3>
                {href && <Link href={href} className="shrink-0 text-xs font-medium text-primary hover:underline">{linkLabel}</Link>}
            </div>
            {children}
        </Card>
    );
}

const Empty = ({ children }: { children: ReactNode }) => <p className="px-5 py-6 text-center text-sm text-muted-foreground">{children}</p>;

interface Props {
    client: ClientDetail;
    overview: Overview;
    /** null: sin permiso de contenido. */
    links: AssetLink[] | null;
    canFinance: boolean;
}

export function OverviewTab({ client, overview, links, canFinance }: Props) {
    const { next_invoice: invoice, tasks, grids } = overview;
    const base = `/clientes/${client.id}`;
    const wa = (client.whatsapp ?? '').replace(/\D/g, '');

    const quick = [
        client.website && { key: 'web', label: 'Sitio web', href: client.website, Icon: Globe },
        ...(links ?? []).filter((l) => l.url).slice(0, 6).map((l) => ({ key: `l${l.id}`, label: l.label, href: l.url!, Icon: Link2 })),
    ].filter(Boolean) as { key: string; label: string; href: string; Icon: LucideIcon }[];

    const contact = [
        client.contact_name && { Icon: UserRound, text: client.contact_name },
        client.email && { Icon: Mail, text: client.email, href: `mailto:${client.email}` },
        client.phone && { Icon: Phone, text: client.phone, href: `tel:${client.phone}` },
        wa && { Icon: MessageCircle, text: client.whatsapp!, href: `https://wa.me/${wa}` },
        (client.address || client.city) && { Icon: MapPin, text: [client.address, client.city].filter(Boolean).join(', ') },
    ].filter(Boolean) as { Icon: LucideIcon; text: string; href?: string }[];

    return (
        <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
            {canFinance && (
                <Block icon={Receipt} title="Próximo cobro pendiente" href={`/cobros?client=${client.id}`} linkLabel="Ver cobros">
                    {invoice === null ? (
                        <Empty>No hay cobros pendientes.</Empty>
                    ) : (
                        <div className={cn('flex flex-wrap items-center justify-between gap-3 px-5 py-4', invoice.status === 'vencida' && 'bg-danger/5')}>
                            <div className="min-w-0">
                                <p className="break-words text-sm font-medium">{invoice.description}</p>
                                <p className="mt-0.5 text-xs text-muted-foreground"><span className="tabular-nums">{invoice.number}</span> · vence el {shortDate(invoice.due_date)}</p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <InvoiceStatusBadge status={invoice.status} />
                                <p className="font-display text-lg font-extrabold tabular-nums">{invoice.amount_label}</p>
                            </div>
                        </div>
                    )}
                </Block>
            )}

            {tasks !== null && (
                <Block icon={KanbanSquare} title={`Tareas abiertas (${tasks.total})`} href={`${base}/tablero`} linkLabel="Ir al tablero">
                    {tasks.items.length === 0 ? (
                        <Empty>No hay tareas pendientes.</Empty>
                    ) : (
                        <ul className="divide-y">
                            {tasks.items.map((t) => (
                                <li key={t.id}>
                                    <Link href={`${base}/tablero`} className="flex items-center gap-3 px-5 py-2.5 transition-colors hover:bg-muted/50">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">{t.title}</p>
                                            <p className="truncate text-xs text-muted-foreground">{[t.column, t.assignees.join(', ')].filter(Boolean).join(' · ')}</p>
                                        </div>
                                        {t.due_date && (
                                            <span className={cn('inline-flex shrink-0 items-center gap-1 text-xs tabular-nums', t.overdue ? 'font-semibold text-danger' : 'text-muted-foreground')}>
                                                {t.overdue && <AlertTriangle className="size-3.5" aria-label="Vencida" />}
                                                {shortDate(t.due_date)}
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Block>
            )}

            {grids !== null && (
                <Block icon={FileStack} title="Calendarios de contenido" href={`${base}/contenido`} linkLabel="Ver todos">
                    {grids.length === 0 ? (
                        <Empty>Todavía no hay calendarios cargados.</Empty>
                    ) : (
                        <ul className="divide-y">
                            {grids.map((g) => (
                                <li key={g.id}>
                                    <Link href={`${base}/contenido`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 transition-colors hover:bg-muted/50">
                                        <div className="min-w-0 flex-1 basis-40">
                                            <p className="truncate text-sm font-medium">{g.month_label}</p>
                                            <p className="truncate text-xs text-muted-foreground">{g.title}</p>
                                        </div>
                                        <ContentStatusBadge status={g.status} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Block>
            )}

            {quick.length > 0 && (
                <Block icon={Link2} title="Accesos rápidos">
                    <ul className="flex flex-wrap gap-2 p-4">
                        {quick.map(({ key, label, href, Icon }) => (
                            <li key={key} className="min-w-0 max-w-full">
                                <a href={href} target="_blank" rel="noopener noreferrer" className="inline-flex max-w-full items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors hover:border-primary hover:text-primary">
                                    <Icon className="size-4 shrink-0" />
                                    <span className="truncate">{label}</span>
                                    <ExternalLink className="size-3.5 shrink-0 text-muted-foreground" />
                                </a>
                            </li>
                        ))}
                    </ul>
                </Block>
            )}

            <Block icon={Phone} title="Contacto">
                {contact.length === 0 ? (
                    <Empty>Sin datos de contacto.</Empty>
                ) : (
                    <ul className="flex flex-col gap-2.5 px-5 py-4">
                        {contact.map(({ Icon, text, href }, i) => (
                            <li key={i} className="flex items-start gap-2.5 text-sm">
                                <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                {href ? <a href={href} className="min-w-0 break-all text-primary hover:underline">{text}</a> : <span className="min-w-0 break-words">{text}</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </Block>
        </div>
    );
}
