<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\LocationScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sekali jalan: beri role Peserta ke semua user aktif yang belum punya role.
 * Aman dijalankan ulang (idempoten). Pakai --dry-run dulu untuk melihat siapa yang kena.
 */
class AssignPesertaRole extends Command
{
    protected $signature = 'attendance:assign-peserta-role
                            {--dry-run : Tampilkan user yang akan diberi role tanpa mengubah data}
                            {--location= : Hanya user di lokasi dengan id ini}';

    protected $description = 'Beri role Peserta ke user aktif yang belum punya role';

    public const ROLE = 'Peserta';

    public function handle(): int
    {
        $role = Role::where('name', self::ROLE)->where('guard_name', 'web')->first();

        if (! $role) {
            $this->error('Role "'.self::ROLE.'" tidak ditemukan. Tidak ada data yang diubah.');

            return self::FAILURE;
        }

        $locationId = $this->option('location');
        if ($locationId !== null && ! ctype_digit((string) $locationId)) {
            $this->error('--location harus berupa id angka.');

            return self::FAILURE;
        }

        $users = User::active()
            ->whereDoesntHave('roles')
            ->orderBy('name')
            ->get(['id', 'name', 'location_id', 'role_id', 'is_active'])
            ->when($locationId !== null, fn ($c) => $c->filter(fn (User $u) => LocationScope::allows($u, (int) $locationId)))
            ->values();

        $this->table(['ID', 'Nama'], $users->map(fn (User $u) => [$u->id, $u->name])->all());
        $this->info("Jumlah user: {$users->count()}");

        if ($this->option('dry-run')) {
            $this->comment('Dry run: tidak ada data yang diubah.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($users, $role) {
            foreach ($users as $user) {
                $user->assignRole($role);
                $user->forceFill(['role_id' => $role->id])->save();
            }
        });

        $this->info("Role {$role->name} diberikan ke {$users->count()} user.");

        return self::SUCCESS;
    }
}
