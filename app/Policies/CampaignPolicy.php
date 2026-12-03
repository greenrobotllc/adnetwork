<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

/**
 * A campaign may only be viewed or changed by the user who owns it.
 */
class CampaignPolicy
{
    public function view(User $user, Campaign $campaign): bool
    {
        return $this->owns($user, $campaign);
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return $this->owns($user, $campaign);
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        return $this->owns($user, $campaign);
    }

    private function owns(User $user, Campaign $campaign): bool
    {
        return $campaign->user_id !== null && hash_equals((string) $campaign->user_id, (string) $user->id);
    }
}
