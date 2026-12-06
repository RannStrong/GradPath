<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    /**
     * Data demo lokal.
     *
     * Password semua akun demo: "password" (sederhana, jelas palsu, hanya lokal).
     * Nilai terisi diset sama dengan jumlah pembimbing aktif yang dibuat.
     */
    public function run(): void
    {
        $db = DB::connection()->getDatabaseName();
        if ($db !== 'gradpath') {
            throw new RuntimeException("DemoSeeder ditolak: hanya boleh berjalan di database gradpath (aktual: {$db}).");
        }

        $now = Carbon::now();
        $password = 'password';

        $kaprodi = User::updateOrCreate(
            ['email' => 'kaprodi@gradpath.test'],
            ['nama' => 'Ibu Kaprodi Sari', 'role' => Role::Kaprodi, 'password' => $password]
        );

        // Dosen
        $hendraUser = User::updateOrCreate(
            ['email' => 'hendra@gradpath.test'],
            ['nama' => 'Dr. Hendra', 'role' => Role::Dosen, 'password' => $password]
        );
        $ratnaUser = User::updateOrCreate(
            ['email' => 'ratna@gradpath.test'],
            ['nama' => 'Dr. Ratna', 'role' => Role::Dosen, 'password' => $password]
        );
        $sintaUser = User::updateOrCreate(
            ['email' => 'sinta@gradpath.test'],
            ['nama' => 'Dr. Sinta', 'role' => Role::Dosen, 'password' => $password]
        );
        $budiUser = User::updateOrCreate(
            ['email' => 'budi@gradpath.test'],
            ['nama' => 'Dr. Budi', 'role' => Role::Dosen, 'password' => $password]
        );

        $hendra = Dosen::updateOrCreate(
            ['user_id' => $hendraUser->id],
            ['nidn' => '1000000001', 'kuota' => 5, 'terisi' => 0]
        );
        $ratna = Dosen::updateOrCreate(
            ['user_id' => $ratnaUser->id],
            ['nidn' => '1000000002', 'kuota' => 5, 'terisi' => 0]
        );
        $sinta = Dosen::updateOrCreate(
            ['user_id' => $sintaUser->id],
            ['nidn' => '1000000003', 'kuota' => 5, 'terisi' => 0]
        );
        $budi = Dosen::updateOrCreate(
            ['user_id' => $budiUser->id],
            ['nidn' => '1000000004', 'kuota' => 3, 'terisi' => 0]
        );

        // Bersihkan data bimbingan/pengajuan demo lama agar idempotent saat dijalankan ulang.
        $this->resetDemoBimbingan([$hendra->id, $ratna->id, $sinta->id, $budi->id]);

        // Dr. Hendra: 4 mahasiswa aktif (disetujui + pembimbing aktif)
        $hendraStudents = [
            ['nama' => 'Andi',   'email' => 'andi@gradpath.test',   'judul' => 'Sistem Informasi Monitoring Magang'],
            ['nama' => 'Bella',  'email' => 'bella@gradpath.test',  'judul' => 'Analisis Sentimen Ulasan Layanan Kampus'],
            ['nama' => 'Citra',  'email' => 'citra@gradpath.test',  'judul' => 'Aplikasi Penjadwalan Ruang Kelas'],
            ['nama' => 'Dimas',  'email' => 'dimas@gradpath.test',  'judul' => 'Dashboard Pelacakan Skripsi'],
        ];
        foreach ($hendraStudents as $i => $mhs) {
            $this->buatBimbinganAktif($mhs, $hendra, $kaprodi, $now->copy()->subDays(20 - $i));
        }

        // Dr. Ratna: 5 mahasiswa aktif (penuh)
        $ratnaStudents = [
            ['nama' => 'Eka',    'email' => 'eka@gradpath.test',    'judul' => 'Sistem Rekomendasi Topik Tugas Akhir'],
            ['nama' => 'Fajar',  'email' => 'fajar@gradpath.test',  'judul' => 'Deteksi Plagiarisme Judul Proposal'],
            ['nama' => 'Gita',   'email' => 'gita@gradpath.test',   'judul' => 'Aplikasi Bimbingan Akademik'],
            ['nama' => 'Hana',   'email' => 'hana@gradpath.test',   'judul' => 'Prediksi Kelulusan Mahasiswa'],
            ['nama' => 'Indra',  'email' => 'indra@gradpath.test',  'judul' => 'Sistem Pengelolaan Seminar Hasil'],
        ];
        foreach ($ratnaStudents as $i => $mhs) {
            $this->buatBimbinganAktif($mhs, $ratna, $kaprodi, $now->copy()->subDays(15 - $i));
        }

        // Dr. Sinta: 2 mahasiswa aktif (variasi)
        $sintaStudents = [
            ['nama' => 'Joko',   'email' => 'joko@gradpath.test',   'judul' => 'Sistem Presensi Berbasis QR'],
            ['nama' => 'Kiki',   'email' => 'kiki@gradpath.test',   'judul' => 'Klasifikasi Judul Skripsi'],
        ];
        foreach ($sintaStudents as $i => $mhs) {
            $this->buatBimbinganAktif($mhs, $sinta, $kaprodi, $now->copy()->subDays(10 - $i));
        }

        // Dr. Budi: 0 (variasi, kuota 3)

        // Mahasiswa yang mengajukan (diajukan) ke Dr. Hendra
        $this->buatPengajuanDiajukan(
            ['nama' => 'Nadia', 'email' => 'nadia@gradpath.test', 'judul' => 'Rancang Bangun Sistem Kuota Bimbingan', 'deskripsi' => 'Pengajuan judul untuk bimbingan tugas akhir.'],
            $hendra,
            $now->copy()->subDay()
        );
        $this->buatPengajuanDiajukan(
            ['nama' => 'Gilang', 'email' => 'gilang@gradpath.test', 'judul' => 'Evaluasi Usability Aplikasi Akademik', 'deskripsi' => 'Pengajuan judul untuk bimbingan tugas akhir.'],
            $hendra,
            $now->copy()->subHours(12)
        );

        // Sinkronkan terisi dengan jumlah pembimbing aktif nyata.
        $this->sinkronkanTerisi($hendra);
        $this->sinkronkanTerisi($ratna);
        $this->sinkronkanTerisi($sinta);
        $this->sinkronkanTerisi($budi);

        $this->command?->info('DemoSeeder selesai. Password semua akun demo: password (palsu/lokal).');
    }

    /**
     * @param array<int,int> $dosenIds
     */
    private function resetDemoBimbingan(array $dosenIds): void
    {
        // Hapus pembimbing/pengajuan demo milik dosen-dosen demo agar seeder idempotent.
        $pengajuanIds = Pengajuan::query()->whereIn('dosen_id', $dosenIds)->pluck('id');
        if ($pengajuanIds->isNotEmpty()) {
            Pembimbing::query()->whereIn('pengajuan_id', $pengajuanIds)->delete();
            Pengajuan::query()->whereIn('id', $pengajuanIds)->delete();
        }

        Dosen::query()->whereIn('id', $dosenIds)->update(['terisi' => 0]);
    }

    /**
     * @param array{nama:string,email:string,judul:string} $mhs
     */
    private function buatBimbinganAktif(array $mhs, Dosen $dosen, User $kaprodi, Carbon $waktu): void
    {
        $mahasiswa = User::updateOrCreate(
            ['email' => $mhs['email']],
            ['nama' => $mhs['nama'], 'role' => Role::Mahasiswa, 'password' => 'password']
        );

        $pengajuan = Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'judul' => $mhs['judul'],
            'deskripsi' => 'Proposal tugas akhir mahasiswa demo.',
            'status' => StatusPengajuan::Disetujui,
            'diputuskan_oleh' => $kaprodi->id,
            'diputuskan_pada' => $waktu,
            'created_at' => $waktu->copy()->subDay(),
            'updated_at' => $waktu,
        ]);

        Pembimbing::create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => true,
            'mulai_pada' => $waktu,
            'selesai_pada' => null,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);
    }

    /**
     * @param array{nama:string,email:string,judul:string,deskripsi:string} $mhs
     */
    private function buatPengajuanDiajukan(array $mhs, Dosen $dosen, Carbon $waktu): void
    {
        $mahasiswa = User::updateOrCreate(
            ['email' => $mhs['email']],
            ['nama' => $mhs['nama'], 'role' => Role::Mahasiswa, 'password' => 'password']
        );

        // Jika sudah ada pengajuan aktif untuk mahasiswa demo ini, biarkan (idempotent).
        $sudahAda = Pengajuan::query()
            ->where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('status', [StatusPengajuan::Diajukan->value, StatusPengajuan::Disetujui->value])
            ->exists();

        if ($sudahAda) {
            return;
        }

        Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'judul' => $mhs['judul'],
            'deskripsi' => $mhs['deskripsi'],
            'status' => StatusPengajuan::Diajukan,
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);
    }

    private function sinkronkanTerisi(Dosen $dosen): void
    {
        $aktif = Pembimbing::query()
            ->where('dosen_id', $dosen->id)
            ->where('aktif', true)
            ->count();

        $dosen->terisi = $aktif;
        $dosen->save();
    }
}
