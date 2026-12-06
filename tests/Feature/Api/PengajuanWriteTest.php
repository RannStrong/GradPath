<?php

namespace Tests\Feature\Api;

use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PengajuanWriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_dapat_mengajukan_pengajuan(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create();

        Sanctum::actingAs($mahasiswa);

        $response = $this->postJson('/api/pengajuans', [
            'dosen_id' => $dosen->id,
            'judul' => 'Sistem Monitoring Skripsi',
            'deskripsi' => 'Deskripsi pengajuan.',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', 'diajukan')
            ->assertJsonPath('data.dosen.id', $dosen->id)
            ->assertJsonPath('data.mahasiswa.id', $mahasiswa->id)
            ->assertJsonPath('data.judul', 'Sistem Monitoring Skripsi');

        $this->assertIsString($response->json('meta.request_id'));
        $this->assertDatabaseHas('pengajuans', [
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => 'diajukan',
        ]);
    }

    public function test_ajukan_tanpa_token_401(): void
    {
        $dosen = Dosen::factory()->create();

        $this->postJson('/api/pengajuans', [
            'dosen_id' => $dosen->id,
            'judul' => 'Judul',
            'deskripsi' => 'Desk',
        ])->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_ajukan_ditolak_untuk_peran_non_mahasiswa(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        Dosen::factory()->create(['user_id' => $dosenUser->id]);
        $target = Dosen::factory()->create();

        Sanctum::actingAs($dosenUser);

        $this->postJson('/api/pengajuans', [
            'dosen_id' => $target->id,
            'judul' => 'Judul',
            'deskripsi' => 'Desk',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_klik_ganda_ajukan_menghasilkan_201_lalu_409(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create();

        Sanctum::actingAs($mahasiswa);

        $payload = [
            'dosen_id' => $dosen->id,
            'judul' => 'Judul',
            'deskripsi' => 'Desk',
        ];

        $this->postJson('/api/pengajuans', $payload)->assertStatus(201);

        $second = $this->postJson('/api/pengajuans', $payload);
        $second->assertStatus(409)
            ->assertJsonPath('code', 'PENGAJUAN_AKTIF_SUDAH_ADA');
    }

    public function test_mahasiswa_id_di_body_diabaikan_dan_pemilik_diambil_dari_token(): void
    {
        $mahasiswaLogin = User::factory()->mahasiswa()->create();
        $mahasiswaLain = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create();

        Sanctum::actingAs($mahasiswaLogin);

        $response = $this->postJson('/api/pengajuans', [
            'mahasiswa_id' => $mahasiswaLain->id, // harus diabaikan
            'dosen_id' => $dosen->id,
            'judul' => 'Judul aman',
            'deskripsi' => 'Desk',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.mahasiswa.id', $mahasiswaLogin->id);

        $this->assertDatabaseHas('pengajuans', [
            'mahasiswa_id' => $mahasiswaLogin->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Judul aman',
        ]);
        $this->assertDatabaseMissing('pengajuans', [
            'mahasiswa_id' => $mahasiswaLain->id,
            'dosen_id' => $dosen->id,
        ]);
    }

    public function test_mahasiswa_dengan_pengajuan_disetujui_mengajukan_lagi_mendapat_409_kode_aplikasi(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);

        $pengajuanDisetujui = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Disetujui,
        ]);
        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuanDisetujui->id,
            'aktif' => true,
        ]);

        Sanctum::actingAs($mahasiswa);

        $response = $this->postJson('/api/pengajuans', [
            'dosen_id' => $dosen->id,
            'judul' => 'Coba ajukan lagi',
            'deskripsi' => 'Desk',
        ]);

        $response->assertStatus(409);
        $this->assertNotSame('INTERNAL_ERROR', $response->json('code'));
        $this->assertContains($response->json('code'), ['PENGAJUAN_AKTIF_SUDAH_ADA', 'KONFLIK_PEMBIMBING']);
    }

    public function test_pengajuan_ke_dosen_penuh_berhasil_dibuat_tapi_persetujuan_ditolak_409(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosenUser = User::factory()->dosen()->create();
        $dosen = Dosen::factory()->create([
            'user_id' => $dosenUser->id,
            'kuota' => 5,
            'terisi' => 5,
        ]);

        Sanctum::actingAs($mahasiswa);

        // E-05: pengajuan boleh dibuat meski kuota dosen penuh.
        $buat = $this->postJson('/api/pengajuans', [
            'dosen_id' => $dosen->id,
            'judul' => 'Judul ke dosen penuh',
            'deskripsi' => 'Desk',
        ]);

        $buat->assertStatus(201)
            ->assertJsonPath('data.status', 'diajukan');

        $pengajuanId = $buat->json('data.id');

        // Persetujuan harus ditolak 409 KUOTA_PENUH.
        Sanctum::actingAs($dosenUser);
        $setujui = $this->postJson("/api/pengajuans/{$pengajuanId}/setujui");

        $setujui->assertStatus(409)
            ->assertJsonPath('code', 'KUOTA_PENUH');

        $this->assertDatabaseHas('pengajuans', [
            'id' => $pengajuanId,
            'status' => 'diajukan',
        ]);
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'terisi' => 5,
        ]);
    }

    public function test_dosen_tujuan_dapat_menyetujui_pengajuan(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        $dosen = Dosen::factory()->create(['user_id' => $dosenUser->id, 'kuota' => 5, 'terisi' => 0]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUser);

        $response = $this->postJson("/api/pengajuans/{$pengajuan->id}/setujui");

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.id', $pengajuan->id);

        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 1]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'aktif' => 1,
        ]);
    }

    public function test_setujui_ditolak_untuk_peran_mahasiswa(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create();

        Sanctum::actingAs($mahasiswa);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/setujui")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_setujui_ditolak_untuk_dosen_bukan_tujuan(): void
    {
        $dosenUserA = User::factory()->dosen()->create();
        Dosen::factory()->create(['user_id' => $dosenUserA->id]);
        $dosenB = Dosen::factory()->create();
        $pengajuan = Pengajuan::factory()->create([
            'dosen_id' => $dosenB->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUserA);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/setujui")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_keputusan_kedua_setujui_menghasilkan_409_sudah_diputuskan(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        $dosen = Dosen::factory()->create(['user_id' => $dosenUser->id, 'kuota' => 5, 'terisi' => 0]);
        $pengajuan = Pengajuan::factory()->create([
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUser);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/setujui")->assertStatus(200);
        $this->postJson("/api/pengajuans/{$pengajuan->id}/setujui")
            ->assertStatus(409)
            ->assertJsonPath('code', 'SUDAH_DIPUTUSKAN');
    }

    public function test_dosen_tujuan_dapat_menolak_dengan_alasan(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        $dosen = Dosen::factory()->create(['user_id' => $dosenUser->id]);
        $pengajuan = Pengajuan::factory()->create([
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUser);

        $response = $this->postJson("/api/pengajuans/{$pengajuan->id}/tolak", [
            'alasan' => 'Topik kurang sesuai.',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'ditolak')
            ->assertJsonPath('data.alasan', 'Topik kurang sesuai.');
    }

    public function test_tolak_tanpa_alasan_menghasilkan_422(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        $dosen = Dosen::factory()->create(['user_id' => $dosenUser->id]);
        $pengajuan = Pengajuan::factory()->create([
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUser);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/tolak", ['alasan' => ''])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_tolak_ditolak_untuk_mahasiswa(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create(['status' => StatusPengajuan::Diajukan]);

        Sanctum::actingAs($mahasiswa);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/tolak", ['alasan' => 'x'])
            ->assertStatus(403);
    }

    public function test_mahasiswa_dapat_membatalkan_pengajuannya_sendiri(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($mahasiswa);

        $response = $this->postJson("/api/pengajuans/{$pengajuan->id}/batalkan");

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan');
    }

    public function test_batalkan_ditolak_untuk_bukan_pemilik(): void
    {
        $pemilik = User::factory()->mahasiswa()->create();
        $orangLain = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $pemilik->id,
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($orangLain);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/batalkan")
            ->assertStatus(403);
    }

    public function test_kaprodi_dapat_membatalkan_persetujuan(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 1]);
        $mahasiswa = User::factory()->mahasiswa()->create();
        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'status' => StatusPengajuan::Disetujui,
            'diputuskan_oleh' => $kaprodi->id,
            'diputuskan_pada' => now(),
        ]);
        Pembimbing::factory()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'pengajuan_id' => $pengajuan->id,
            'aktif' => true,
        ]);

        Sanctum::actingAs($kaprodi);

        $response = $this->postJson("/api/pengajuans/{$pengajuan->id}/batalkan-persetujuan", [
            'alasan' => 'Kuota perlu penyesuaian.',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan')
            ->assertJsonPath('data.alasan', 'Kuota perlu penyesuaian.');

        $this->assertDatabaseHas('dosens', ['id' => $dosen->id, 'terisi' => 0]);
        $this->assertDatabaseHas('pembimbings', [
            'pengajuan_id' => $pengajuan->id,
            'aktif' => 0,
        ]);
    }

    public function test_batalkan_persetujuan_ditolak_untuk_non_kaprodi(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        Dosen::factory()->create(['user_id' => $dosenUser->id]);
        $pengajuan = Pengajuan::factory()->create(['status' => StatusPengajuan::Disetujui]);

        Sanctum::actingAs($dosenUser);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/batalkan-persetujuan", ['alasan' => 'x'])
            ->assertStatus(403);
    }

    public function test_batalkan_persetujuan_tanpa_alasan_422(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $pengajuan = Pengajuan::factory()->create(['status' => StatusPengajuan::Disetujui]);

        Sanctum::actingAs($kaprodi);

        $this->postJson("/api/pengajuans/{$pengajuan->id}/batalkan-persetujuan", ['alasan' => ''])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }
}
