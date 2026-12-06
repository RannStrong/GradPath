<?php

namespace Tests\Feature\Api;

use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PengajuanReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosens_index_requires_auth(): void
    {
        $this->getJson('/api/dosens')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_pengajuans_index_requires_auth(): void
    {
        $this->getJson('/api/pengajuans')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_pengajuan_show_requires_auth(): void
    {
        $pengajuan = Pengajuan::factory()->create();

        $this->getJson('/api/pengajuans/'.$pengajuan->id)
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_dosens_index_returns_name_quota_terisi_sisa_kuota(): void
    {
        $user = User::factory()->mahasiswa()->create();
        $dosenUser = User::factory()->dosen()->create(['nama' => 'Dr. Hendra']);
        Dosen::factory()->create([
            'user_id' => $dosenUser->id,
            'nidn' => '1234567890',
            'kuota' => 5,
            'terisi' => 4,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/dosens');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.nama', 'Dr. Hendra')
            ->assertJsonPath('data.0.nidn', '1234567890')
            ->assertJsonPath('data.0.kuota', 5)
            ->assertJsonPath('data.0.terisi', 4)
            ->assertJsonPath('data.0.sisa_kuota', 1)
            ->assertJsonStructure([
                'data' => [['id', 'nama', 'nidn', 'kuota', 'terisi', 'sisa_kuota']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    public function test_mahasiswa_hanya_melihat_pengajuannya_sendiri(): void
    {
        $mhsA = User::factory()->mahasiswa()->create(['nama' => 'Nadia']);
        $mhsB = User::factory()->mahasiswa()->create(['nama' => 'Gilang']);
        $dosen = Dosen::factory()->create();

        $punyaA = Pengajuan::factory()->create([
            'mahasiswa_id' => $mhsA->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Judul Nadia',
        ]);
        Pengajuan::factory()->create([
            'mahasiswa_id' => $mhsB->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Judul Gilang',
        ]);

        Sanctum::actingAs($mhsA);

        $response = $this->getJson('/api/pengajuans');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame($punyaA->id, $data[0]['id']);
        $this->assertSame('Judul Nadia', $data[0]['judul']);
    }

    public function test_mahasiswa_tidak_bisa_melihat_pengajuan_mahasiswa_lain_via_show(): void
    {
        $mhsA = User::factory()->mahasiswa()->create();
        $mhsB = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create();

        $pengajuanB = Pengajuan::factory()->create([
            'mahasiswa_id' => $mhsB->id,
            'dosen_id' => $dosen->id,
        ]);

        Sanctum::actingAs($mhsA);

        $response = $this->getJson('/api/pengajuans/'.$pengajuanB->id);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
        $this->assertIsString($response->json('request_id'));
    }

    public function test_dosen_hanya_melihat_pengajuan_yang_ditujukan_kepadanya(): void
    {
        $dosenUserA = User::factory()->dosen()->create(['nama' => 'Dr. Hendra']);
        $dosenUserB = User::factory()->dosen()->create(['nama' => 'Dr. Ratna']);
        $dosenA = Dosen::factory()->create(['user_id' => $dosenUserA->id]);
        $dosenB = Dosen::factory()->create(['user_id' => $dosenUserB->id]);

        $untukA = Pengajuan::factory()->create([
            'dosen_id' => $dosenA->id,
            'judul' => 'Untuk Hendra',
        ]);
        Pengajuan::factory()->create([
            'dosen_id' => $dosenB->id,
            'judul' => 'Untuk Ratna',
        ]);

        Sanctum::actingAs($dosenUserA);

        $response = $this->getJson('/api/pengajuans');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame($untukA->id, $data[0]['id']);
        $this->assertSame('Untuk Hendra', $data[0]['judul']);
    }

    public function test_dosen_a_tidak_bisa_melihat_pengajuan_dosen_b_via_show(): void
    {
        $dosenUserA = User::factory()->dosen()->create(['nama' => 'Dr. Hendra']);
        $dosenUserB = User::factory()->dosen()->create(['nama' => 'Dr. Ratna']);
        $dosenA = Dosen::factory()->create(['user_id' => $dosenUserA->id]);
        $dosenB = Dosen::factory()->create(['user_id' => $dosenUserB->id]);

        $untukB = Pengajuan::factory()->create([
            'dosen_id' => $dosenB->id,
            'judul' => 'Untuk Ratna',
        ]);

        Sanctum::actingAs($dosenUserA);

        $response = $this->getJson('/api/pengajuans/'.$untukB->id);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_dosen_bisa_melihat_detail_pengajuan_yang_ditujukan_kepadanya(): void
    {
        $dosenUser = User::factory()->dosen()->create(['nama' => 'Dr. Hendra']);
        $dosen = Dosen::factory()->create(['user_id' => $dosenUser->id, 'nidn' => '9999999999']);
        $mhs = User::factory()->mahasiswa()->create(['nama' => 'Nadia']);

        $pengajuan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mhs->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Judul Nadia',
            'status' => StatusPengajuan::Diajukan,
        ]);

        Sanctum::actingAs($dosenUser);

        $response = $this->getJson('/api/pengajuans/'.$pengajuan->id);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $pengajuan->id)
            ->assertJsonPath('data.judul', 'Judul Nadia')
            ->assertJsonPath('data.status', 'diajukan')
            ->assertJsonPath('data.mahasiswa.nama', 'Nadia')
            ->assertJsonPath('data.dosen.nama', 'Dr. Hendra');
    }

    public function test_kaprodi_melihat_semua_dan_bisa_filter_status_dan_q(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create();
        $mhs1 = User::factory()->mahasiswa()->create(['nama' => 'Nadia']);
        $mhs2 = User::factory()->mahasiswa()->create(['nama' => 'Gilang']);

        $diajukan = Pengajuan::factory()->create([
            'mahasiswa_id' => $mhs1->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Sistem Kuota Bimbingan',
            'status' => StatusPengajuan::Diajukan,
        ]);
        Pengajuan::factory()->create([
            'mahasiswa_id' => $mhs2->id,
            'dosen_id' => $dosen->id,
            'judul' => 'Aplikasi Lain',
            'status' => StatusPengajuan::Ditolak,
        ]);

        Sanctum::actingAs($kaprodi);

        $all = $this->getJson('/api/pengajuans');
        $all->assertStatus(200);
        $this->assertCount(2, $all->json('data'));

        $byStatus = $this->getJson('/api/pengajuans?status=diajukan');
        $byStatus->assertStatus(200);
        $this->assertCount(1, $byStatus->json('data'));
        $this->assertSame($diajukan->id, $byStatus->json('data.0.id'));

        $byQ = $this->getJson('/api/pengajuans?q=Kuota');
        $byQ->assertStatus(200);
        $this->assertCount(1, $byQ->json('data'));
        $this->assertSame($diajukan->id, $byQ->json('data.0.id'));

        $byNama = $this->getJson('/api/pengajuans?q=Nadia');
        $byNama->assertStatus(200);
        $this->assertCount(1, $byNama->json('data'));
        $this->assertSame($diajukan->id, $byNama->json('data.0.id'));
    }
}
