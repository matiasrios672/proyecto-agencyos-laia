<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\ContentGrid;
use App\Models\User;

/**
 * Ver = content.view · subir = content.upload · estado = content.status · compartir = content.share · borrar = content.delete.
 * En ambos casos el cliente tiene que ser visible para el usuario (un empleado solo ve los que tiene asignados).
 */
class ContentGridPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('content.view');
    }

    public function view(User $user, ContentGrid $grid): bool
    {
        return $grid->client !== null && $this->viewForClient($user, $grid->client);
    }

    public function updateStatus(User $user, ContentGrid $grid): bool
    {
        return $grid->client !== null && $user->can('content.status') && $user->can('view', $grid->client);
    }

    public function share(User $user, ContentGrid $grid): bool
    {
        return $grid->client !== null && $user->can('content.share') && $user->can('view', $grid->client);
    }

    public function delete(User $user, ContentGrid $grid): bool
    {
        return $grid->client !== null && $user->can('content.delete') && $user->can('view', $grid->client);
    }

    /** Alguna acción sobre el calendario (para mostrar los controles en la pantalla). */
    public function manage(User $user, ContentGrid $grid): bool
    {
        return $this->updateStatus($user, $grid) || $this->share($user, $grid) || $this->delete($user, $grid);
    }

    public function viewForClient(User $user, Client $client): bool
    {
        return $user->can('content.view') && $user->can('view', $client);
    }

    /** Subir un calendario nuevo al cliente. */
    public function manageForClient(User $user, Client $client): bool
    {
        return $user->can('content.upload') && $user->can('view', $client);
    }
}
