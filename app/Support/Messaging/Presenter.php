<?php

namespace App\Support\Messaging;

use App\Models\Client;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageReaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Forma de los datos que viajan al navegador (respuestas JSON y eventos de broadcast).
 * Solo lo necesario: nunca se arrastran modelos completos.
 */
class Presenter
{
    /** @param  Collection<int, Message>|null  $batch  si se pasa, los nombres de las menciones se resuelven en una sola consulta */
    public static function message(Message $message, ?Collection $batch = null, ?array $names = null): array
    {
        $deleted = $message->trashed();
        $ids = $deleted ? [] : ($message->mentions ?? []);

        if ($names === null) {
            $names = $ids === [] ? [] : User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all();
        }

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'user' => ['id' => $message->user_id, 'name' => $message->user?->name ?? 'Usuario'],
            // Un mensaje eliminado no entrega su contenido ni sus menciones.
            'body' => $deleted ? null : $message->body,
            'deleted' => $deleted,
            'mentions' => collect($ids)->filter(fn ($id) => isset($names[$id]))->map(fn ($id) => ['id' => $id, 'name' => $names[$id]])->values()->all(),
            'edited' => ! $deleted && $message->edited_at !== null,
            'created_at' => $message->created_at->toIso8601String(),
            'reply_to' => $deleted ? null : self::quote($message->reply_to_id ? $message->replyTo : null),
            'reactions' => $deleted ? [] : self::reactions($message),
            'attachments' => $deleted ? [] : $message->attachments->map(fn (MessageAttachment $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'size' => $a->size,
                'is_image' => $a->is_image,
                'width' => $a->width,
                'height' => $a->height,
                'url' => "/mensajes/api/adjuntos/{$a->id}",
            ])->values()->all(),
        ];
    }

    /** Cita de otro mensaje: de uno eliminado solo se informa que fue eliminado, nunca su contenido. */
    private static function quote(?Message $quoted): ?array
    {
        if (! $quoted) {
            return null;
        }

        return [
            'id' => $quoted->id,
            'author' => $quoted->user?->name ?? 'Usuario',
            'preview' => $quoted->trashed() ? null : self::preview($quoted),
            'deleted' => $quoted->trashed(),
        ];
    }

    /** @return list<array{key: string, users: list<array{id: int, name: string}>}> en el orden fijo del conjunto */
    public static function reactions(Message $message): array
    {
        $by = $message->reactions->loadMissing('user')->groupBy('reaction');

        return collect(MessageReaction::TYPES)->filter(fn (string $k) => $by->has($k))
            ->map(fn (string $k) => ['key' => $k, 'users' => $by[$k]->map(fn (MessageReaction $r) => ['id' => $r->user_id, 'name' => $r->user?->name ?? 'Usuario'])->values()->all()])
            ->values()->all();
    }

    /** Texto corto de un mensaje; si es solo adjuntos, los describe. */
    public static function preview(Message $message): string
    {
        $text = Str::of($message->body)->replaceMatches('/\s+/u', ' ')->limit(90)->toString();
        if ($text !== '') {
            return $text;
        }
        $first = $message->attachments->first();

        return match (true) {
            $first === null => '',
            $first->is_image => $message->attachments->count() > 1 ? 'Fotos' : 'Foto',
            default => 'Archivo: '.Str::limit($first->name, 60),
        };
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @return list<array<string, mixed>>
     */
    public static function messages(Collection $messages): array
    {
        EloquentCollection::make($messages->all())->loadMissing(['attachments', 'reactions.user', 'replyTo.user', 'replyTo.attachments']);

        $ids = $messages->reject->trashed()->flatMap(fn (Message $m) => $m->mentions ?? [])->unique()->values()->all();
        $names = $ids === [] ? [] : User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all();

        return $messages->map(fn (Message $m) => self::message($m, null, $names))->values()->all();
    }

    /** Resumen de una conversación para la bandeja (título, contexto, último mensaje y no leídos del usuario). */
    public static function conversation(Conversation $conversation, User $viewer, ?int $unread = null, bool $detail = false): array
    {
        $other = null;
        $subject = null;

        if ($conversation->isDirect()) {
            $partner = $conversation->participants->firstWhere('id', '!=', $viewer->id) ?? $conversation->participants()->where('users.id', '!=', $viewer->id)->first();
            $other = $partner ? ['id' => $partner->id, 'name' => $partner->name, 'job_title' => $partner->job_title, 'active' => (bool) $partner->is_active,
                // Hasta qué mensaje leyó la otra persona (para las tildes de "visto").
                'read_id' => $partner->pivot?->last_read_message_id] : null;
        } elseif ($conversation->isThread() && $client = $conversation->subject()) {
            /** @var Client $client */
            $subject = ['type' => $conversation->subject_type, 'id' => $client->id, 'name' => $client->displayName(), 'url' => "/clientes/{$client->id}"];
        }

        $last = $conversation->relationLoaded('latestMessage') ? $conversation->latestMessage : $conversation->latestMessage()->with('user')->first();

        $group = [];
        if ($conversation->isGroup() && $detail) {
            $admin = $conversation->adminId();
            $group = [
                'admin_id' => $admin,
                'can_manage' => $admin === $viewer->id,
                'members' => $conversation->members()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'job_title' => $u->job_title])->all(),
            ];
        }

        return $group + [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'title' => $conversation->isGroup() ? (string) $conversation->name : ($other['name'] ?? ($subject ? "Hilo · {$subject['name']}" : 'Conversación')),
            'channel' => $conversation->channelName(),
            'subject' => $subject,
            'other' => $other,
            'last' => $last ? [
                'preview' => self::preview($last),
                'author' => $last->user?->name,
                'mine' => $last->user_id === $viewer->id,
                'at' => $last->created_at->toIso8601String(),
            ] : null,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'unread' => $unread ?? Inbox::unreadFor($viewer, [$conversation->id])[$conversation->id] ?? 0,
        ];
    }
}
