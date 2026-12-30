<?php

namespace App\Services\Attendance;

use App\Models\Location;
use App\Models\User;
use App\Support\LocationScope;
use Illuminate\Support\Collection;

/**
 * Peserta = user aktif + role Peserta + lokasi tercantum di users.location_id.
 */
class AttendanceRosterService
{
    public const ROLE = 'Peserta';

    public function __construct(private AttendanceScheduleService $schedule) {}

    /** @return Collection<int, User> */
    public function participants(int $locationId): Collection
    {
        return User::active()
            ->role(self::ROLE)
            ->get(['id', 'name', 'location_id', 'created_at'])
            ->filter(fn (User $u) => LocationScope::allows($u, $locationId))
            ->sortBy(fn (User $u) => mb_strtolower($u->name))
            ->values();
    }

    public function isParticipant(User $user, int $locationId): bool
    {
        return (bool) $user->is_active
            && $user->hasRole(self::ROLE)
            && LocationScope::allows($user, $locationId);
    }

    /** Lokasi milik user yang punya jadwal absensi. @return Collection<int, Location> */
    public function participantLocations(User $user): Collection
    {
        $ids = LocationScope::allowedIds($user);

        return Location::whereIn('id', $ids)
            ->whereHas('schedules')
            ->orderBy('name')
            ->get();
    }
}
