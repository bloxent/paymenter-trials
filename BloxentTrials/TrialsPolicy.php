<?php

namespace Paymenter\Extensions\Others\BloxentTrials;

use App\Models\User;
use App\Policies\BasePolicy;
use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;

class TrialsPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxtrials.view');
    }

    public function view(User $user, Model $one): bool
    {
        return $user->hasPermission('admin.bxtrials.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxtrials.update');
    }

    public function update(User $user, Model $one): bool
    {
        return $user->hasPermission('admin.bxtrials.update');
    }

    /** An offer somebody has taken is turned off instead, or its trials would never end. */
    public function delete(User $user, Model $one): bool
    {
        return $one instanceof Offer && ! $one->takes()->exists() && $user->hasPermission('admin.bxtrials.update');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
