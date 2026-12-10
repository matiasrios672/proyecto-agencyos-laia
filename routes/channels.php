<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Notificaciones y pistas de bandeja: cada persona solo escucha su propio canal.
Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->is_active && $user->id === $id);

// Mensajes en vivo de una conversación: solo quien tiene acceso (misma regla que la API, no una copia distinta).
// Los grupos cambian de canal (sufijo .vN) cada vez que alguien sale: solo se autoriza el nombre vigente.
$conversation = function (User $user, int $id, int $version = 0) {
    $found = Conversation::find($id);

    return $found !== null && $found->channel_version === $version && $found->isAccessibleBy($user);
};
Broadcast::channel('conversations.{id}', $conversation);
Broadcast::channel('conversations.{id}.v{version}', $conversation);
