<?php

namespace App\Policies;

use App\Models\Ad;
use App\Models\User;

/**
 * A ad may only be viewed or changed by the user who owns it.
 */
class AdPolicy
{
    public function view(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    public function update(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    public function delete(User $user, Ad $ad): bool
    {
        return $this->owns($user, $ad);
    }

    private function owns(User $user, Ad $ad): bool
    {
        return $ad->user_id !== null && hash_equals((string) $ad->user_id, (string) $user->id);
    }
}
