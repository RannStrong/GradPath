<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Pengajuan;
use App\Models\Pembimbing;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConstraintTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::selectOne('select database() as db');
        $name = $database->db ?? null;

        $this->assertSame('gradpath_test', $name, 'Tes constraint wajib jalan di database gradpath_test.');
    }

    public function test_check_constraint_menolak_terisi_melebihi_kuota(): void
    {
        $dosen = Dosen::factory()->create([
            'kuota' => 5,
            'terisi' => 5,
        ]);

        try {
            DB::table('dosens')->where('id', $dosen->id)->update(['terisi' => 6]);
            $this->fail('CHECK constraint seharusnya menolak terisi > kuota.');
        } catch (QueryException $e) {
            $this->assertSame(3819, $e->errorInfo[1] ?? null);
            $this->assertContains($e->getCode(), ['23000', 'HY000']);
        }

        $dosen->refresh();
        $this->assertSame(5, $dosen->terisi);
    }

    public function test_unique_menolak_dua_pengajuan_aktif_untuk_mahasiswa_yang_sama(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenA = Dosen::factory()->create();
        $dosenB = Dosen::factory()->create();

        Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenA->id,
            'status' => 'diajukan',
        ]);

        try {
            Pengajuan::factory()->create([
                'mahasiswa_id' => $mahasiswa->id,
                'dosen_id' => $dosenB->id,
                'status' => 'diajukan',
            ]);
            $this->fail('Unique pengajuan aktif seharusnya menolak pengajuan aktif kedua.');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->getCode());
            $this->assertSame(1062, $e->errorInfo[1] ?? null);
        }

        $this->assertSame(1, Pengajuan::where('mahasiswa_id', $mahasiswa->id)->count());
    }

    public function test_transisi_diajukan_ke_ditolak_melepas_slot_pengajuan_aktif(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenA = Dosen::factory()->create();
        $dosenB = Dosen::factory()->create();

        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenA->id,
            'status' => 'diajukan',
        ]);

        $pengajuan->update([
            'status' => 'ditolak',
            'alasan_penolakan' => 'Topik belum sesuai.',
            'diputuskan_pada' => now(),
        ]);

        $baru = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenB->id,
            'status' => 'diajukan',
        ]);

        $this->assertDatabaseHas('pengajuans', [
            'id' => $baru->id,
            'mahasiswa_id' => $mahasiswa->id,
            'status' => 'diajukan',
        ]);
        $this->assertSame(2, Pengajuan::where('mahasiswa_id', $mahasiswa->id)->count());
    }

    public function test_dua_pengajuan_nonaktif_ditolak_dan_dibatalkan_diizinkan(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenA = Dosen::factory()->create();
        $dosenB = Dosen::factory()->create();

        Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenA->id,
            'status' => 'ditolak',
            'alasan_penolakan' => 'Kuota penuh.',
        ]);

        Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenB->id,
            'status' => 'dibatalkan',
            'alasan_penolakan' => 'Dibatalkan oleh mahasiswa.',
        ]);

        $this->assertSame(2, Pengajuan::where('mahasiswa_id', $mahasiswa->id)->count());
        $this->assertSame(
            0,
            Pengajuan::where('mahasiswa_id', $mahasiswa->id)
                ->whereIn('status', ['diajukan', 'disetujui'])
                ->count()
        );
    }

    public function test_unique_menolak_dua_pembimbing_aktif_untuk_mahasiswa_yang_sama(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenA = Dosen::factory()->create();
        $dosenB = Dosen::factory()->create();

        $pengajuanA = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenA->id,
            'status' => 'disetujui',
        ]);

        $pengajuanB = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenB->id,
            'status' => 'ditolak',
            'alasan_penolakan' => 'Riwayat.',
        ]);

        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosenA->id,
            'pengajuan_id' => $pengajuanA->id,
            'aktif' => true,
        ]);

        try {
            Pembimbing::factory()->create([
                'mahasiswa_id' => $mahasiswa->id,
                'dosen_id' => $dosenB->id,
                'pengajuan_id' => $pengajuanB->id,
                'aktif' => true,
            ]);
            $this->fail('Unique pembimbing aktif seharusnya menolak pembimbing aktif kedua.');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->getCode());
            $this->assertSame(1062, $e->errorInfo[1] ?? null);
        }

        $this->assertSame(
            1,
            Pembimbing::where('mahasiswa_id', $mahasiswa->id)->where('aktif', true)->count()
        );
    }

    public function test_rollback_transaksi_mengembalikan_pengajuan_pembimbing_dan_terisi(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create([
            'kuota' => 5,
            'terisi' => 2,
        ]);

        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => 'diajukan',
        ]);

        $pengajuanCount = Pengajuan::count();
        $pembimbingCount = Pembimbing::count();
        $terisiSebelum = $dosen->fresh()->terisi;

        DB::beginTransaction();
        try {
            DB::table('dosens')->where('id', $dosen->id)->update(['terisi' => $terisiSebelum + 1]);

            $pembimbing = Pembimbing::factory()->create([
                'mahasiswa_id' => $mahasiswa->id,
                'dosen_id' => $dosen->id,
                'pengajuan_id' => $pengajuan->id,
                'aktif' => true,
            ]);

            DB::table('pengajuans')->where('id', $pengajuan->id)->update([
                'status' => 'disetujui',
                'diputuskan_pada' => now(),
            ]);

            // pastikan perubahan sempat terlihat di dalam transaksi
            $this->assertSame($terisiSebelum + 1, (int) DB::table('dosens')->where('id', $dosen->id)->value('terisi'));
            $this->assertDatabaseHas('pembimbings', ['id' => $pembimbing->id]);
            $this->assertSame('disetujui', DB::table('pengajuans')->where('id', $pengajuan->id)->value('status'));

            DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->assertSame($terisiSebelum, (int) DB::table('dosens')->where('id', $dosen->id)->value('terisi'));
        $this->assertSame($pengajuanCount, Pengajuan::count());
        $this->assertSame($pembimbingCount, Pembimbing::count());
        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuan->id,
            'status' => 'diajukan',
        ]);
    }
}
