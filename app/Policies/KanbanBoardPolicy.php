<?php

namespace App\Policies;

use App\Models\KanbanBoard;
use App\Models\User;

/** Autorización del tablero de un cliente (y de sus tarjetas): siempre depende de que el cliente sea visible para el usuario. */
class KanbanBoardPolicy
{
    /** Ver el tablero: content.view + cliente visible (asignado, o clients.view_all). */
    public function view(User $user, KanbanBoard $board): bool
    {
        return $user->can('content.view') && $user->can('view', $board->client);
    }

    /** Crear tarjetas: tasks.create + cliente visible. */
    public function createCard(User $user, KanbanBoard $board): bool
    {
        return $user->can('tasks.create') && $user->can('view', $board->client);
    }

    /** Editar, asignar y mover tarjetas: tasks.edit + cliente visible. */
    public function editCard(User $user, KanbanBoard $board): bool
    {
        return $user->can('tasks.edit') && $user->can('view', $board->client);
    }

    public function deleteCard(User $user, KanbanBoard $board): bool
    {
        return $user->can('tasks.delete') && $user->can('view', $board->client);
    }

    /** Alguna acción de escritura sobre el tablero (para mostrar los controles en la pantalla). */
    public function manage(User $user, KanbanBoard $board): bool
    {
        return $this->createCard($user, $board) || $this->editCard($user, $board) || $this->deleteCard($user, $board);
    }
}
