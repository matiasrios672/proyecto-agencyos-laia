<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\User;
use App\Support\Push;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aviso push por un mensaje nuevo de chat. No crea aviso en la campana (la bandeja ya tiene su contador).
 * Los mencionados quedan afuera: reciben «Te mencionaron». Respeta la categoría «Menciones y mensajes».
 */
class PushNewMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $messageId) {}

    public function handle(): void
    {
        $message = Message::with(['user', 'conversation'])->find($this->messageId);
        if ($message === null) {
            return; // se borró antes de salir
        }

        $conversation = $message->conversation;
        $author = $message->user->name;
        $title = match (true) {
            $conversation->isGroup() => "{$author} en {$conversation->name}",
            $conversation->isThread() => "{$author} en ".($conversation->subject()?->displayName() ?? 'un cliente'),
            default => $author,
        };
        $preview = Str::of($message->body)->replaceMatches('/\s+/u', ' ')->trim()->limit(140)->toString();

        foreach ($this->recipients($message) as $user) {
            Push::send($user, [
                'title' => $title,
                'body' => $preview !== '' ? $preview : 'Envió un archivo.',
                'url' => "/mensajes?c={$conversation->id}",
                'tag' => "chat-{$conversation->id}",
                'badge' => false,
            ], 'mensajes');
        }
    }

    /**
     * En chats y grupos, sus miembros. En el hilo de un cliente, solo el equipo asignado y quienes ya lo abrieron
     * (no toda persona que podría verlo).
     *
     * @return Collection<int, User>
     */
    private function recipients(Message $message): Collection
    {
        $conversation = $message->conversation;
        $users = $conversation->eligibleUsers();

        if ($conversation->isThread()) {
            $involved = $conversation->participants()->pluck('users.id')
                ->merge($conversation->subject()?->users()->pluck('users.id') ?? []);
            $users = $users->whereIn('id', $involved->all());
        }

        return $users->whereNotIn('id', [$message->user_id, ...($message->mentions ?? [])])->values();
    }
}
