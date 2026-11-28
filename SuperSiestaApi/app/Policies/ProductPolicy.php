<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Product;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->roles()->where('role', 'admin')->exists();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->roles()->where('role', 'admin')->exists();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->roles()->where('role', 'admin')->exists();
    }

    public function reorder(User $user): bool
    {
        return $user->roles()->where('role', 'admin')->exists();
    }
}
