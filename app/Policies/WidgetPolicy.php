<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Widget;

/**
 * A widget may only be viewed or changed by the user who owns it.
 */
class WidgetPolicy
{
    public function view(User $user, Widget $widget): bool
    {
        return $this->owns($user, $widget);
    }

    public function update(User $user, Widget $widget): bool
    {
        return $this->owns($user, $widget);
    }

    public function delete(User $user, Widget $widget): bool
    {
        return $this->owns($user, $widget);
    }

    private function owns(User $user, Widget $widget): bool
    {
        return $widget->user_id !== null && hash_equals((string) $widget->user_id, (string) $user->id);
    }
}
