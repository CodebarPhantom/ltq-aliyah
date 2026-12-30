<?php

namespace App\Support;

use App\Models\User;
use App\Services\UserService;

class LocationScope
{
    /** @return int[] */
    public static function allowedIds(User $user): array
    {
        return UserService::decodeLocationIds($user->location_id);
    }

    public static function allows(User $user, int $locationId): bool
    {
        return in_array($locationId, self::allowedIds($user), true);
    }

    public static function assert(User $user, int $locationId): void
    {
        if (! self::allows($user, $locationId)) {
            abort(403, 'Anda tidak memiliki akses ke lokasi ini.');
        }
    }
}
