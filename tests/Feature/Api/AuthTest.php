<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_sukses_mengembalikan_token_dan_user(): void
    {
        $user = User::factory()->mahasiswa()->create([
            'email' => 'mhs@test.local',
            'password' => 'secret123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'mhs@test.local',
            'password' => 'secret123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'mhs@test.local')
            ->assertJsonPath('data.user.role', 'mahasiswa')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertIsString($response->json('data.token'));
        $this->assertNotSame('', $response->json('data.token'));
        $this->assertIsString($response->json('meta.request_id'));
        $this->assertNotSame('', $response->json('meta.request_id'));
        $this->assertArrayNotHasKey('password', $response->json('data.user'));
    }

    public function test_login_gagal_password_salah_mengembalikan_401(): void
    {
        User::factory()->mahasiswa()->create([
            'email' => 'mhs@test.local',
            'password' => 'secret123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'mhs@test.local',
            'password' => 'salah',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('message', 'Email atau password salah.');

        $this->assertIsString($response->json('request_id'));
        $this->assertArrayNotHasKey('data', $response->json());
    }

    public function test_login_gagal_validasi_mengembalikan_422(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'bukan-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['message', 'code', 'errors' => ['email', 'password'], 'request_id']);
    }

    public function test_akses_tanpa_token_mengembalikan_401(): void
    {
        $response = $this->getJson('/api/me');

        $response->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->assertIsString($response->json('request_id'));
    }

    public function test_me_dengan_token_valid_mengembalikan_user(): void
    {
        $user = User::factory()->dosen()->create([
            'email' => 'dosen@test.local',
            'password' => 'secret123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'dosen@test.local',
            'password' => 'secret123',
        ])->assertStatus(200);

        $token = $login->json('data.token');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'dosen@test.local')
            ->assertJsonPath('data.role', 'dosen')
            ->assertJsonStructure(['data' => ['id', 'nama', 'email', 'role', 'dosen_id'], 'meta' => ['request_id']]);
    }

    public function test_logout_mencabut_token(): void
    {
        $user = User::factory()->mahasiswa()->create([
            'email' => 'mhs@test.local',
            'password' => 'secret123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'mhs@test.local',
            'password' => 'secret123',
        ])->assertStatus(200);

        $token = $login->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertStatus(204);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_akses_lintas_peran_ditolak_403(): void
    {
        Route::middleware(['auth:sanctum', 'role:kaprodi'])
            ->get('/api/_test/kaprodi-only', fn () => response()->json(['data' => ['ok' => true]]));

        $mahasiswa = User::factory()->mahasiswa()->create([
            'password' => 'secret123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $mahasiswa->email,
            'password' => 'secret123',
        ])->assertStatus(200);

        $token = $login->json('data.token');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/_test/kaprodi-only');

        $response->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertIsString($response->json('request_id'));
    }

    public function test_role_yang_sesuai_diizinkan(): void
    {
        Route::middleware(['auth:sanctum', 'role:kaprodi'])
            ->get('/api/_test/kaprodi-only-2', fn () => response()->json(['data' => ['ok' => true]]));

        $kaprodi = User::factory()->kaprodi()->create([
            'password' => 'secret123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $kaprodi->email,
            'password' => 'secret123',
        ])->assertStatus(200);

        $token = $login->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/_test/kaprodi-only-2')
            ->assertStatus(200)
            ->assertJsonPath('data.ok', true);
    }
}
