<?php

namespace App\Actions\Messaging;

use App\Events\InboxUpdated;
use App\Models\Conversation;
use App\Models\User;

class MarkConversationRead
{
    public function handle(Conversation $conversation, User $user, bool $notify = true): void
    {
        $lastId = (int) $conversation->messages()->withTrashed()->max('id');

        $read = ['last_read_at' => now(), 'last_read_message_id' => $lastId ?: null];

        // En los hilos los participantes son implícitos: la fila de lectura se crea la primera vez que alguien lo abre.
        // En chats y grupos la fila ES la membresía: solo se actualiza (un pedido atrasado no puede volver a meter a nadie).
        if ($conversation->isThread()) {
            $conversation->participants()->syncWithoutDetaching([$user->id => $read]);
        } else {
            $conversation->participants()->updateExistingPivot($user->id, $read);
        }

        // Avisa a las demás pestañas de la misma persona para que actualicen sus contadores.
        if ($notify) {
            event(new InboxUpdated($user->id, $conversation->id));
        }
    }
}
