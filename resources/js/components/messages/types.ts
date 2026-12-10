export interface ChatUser {
    id: number;
    name: string;
    job_title: string | null;
}

export const REACTIONS = {
    like: { emoji: '👍', label: 'Me gusta' },
    love: { emoji: '❤️', label: 'Me encanta' },
    laugh: { emoji: '😂', label: 'Me divierte' },
    wow: { emoji: '😮', label: 'Me sorprende' },
    sad: { emoji: '😢', label: 'Me entristece' },
    party: { emoji: '🎉', label: 'Festejo' },
} as const;

export type ReactionKey = keyof typeof REACTIONS;

export interface ReactionDto {
    key: ReactionKey;
    users: { id: number; name: string }[];
}

export interface AttachmentDto {
    id: number;
    name: string;
    size: number;
    is_image: boolean;
    width: number | null;
    height: number | null;
    /** Ruta autorizada: el servidor vuelve a comprobar el acceso en cada descarga. */
    url: string;
}

export interface QuoteDto {
    id: number;
    author: string;
    /** null cuando el mensaje citado fue eliminado. */
    preview: string | null;
    deleted: boolean;
}

export interface MessageDto {
    id: number;
    conversation_id: number;
    user: { id: number; name: string };
    /** null cuando el mensaje fue eliminado (el servidor no entrega su contenido). */
    body: string | null;
    deleted: boolean;
    mentions: { id: number; name: string }[];
    edited: boolean;
    created_at: string;
    reply_to: QuoteDto | null;
    reactions: ReactionDto[];
    attachments: AttachmentDto[];
}

export type ConversationType = 'direct' | 'thread' | 'group';

export interface ConversationDto {
    id: number;
    type: ConversationType;
    title: string;
    /** Nombre del canal privado de tiempo real (en los grupos cambia cuando alguien sale). */
    channel: string;
    subject: { type: string; id: number; name: string; url: string } | null;
    other: { id: number; name: string; job_title: string | null; active: boolean; read_id: number | null } | null;
    last: { preview: string; author: string | null; mine: boolean; at: string } | null;
    last_message_at: string | null;
    unread: number;
    /** Solo grupos, y solo en el detalle. */
    admin_id?: number | null;
    can_manage?: boolean;
    members?: ChatUser[];
}

export const MAX_MESSAGE_LENGTH = 4000;

/** Mismos límites que App\Support\Messaging\Attachments (el servidor es el que manda). */
export const MAX_FILES = 5;
export const MAX_FILE_BYTES = 10 * 1024 * 1024;
export const MAX_TOTAL_BYTES = 25 * 1024 * 1024;
export const ACCEPTED_FILES = 'image/jpeg,image/png,image/webp,image/gif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv,.zip';
