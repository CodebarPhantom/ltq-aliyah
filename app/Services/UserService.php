<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Models\Role;
use App\Services\MasterService;
use Illuminate\Support\Facades\Log;

class UserService extends MasterService
{
    public function createUser(array $data)
    {
        $role = Role::find($data['role_id']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'location_id' => $data['location_id'],
            'role_id' => $data['role_id']
        ]);
        $user->syncRoles([$role]);

        return;
    }

    // Service: UserService.php

    /**
     * Update user dengan ID tertentu
     *
     * @param  int    $id
     * @param  array  $data
     * @return \App\Models\User
     */
    public function updateUser(int $id, array $data)
    {
        $user = User::findOrFail($id);
        $role = Role::find($data['role_id']);


        // Kalau ada password baru, hash dulu
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        // Siapkan payload update dasar
        $updatePayload = [
            'name'        => $data['name'],
            'email'       => $data['email'],
            'location_id' => $data['location_id'],
            'is_active'   => $data['is_active'],
            'role_id'     => $data['role_id']
        ];

        // Jika ada password (hash sudah diset), tambahkan
        if (isset($data['password'])) {
            $updatePayload['password'] = $data['password'];
        }

        // Lakukan update
        $user->update($updatePayload);

        // Sync ulang role
        $user->syncRoles([$role]);

        return $user;
    }

    public function showUser($id)
    {
        return User::with(['location', 'role'])->where('id', $id)->first();
    }

    public function getAllUsers()
    {
        return User::get();
    }

    public function getAllUserForSelect($locationId = null)
    {
        $authLocations = self::decodeLocationIds(auth()->user()->location_id);

        // User tanpa lokasi tidak boleh melihat user mana pun
        if (empty($authLocations)) {
            return collect();
        }

        $query = User::active();
        // If a specific locationId is provided, filter by that single location
        if (!is_null($locationId)) {
            // If a single location id is provided, normalize numeric strings to int
            // so it matches JSON arrays stored as numbers (e.g. [1]).
            $locFilter = is_array($locationId) ? $locationId : (is_numeric($locationId) ? (int) $locationId : $locationId);

            // Lokasi yang diminta harus termasuk lokasi milik user login
            foreach ((array) $locFilter as $loc) {
                if (!in_array((int) $loc, $authLocations, true)) {
                    return collect();
                }
            }

            $query->whereJsonContains('location_id', $locFilter);
        } else {
            // Otherwise, apply the auth user's allowed locations (OR conditions)
            $query->where(function ($q) use ($authLocations) {
                foreach ($authLocations as $loc) {
                    $q->orWhereJsonContains('location_id', $loc);
                }
            });
        }

        return $query
            ->orderBy('name', 'asc')
            ->get()
            ->map(fn($user) => [
                'id' => $user->id,
                'label' => $user->name,
            ]);
    }

    /**
     * Normalisasi users.location_id (JSON array string, contoh "[1,2]") menjadi array id.
     * Data lama bisa berupa angka tunggal ("1"), jadi dibungkus menjadi array.
     *
     * @return int[]
     */
    public static function decodeLocationIds($raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string) $raw, true);

        return array_values(array_filter(
            array_map('intval', (array) $decoded),
            fn($id) => $id > 0
        ));
    }
}
