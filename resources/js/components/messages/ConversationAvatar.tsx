import { Building2, UsersRound } from 'lucide-react';
import { Avatar } from '@/components/avatar';
import { cn } from '@/lib/utils';
import type { ConversationType } from './types';

/** Ícono de una conversación: persona (chat), grupo o cliente (hilo). */
export function ConversationAvatar({ type, title, className }: { type: ConversationType; title: string; className?: string }) {
    if (type === 'direct') return <Avatar name={title} className={cn('shrink-0', className)} />;
    const Icon = type === 'group' ? UsersRound : Building2;

    return (
        <span aria-hidden="true" className={cn('grid size-9 shrink-0 place-items-center rounded-full bg-accent text-accent-foreground', className)}>
            <Icon className="size-4" />
        </span>
    );
}
