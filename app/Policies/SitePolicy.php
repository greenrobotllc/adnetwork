<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

/**
 * A site may only be viewed or changed by the user who owns it.
 */
class SitePolicy
{
    public function view(User $user, Site $site): bool
    {
        return $this->owns($user, $site);
    }

    public function update(User $user, Site $site): bool
    {
        return $this->owns($user, $site);
    }

    public function delete(User $user, Site $site): bool
    {
        return $this->owns($user, $site);
    }

    private function owns(User $user, Site $site): bool
    {
        return $site->user_id !== null && hash_equals((string) $site->user_id, (string) $user->id);
    }
}
