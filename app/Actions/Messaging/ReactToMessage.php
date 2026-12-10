<?php

namespace App\Actions\Messaging;

use App\Events\MessageReacted;
use App\Models\Message;
use App\Models\User;
use App\Support\Messaging\Presenter;
use Illuminate\Database\UniqueConstraintViolationException;

class ReactToMessage
{
    /**
     * Deja la reacción indicada (reemplaza la anterior); null la quita.
     *
     * @return list<array<string, mixed>>
     */
    public function handle(Message $message, User $user, ?string $reaction): array
    {
        $mine = $message->reactions()->where('user_id', $user->id);

        if ($reaction === null) {
            $mine->delete();
        } else {
            try {
                $message->reactions()->updateOrCreate(['user_id' => $user->id], ['reaction' => $reaction]);
            } catch (UniqueConstraintViolationException) {
                $mine->update(['reaction' => $reaction]);
            }
        }

        $reactions = Presenter::reactions($message->load('reactions.user'));
        event(new MessageReacted($message->conversation->channelName(), $message->id, $reactions));

        return $reactions;
    }
}
