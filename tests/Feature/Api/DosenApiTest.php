<?php

namespace Tests\Feature\Api;

use App\Models\Dosen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DosenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_kaprodi_dapat_mengubah_kuota_dosen(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);

        Sanctum::actingAs($kaprodi);

        $response = $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 6,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $dosen->id)
            ->assertJsonPath('data.kuota', 6)
            ->assertJsonPath('data.terisi', 0)
            ->assertJsonPath('data.sisa_kuota', 6);

        $this->assertIsString($response->json('meta.request_id'));
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 6,
            'terisi' => 0,
        ]);
    }

    public function test_n06_kaprodi_tidak_boleh_menurunkan_kuota_di_bawah_terisi(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 4]);

        Sanctum::actingAs($kaprodi);

        $response = $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 3,
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('code', 'KUOTA_DI_BAWAH_TERISI');

        // Kuota tidak berubah.
        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 5,
            'terisi' => 4,
        ]);
    }

    public function test_kaprodi_dapat_menurunkan_kuota_sama_dengan_terisi(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 4]);

        Sanctum::actingAs($kaprodi);

        $response = $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 4,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.kuota', 4)
            ->assertJsonPath('data.terisi', 4)
            ->assertJsonPath('data.sisa_kuota', 0);

        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 4,
            'terisi' => 4,
        ]);
    }

    public function test_ubah_kuota_ditolak_untuk_bukan_kaprodi(): void
    {
        $mahasiswa = User::factory()->mahasiswa()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);

        Sanctum::actingAs($mahasiswa);

        $response = $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 6,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 5,
            'terisi' => 0,
        ]);
    }

    public function test_ubah_kuota_ditolak_untuk_dosen(): void
    {
        $dosenUser = User::factory()->dosen()->create();
        Dosen::factory()->create(['user_id' => $dosenUser->id, 'kuota' => 5, 'terisi' => 0]);
        $target = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);

        Sanctum::actingAs($dosenUser);

        $response = $this->patchJson("/api/dosens/{$target->id}/kuota", [
            'kuota' => 6,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseHas('dosens', [
            'id' => $target->id,
            'kuota' => 5,
            'terisi' => 0,
        ]);
    }

    public function test_ubah_kuota_tanpa_token_menghasilkan_401(): void
    {
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);

        $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 6,
        ])->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 5,
            'terisi' => 0,
        ]);
    }

    public function test_ubah_kuota_dengan_nilai_tidak_valid_menghasilkan_422(): void
    {
        $kaprodi = User::factory()->kaprodi()->create();
        $dosen = Dosen::factory()->create(['kuota' => 5, 'terisi' => 0]);

        Sanctum::actingAs($kaprodi);

        $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 0,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => -1,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->patchJson("/api/dosens/{$dosen->id}/kuota", [
            'kuota' => 'abc',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->patchJson("/api/dosens/{$dosen->id}/kuota", [])
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->assertDatabaseHas('dosens', [
            'id' => $dosen->id,
            'kuota' => 5,
            'terisi' => 0,
        ]);
    }
}
