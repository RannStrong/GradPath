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
use RuntimeException;
use Tests\TestCase;

class PengajuanServiceBatalkanKaprodiTest extends TestCase
{
    use RefreshDatabase;

    public function test_kaprodi_dapat_membatalkan_pengajuan_disetujui_dan_kuota_berkurang_atomik(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 2]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $kaprodi = User::factory()->kaprodi()->create();

        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Disetujui,
            'diputuskan_oleh' => $kaprodi->id,
            'diputuskan_pada' => now(),
        ]);

        $pembimbing = Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => true,
            'mulai_pada' => now()->subDay(),
            'selesai_pada' => null,
        ]);

        $hasil = $this->service()->batalkanOlehKaprodi($pengajuan->id, $kaprodi, 'Mahasiswa mengundurkan diri.');

        $this->assertSame(StatusPengajuan::Dibatalkan, $hasil->status);
        $this->assertSame('Mahasiswa mengundurkan diri.', $hasil->alasan_penolakan);
        $this->assertSame($kaprodi->id, $hasil->diputuskan_oleh);
        $this->assertNotNull($hasil->diputuskan_pada);

        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'id' => $pembimbing->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 0,
        ]);
        $this->assertNotNull($pembimbing->fresh()->selesai_pada);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Dibatalkan->value,
        ]);
    }

    public function test_dosen_tujuan_tidak_boleh_membatalkan_pengajuan_disetujui(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuanDisetujui($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehKaprodi($pengajuan->id, $dosen->user, 'Batal.'),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 1,
        ]);
    }

    public function test_mahasiswa_tidak_boleh_membatalkan_pengajuan_disetujui_via_kaprodi(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuanDisetujui($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehKaprodi($pengajuan->id, $mahasiswa, 'Saya batal.'),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
        ]);
    }

    public function test_batal_kaprodi_ditolak_jika_status_bukan_disetujui(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $kaprodi = User::factory()->kaprodi()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehKaprodi($pengajuan->id, $kaprodi, 'Batal.'),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('SUDAH_DIPUTUSKAN', $e->errorCode);
        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 0]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Diajukan->value,
        ]);
        $this->assertDatabaseCount('pembimbings', 0);
    }

    public function test_setelah_pembatalan_kaprodi_mahasiswa_bisa_mengajukan_lagi_dan_slot_pembimbing_terlepas(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $kaprodi = User::factory()->kaprodi()->create();
        $pengajuan = $this->buatPengajuanDisetujui($dosen, $mahasiswa);

        $this->service()->batalkanOlehKaprodi($pengajuan->id, $kaprodi, 'Reset slot.');

        // Slot pengajuan aktif (diajukan/disetujui) terlepas: bisa buat pengajuan baru.
        $pengajuanBaru = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
            'alasan_penolakan' => null,
            'diputuskan_oleh' => null,
            'diputuskan_pada' => null,
        ]);

        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuanBaru->id,
            'status' => StatusPengajuan::Diajukan->value,
        ]);

        // Slot pembimbing aktif terlepas: persetujuan pengajuan baru bisa membuat pembimbing aktif.
        $hasilSetujui = $this->service()->setujui($pengajuanBaru->id, $dosen->user);

        $this->assertSame(StatusPengajuan::Disetujui, $hasilSetujui->status);
        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuanBaru->id,
            'mahasiswa_id' => $mahasiswa->id,
            'aktif' => 1,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'aktif' => 0,
        ]);
    }

    public function test_rollback_penuh_jika_langkah_tengah_gagal(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $kaprodi = User::factory()->kaprodi()->create();
        $pengajuan = $this->buatPengajuanDisetujui($dosen, $mahasiswa);
        $pembimbing = $pengajuan->pembimbing()->firstOrFail();

        Pembimbing::saving(function (Pembimbing $model) use ($pembimbing): void {
            if ((int) $model->id === (int) $pembimbing->id && $model->aktif === false) {
                throw new RuntimeException('Gagal sengaja saat menonaktifkan pembimbing.');
            }
        });

        try {
            $this->service()->batalkanOlehKaprodi($pengajuan->id, $kaprodi, 'Batal.');
            $this->fail('RuntimeException tidak dilempar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Gagal sengaja saat menonaktifkan pembimbing.', $e->getMessage());
        } finally {
            Pembimbing::flushEventListeners();
        }

        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
            'alasan_penolakan' => null,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'id' => $pembimbing->id,
            'aktif' => 1,
            'selesai_pada' => null,
        ]);
    }

    public function test_alasan_pembatalan_kaprodi_wajib_diisi(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $kaprodi = User::factory()->kaprodi()->create();
        $pengajuan = $this->buatPengajuanDisetujui($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->service()->batalkanOlehKaprodi($pengajuan->id, $kaprodi, '   '),
        );

        $this->assertSame(422, $e->status);
        $this->assertSame('VALIDATION_ERROR', $e->errorCode);
        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => StatusPengajuan::Disetujui->value,
        ]);
    }

    private function buatPengajuanDisetujui(Dosen $dosen, User $mahasiswa): Pengajuan
    {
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
            'mulai_pada' => now()->subDay(),
            'selesai_pada' => null,
        ]);

        return $pengajuan;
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
