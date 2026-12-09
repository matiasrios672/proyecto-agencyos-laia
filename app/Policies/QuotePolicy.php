<?php

namespace App\Policies;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('quotes.view');
    }

    public function view(User $user, Quote $quote): bool
    {
        return $user->can('quotes.view');
    }

    public function create(User $user): bool
    {
        return $user->can('quotes.create');
    }

    public function update(User $user, Quote $quote): bool
    {
        return $user->can('quotes.edit') && $quote->isEditable();
    }

    /** Enviar por email o WhatsApp. */
    public function send(User $user, Quote $quote): bool
    {
        return $user->can('quotes.send');
    }

    /** Rechazar, aprobar y convertir en cliente. */
    public function resolve(User $user, Quote $quote): bool
    {
        return $user->can('quotes.resolve');
    }

    /** Solo los borradores se eliminan; lo enviado o aprobado queda como registro. */
    public function delete(User $user, Quote $quote): bool
    {
        return $user->can('quotes.delete') && $quote->status === QuoteStatus::Borrador;
    }
}
