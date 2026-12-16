<?php

namespace App\Filament\Concerns;

/**
 * Resource access: admins see everything; content managers only see
 * resources that opt in with `protected static bool $contentManagerAllowed = true;`
 * (Tests, Questions, Documents, InstituteRosters, Modules).
 */
trait RestrictsToContentManagers
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isContentManager()
            && (static::$contentManagerAllowed ?? false);
    }
}
