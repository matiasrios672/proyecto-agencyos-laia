<?php

namespace App\Policies;

use App\Models\CatalogService;
use App\Models\User;

class CatalogServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('catalog.view');
    }

    public function create(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function update(User $user, CatalogService $service): bool
    {
        return $user->can('catalog.manage');
    }

    public function delete(User $user, CatalogService $service): bool
    {
        return $user->can('catalog.manage');
    }
}
