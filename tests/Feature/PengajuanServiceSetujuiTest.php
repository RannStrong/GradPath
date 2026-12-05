<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use Tests\TestCase;

class PengajuanServiceSetujuiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_tujuan_dapat_menyetujui_dan_kuota_bertambah(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 2]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $hasil = $this->setujui($pengajuan, $dosen->user);

        $this->assertSame(StatusPengajuan::Disetujui, $hasil->status);
        $this->assertSame($dosen->user->id, $hasil->diputuskan_oleh);
        $this->assertNotNull($hasil->diputuskan_pada);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 3,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 1,
        ]);
    }

    public function test_kaprodi_dapat_menyetujui_pengajuan(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);
        $kaprodi = User::factory()->kaprodi()->create();

        $hasil = $this->setujui($pengajuan, $kaprodi);

        $this->assertSame(StatusPengajuan::Disetujui, $hasil->status);
        $this->assertSame($kaprodi->id, $hasil->diputuskan_oleh);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'mahasiswa_id' => $mahasiswa->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 1,
        ]);
    }

    public function test_persetujuan_ditolak_saat_kuota_penuh(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 5]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuan, $dosen->user),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('KUOTA_PENUH', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 5,
        ]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => 'diajukan',
            'diputuskan_oleh' => null,
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);
    }

    public function test_pelanggaran_check_kuota_dipetakan_sebagai_error_internal_bukan_kuota_penuh(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        Log::spy();

        // Simulasikan CHECK 3819 dari database saat increment kuota.
        // Ini mewakili kasus bug: penjaga whereColumn terlepas sehingga
        // increment melanggar constraint chk_dosens_terisi_dalam_kuota.
        DB::beforeExecuting(function (string $query, array $bindings, $connection): void {
            if (str_contains($query, 'update `dosens` set `terisi`')) {
                $pdo = new PDOException(
                    "SQLSTATE[HY000]: General error: 3819 Check constraint 'chk_dosens_terisi_dalam_kuota' is violated.",
                    0,
                );
                $pdo->errorInfo = ['HY000', 3819, "Check constraint 'chk_dosens_terisi_dalam_kuota' is violated."];

                throw new QueryException($connection->getName(), $query, $bindings, $pdo);
            }
        });

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuan, $dosen->user),
        );

        $this->assertSame(500, $e->status);
        $this->assertSame('KUOTA_INVARIAN_TERLANGGAR', $e->errorCode);
        $this->assertNotSame('KUOTA_PENUH', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 0,
        ]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => 'diajukan',
            'diputuskan_oleh' => null,
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);

        Log::shouldHaveReceived('critical')
            ->once()
            ->withArgs(function (string $message, array $context) use ($pengajuan, $dosen): bool {
                return str_contains($message, 'Kuota invariant terlanggar')
                    && $context['pengajuan_id'] === $pengajuan->id
                    && $context['dosen_id'] === $dosen->id;
            });
    }

    public function test_keputusan_kedua_ditolak_dan_tidak_menambah_kuota_lagi(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 2]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $this->setujui($pengajuan, $dosen->user);

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuan, $dosen->user),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('SUDAH_DIPUTUSKAN', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 3,
        ]);
        $this->assertSame(
            1,
            Pembimbing::query()->where('pengajuan_id', $pengajuan->id)->count(),
        );
        $this->assertSame(
            1,
            Pembimbing::query()->where('mahasiswa_id', $mahasiswa->id)->count(),
        );
    }

    public function test_dosen_lain_tidak_berwenang_menyetujui(): void
    {
        $dosenTujuan = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $dosenLain = Dosen::factory()->create();
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosenTujuan, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuan, $dosenLain->user),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosenTujuan->id,
            'terisi' => 0,
        ]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => 'diajukan',
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);
    }

    public function test_mahasiswa_tidak_berwenang_menyetujui(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = $this->buatPengajuan($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuan, $mahasiswa),
        );

        $this->assertSame(403, $e->status);
        $this->assertSame('FORBIDDEN', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 0,
        ]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => 'diajukan',
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
        ]);
    }

    public function test_rollback_penuh_jika_pembuatan_pembimbing_gagal(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenLama = Dosen::factory()->create();

        $pengajuanLama = $this->buatPengajuan(
            $dosenLama,
            $mahasiswa,
            StatusPengajuan::Ditolak,
        );

        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenLama->id,
            'pengajuan_id' => $pengajuanLama->id,
            'aktif' => true,
        ]);

        $pengajuanBaru = $this->buatPengajuan($dosen, $mahasiswa);

        $e = $this->harapkanPengajuanException(
            fn () => $this->setujui($pengajuanBaru, $dosen->user),
        );

        $this->assertSame(409, $e->status);
        $this->assertSame('KONFLIK_PEMBIMBING', $e->errorCode);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 1,
        ]);
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuanBaru->id,
            'status' => 'diajukan',
            'diputuskan_oleh' => null,
        ]);
        $this->assertDatabaseMissing('pembimbings', [
            'pengajuan_id' => $pengajuanBaru->id,
        ]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuanLama->id,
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

    private function setujui(Pengajuan $pengajuan, User $aktor): Pengajuan
    {
        return app(PengajuanService::class)->setujui($pengajuan->id, $aktor);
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
