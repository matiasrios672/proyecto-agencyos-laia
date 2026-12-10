<?php

namespace App\Actions\Messaging;

use App\Events\InboxUpdated;
use App\Events\MessageDeleted;
use App\Models\Message;
use App\Models\User;
use App\Support\Messaging\Attachments;

class DeleteMessage
{
    public function __construct(private readonly Attachments $attachments) {}

    public function handle(Message $message, User $author): void
    {
        $conversation = $message->conversation;
        $paths = $message->attachments()->pluck('path')->all();
        $message->delete();
        // Los archivos y las reacciones se borran de verdad: eliminar un mensaje le quita el acceso a todos.
        $message->attachments()->delete();
        $message->reactions()->delete();
        $this->attachments->delete($paths);

        // El evento solo lleva ids: el contenido eliminado no vuelve a viajar.
        event(new MessageDeleted($conversation->id, $message->id, $conversation->channelName()));
        foreach ($conversation->eligibleUsers()->reject(fn (User $u) => $u->is($author)) as $recipient) {
            event(new InboxUpdated($recipient->id, $conversation->id));
        }
    }
}
