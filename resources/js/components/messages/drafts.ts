import type { MessageDto } from './types';

/** Lo que se estaba escribiendo en cada conversación: sobrevive a minimizar la ventana o cambiar de chat. */
export interface Draft {
    text: string;
    mentions: [string, number][];
    files: File[];
}

export const drafts = new Map<string, Draft>();
export const replies = new Map<string, MessageDto>();
