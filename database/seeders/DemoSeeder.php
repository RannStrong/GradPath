<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Dosen;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    /**
     * Data awal untuk pengembangan lokal.
     * Tidak membuat pengajuan/pembimbing agar kondisi kuota tetap bersih.
     */
    public function run(): void
    {
        $kaprodi = User::updateOrCreate(
            ['email' => 'kaprodi@gradpath.test'],
            ['nama' => 'Dr. Sari Wulandari', 'role' => Role::Kaprodi, 'password' => 'password']
        );

        $dosenA = User::updateOrCreate(
            ['email' => 'dosen.a@gradpath.test'],
            ['nama' => 'Dr. Ahmad Fauzi', 'role' => Role::Dosen, 'password' => 'password']
        );

        $dosenB = User::updateOrCreate(
            ['email' => 'dosen.b@gradpath.test'],
            ['nama' => 'Dr. Budi Santoso', 'role' => Role::Dosen, 'password' => 'password']
        );

        Dosen::updateOrCreate(
            ['user_id' => $dosenA->id],
            ['nidn' => '1000000001', 'kuota' => 5, 'terisi' => 0]
        );

        Dosen::updateOrCreate(
            ['user_id' => $dosenB->id],
            ['nidn' => '1000000002', 'kuota' => 5, 'terisi' => 0]
        );

        foreach (['Rina', 'Dodi', 'Sinta'] as $index => $nama) {
            User::updateOrCreate(
                ['email' => 'mahasiswa'.($index + 1).'@gradpath.test'],
                [
                    'nama' => $nama,
                    'role' => Role::Mahasiswa,
                    'password' => 'password',
                ]
            );
        }

        $this->command?->info('Akun demo (password: password): '.$kaprodi->email.', dosen.a@gradpath.test, mahasiswa1@gradpath.test');
    }
}
