<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengajuanServiceTolakBatalMahasiswaTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_tujuan_dapat_menolak_pengajuan_diajukan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 2]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $hasil = $this->service()->tolak($pengajuan->id, $dosen->user, 'Topik tidak sesuai.');

        $this->assertSame(StatusPengajuan::Ditolak, $hasil->status);
        $this->assertSame('Topik tidak sesuai.', $hasil->alasan_penolakan);
        $this->assertSame($dosen->user->id, $hasil->diputuskan_oleh);
        $this->assertNotNull($hasil->diputuskan_pada);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 2,
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);
    }

    public function test_kaprodi_dapat_menolak_pengajuan_diajukan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);
        $kaprodi = User::factory()->kaprodi()->create();

        $hasil = $this->service()->tolak($pengajuan->id, $kaprodi, 'Perlu revisi judul.');

        $this->assertSame(StatusPengajuan::Ditolak, $hasil->status);
        $this->assertSame('Perlu revisi judul.', $hasil->alasan_penolakan);
        $this->assertSame($kaprodi->id, $hasil->diputuskan_oleh);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseCount('pembimbings', 0);
    }

    public function test_tolak_wajib_memiliki_alasan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->tolak($pengajuan->id, $dosen->user, '   '),
        );

        $this->assertSame(422, $e->status);
        $this->assertSame('VALIDATION_ERROR', $e->errorCode);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Diajukan->value,
            'alasan_penolakan' => null,
            'diputuskan_oleh' => null,
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 0,
        ]);
    }

    public function test_tolak_ditolak_jika_aktor_bukan_dosen_tujuan_atau_kaprodi(): void
    {
        $dosenTujuan = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $dosenLain = Dosen::factory()->create();
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosenTujuan, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->tolak($pengajuan->id, $dosenLain->user, 'Tidak berhak.'),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Diajukan->value,
            'alasan_penolakan' => null,
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosenTujuan->id,
            'terisi' => 0,
        ]);
        $this->assertDatabaseCount('pembimbings', 0);
    }

    public function test_tolak_ditolak_jika_status_bukan_diajukan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Disetujui,
            'diputuskan_oleh' => $dosen->user->id,
            'diputuskan_pada' => now(),
        ]);
        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => true,
        ]);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->tolak($pengajuan->id, $dosen->user, 'Terlambat.'),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('SUDAH_DIPUTUSKAN', $e->errorCode);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 1,
        ]);
    }

    public function test_mahasiswa_dapat_membatalkan_pengajuannya_sendiri_yang_diajukan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 3]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $hasil = $this->service()->batalkanOlehMahasiswa($pengajuan->id, $mahasiswa);

        $this->assertSame(StatusPengajuan::Dibatalkan, $hasil->status);
        $this->assertNull($hasil->alasan_penolakan);
        $this->assertSame($mahasiswa->id, $hasil->diputuskan_oleh);
        $this->assertNotNull($hasil->diputuskan_pada);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 3,
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);
    }

    public function test_batal_mahasiswa_ditolak_jika_bukan_pemilik(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $pemilik = User::factory()->mahasiswa()->create();
        $mahasiswaLain = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $pemilik);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehMahasiswa($pengajuan->id, $mahasiswaLain),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Diajukan->value,
            'diputuskan_oleh' => null,
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 0,
        ]);
        $this->assertDatabaseCount('pembimbings', 0);
    }

    public function test_batal_mahasiswa_ditolak_jika_status_bukan_diajukan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Disetujui,
            'diputuskan_oleh' => $dosen->user->id,
            'diputuskan_pada' => now(),
        ]);
        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => true,
        ]);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehMahasiswa($pengajuan->id, $mahasiswa),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('SUDAH_DIPUTUSKAN', $e->errorCode);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 1,
        ]);
    }

    private function buatPengajuan(
        Dosen $dosen,
        User $mahasiswa,
        StatusPengajuan $status = StatusPengajuan::Diajukan,
    ): Pengajuan {
        return Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => $status,
        ]);
    }

    private function service(): PengajuanService
    {
        return app(PengajuanService::class);
    }

    private function harapkanPengajuanException(callable $aksi): PengajuanException
    {
        try {
            $aksi();
        } catch (PengajuanException $e) {
            return $e;
        }

        $this->fail('PengajuanException tidak dilempar.');
    }
}
