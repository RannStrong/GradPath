<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Support\Facades\DB;

use RuntimeException;
use Tests\Fixtures\Concurrency\PengajuanServiceVarianSalah;
use Tests\TestCase;

class PengajuanConcurrencyE01Test extends TestCase
{
    private const EMAIL_PREFIX = 'e01-concurrency-';

    protected function tearDown(): void
    {
        if (app()->bound('db')) {
            try {
                $this->cleanupE01Data();
            } catch (\Throwable) {
                // Jangan menelan error cleanup asli di atas error test.
            }
        }

        parent::tearDown();
    }

    public function test_e01_service_asli_menahan_persetujuan_bersamaan(): void
    {
        $scenario = $this->siapkanSkenario();

        $hasil = $this->jalankanTigaProsesParalel(
            $scenario,
            PengajuanService::class,
            'service-asli'
        );

        $this->laporkan('SERVICE ASLI (E-01)', $hasil, $scenario);

        $sukses = array_values(array_filter($hasil, static fn (array $r) => ($r['ok'] ?? false) === true));
        $gagalKuota = array_values(array_filter(
            $hasil,
            static fn (array $r) => ($r['ok'] ?? false) === false && ($r['error_code'] ?? null) === 'KUOTA_PENUH'
        ));

        $this->assertCount(3, $hasil, 'Harus ada 3 hasil proses.');
        $this->assertCount(1, $sukses, 'Tepat 1 proses harus sukses.');
        $this->assertCount(2, $gagalKuota, 'Tepat 2 proses harus gagal KUOTA_PENUH.');

        $this->assertSame(5, $this->terisiDosen($scenario['dosen_id']));
        $this->assertSame(1, $this->jumlahPembimbingAktifDosen($scenario['dosen_id']));
        $this->assertSame(2, $this->jumlahPengajuanMasihDiajukan($scenario['pengajuan_ids']));

        $pemenang = $sukses[0]['pengajuan_id'] ?? null;
        $this->assertNotNull($pemenang);
        $this->assertContains($pemenang, $scenario['pengajuan_ids']);
        $this->assertSame('disetujui', Pengajuan::query()->findOrFail($pemenang)->status->value);
    }

    public function test_e01_kontrol_negatif_varian_salah_terbukti_melanggar_kuota(): void
    {
        $scenario = $this->siapkanSkenario();

        $hasil = $this->jalankanTigaProsesParalel(
            $scenario,
            PengajuanServiceVarianSalah::class,
            'varian-salah'
        );

        $this->laporkan('KONTROL NEGATIF (VARIAN SALAH)', $hasil, $scenario);

        $sukses = array_values(array_filter($hasil, static fn (array $r) => ($r['ok'] ?? false) === true));

        $this->assertCount(3, $hasil, 'Harus ada 3 hasil proses.');
        $this->assertGreaterThan(1, count($sukses), 'Varian salah harus terbukti melanggar: lebih dari 1 proses sukses.');
        $this->assertGreaterThan(1, $this->jumlahPembimbingAktifDosen($scenario['dosen_id']), 'Varian salah harus terbukti melanggar: pembimbing aktif melebihi slot kuota yang tersisa (hanya 1 slot dari kuota 5, terisi awal 4).');
        $this->assertSame(5, $this->terisiDosen($scenario['dosen_id']), 'Nilai absolut varian salah harus menulis terisi=5 sehingga CHECK tidak terpicu.');
    }

    /**
     * @return array{dosen_id:int,dosen_user_id:int,pengajuan_ids:array<int,int>}
     */
    private function siapkanSkenario(): array
    {
        $this->pastikanDatabaseAman();

        // Bersihkan sisa run sebelumnya (hanya setelah guard lolos).
        $this->cleanupE01Data();

        $dosenUser = User::query()->create([
            'nama' => 'E01 Dosen',
            'email' => self::EMAIL_PREFIX . 'dosen@test.local',
            'password' => 'password',
            'role' => Role::Dosen,
        ]);

        $dosen = Dosen::query()->create([
            'user_id' => $dosenUser->id,
            'nidn' => 'E01-NIDN-0001',
            'kuota' => 5,
            'terisi' => 4,
        ]);

        $pengajuanIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $mhs = User::query()->create([
                'nama' => "E01 Mahasiswa {$i}",
                'email' => self::EMAIL_PREFIX . "mhs{$i}@test.local",
                'password' => 'password',
                'role' => Role::Mahasiswa,
            ]);

            $pengajuan = Pengajuan::query()->create([
                'mahasiswa_id' => $mhs->id,
                'dosen_id' => $dosen->id,
                'judul' => "E01 Judul {$i}",
                'deskripsi' => "Deskripsi E01 {$i}",
                'status' => StatusPengajuan::Diajukan,
            ]);

            $pengajuanIds[] = $pengajuan->id;
        }

        // Pastikan data benar-benar committed dan terlihat oleh proses lain.
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException(
                'Transaksi aktif terdeteksi (level=' . DB::transactionLevel() . '); data uji belum committed.'
            );
        }

        $this->assertSame('gradpath_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame(4, $this->terisiDosen($dosen->id));
        $this->assertSame(3, Pengajuan::query()->whereIn('id', $pengajuanIds)->count());

        return [
            'dosen_id' => $dosen->id,
            'dosen_user_id' => $dosenUser->id,
            'pengajuan_ids' => $pengajuanIds,
        ];
    }

    /**
     * @param array{dosen_id:int,dosen_user_id:int,pengajuan_ids:array<int,int>} $scenario
     * @return array<int, array<string, mixed>>
     */
    private function jalankanTigaProsesParalel(array $scenario, string $serviceClass, string $label): array
    {
        $tmpDir = storage_path('app/e01-' . $label . '-' . uniqid('', true));
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }

        $startAtPath = $tmpDir . DIRECTORY_SEPARATOR . 'start_at_us.txt';
        $processes = [];
        $pipesList = [];

        try {
            foreach ($scenario['pengajuan_ids'] as $idx => $pengajuanId) {
                $readyPath = $tmpDir . DIRECTORY_SEPARATOR . "ready-{$idx}.json";
                $resultPath = $tmpDir . DIRECTORY_SEPARATOR . "result-{$idx}.json";
                $payload = [
                    'database' => 'gradpath_test',
                    'pengajuan_id' => $pengajuanId,
                    'aktor_user_id' => $scenario['dosen_user_id'],
                    'start_at_path' => $startAtPath,
                    'service_class' => $serviceClass,
                    'ready_path' => $readyPath,
                    'result_path' => $resultPath,
                ];

                $payloadPath = $tmpDir . DIRECTORY_SEPARATOR . "payload-{$idx}.json";
                file_put_contents($payloadPath, json_encode($payload, JSON_UNESCAPED_UNICODE));

                $cmd = escapeshellarg(PHP_BINARY)
                    . ' ' . escapeshellarg(base_path('tests/Fixtures/Concurrency/E01Worker.php'))
                    . ' ' . escapeshellarg($payloadPath);

                $descriptors = [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ];

                $env = $this->envUntukWorker();
                $proc = proc_open($cmd, $descriptors, $pipes, base_path(), $env);

                if (! is_resource($proc)) {
                    throw new RuntimeException('Gagal menjalankan proses worker.');
                }

                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);

                $processes[$idx] = $proc;
                $pipesList[$idx] = [
                    'stdout' => $pipes[1],
                    'stderr' => $pipes[2],
                    'ready_path' => $readyPath,
                    'result_path' => $resultPath,
                    'pengajuan_id' => $pengajuanId,
                ];
            }

            // Pastikan semua worker sudah boot dan siap sebelum start time.
            $deadline = microtime(true) + 30;
            foreach ($pipesList as $idx => $meta) {
                while (! is_file($meta['ready_path'])) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException("Worker {$idx} belum siap dalam 30 detik.");
                    }
                    usleep(10_000);
                }
            }

            // Semua siap: set waktu mulai bersama 2 detik ke depan.
            $startAtUs = (int) (microtime(true) * 1_000_000) + 2_000_000;
            file_put_contents($startAtPath, (string) $startAtUs);

            // Tunggu semua proses selesai.
            $outputs = [];
            foreach ($processes as $idx => $proc) {
                $stdout = stream_get_contents($pipesList[$idx]['stdout']);
                $stderr = stream_get_contents($pipesList[$idx]['stderr']);
                fclose($pipesList[$idx]['stdout']);
                fclose($pipesList[$idx]['stderr']);

                $exitCode = proc_close($proc);
                $resultPath = $pipesList[$idx]['result_path'];
                $result = null;
                if (is_file($resultPath)) {
                    $decoded = json_decode((string) file_get_contents($resultPath), true);
                    if (is_array($decoded)) {
                        $result = $decoded;
                    }
                }

                $outputs[$idx] = [
                    'pengajuan_id' => $pipesList[$idx]['pengajuan_id'],
                    'exit_code' => $exitCode,
                    'stdout' => $stdout,
                    'stderr' => $stderr,
                    'result' => $result,
                ];
            }

            $hasil = [];
            foreach ($outputs as $idx => $out) {
                $result = $out['result'];
                if (! is_array($result)) {
                    $result = [
                        'ok' => false,
                        'pengajuan_id' => $out['pengajuan_id'],
                        'error_code' => 'NO_RESULT',
                        'exit_code' => $out['exit_code'],
                        'stderr' => $out['stderr'],
                        'stdout' => $out['stdout'],
                    ];
                }
                $hasil[] = $result;
            }

            return $hasil;
        } finally {
            foreach ($processes as $proc) {
                if (is_resource($proc)) {
                    @proc_terminate($proc);
                    @proc_close($proc);
                }
            }
            $this->hapusDirektori($tmpDir);
        }
    }

    /**
     * @return array<string, string>
     */
    private function envUntukWorker(): array
    {
        $base = [];
        foreach (array_merge($_SERVER, $_ENV) as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $base[$k] = $v;
            }
        }
        foreach (['SystemRoot', 'SYSTEMROOT', 'ComSpec', 'COMSPEC', 'PATH', 'Path', 'TEMP', 'TMP', 'APPDATA', 'LOCALAPPDATA', 'USERPROFILE', 'HOMEPATH', 'HOMEDRIVE'] as $k) {
            $v = getenv($k);
            if ($v !== false && ! isset($base[$k])) {
                $base[$k] = $v;
            }
        }

        $base['DB_CONNECTION'] = 'mysql';
        $base['DB_HOST'] = (string) env('DB_HOST', '127.0.0.1');
        $base['DB_PORT'] = (string) env('DB_PORT', '3306');
        $base['DB_DATABASE'] = 'gradpath_test';
        $base['DB_USERNAME'] = (string) env('DB_USERNAME', 'root');
        $base['DB_PASSWORD'] = (string) env('DB_PASSWORD', '');
        $base['APP_ENV'] = 'testing';

        return $base;
    }

    private function pastikanDatabaseAman(): void
    {
        $actual = DB::selectOne('SELECT DATABASE() AS db')->db ?? null;
        if ($actual !== 'gradpath_test') {
            throw new RuntimeException(
                "Tes dihentikan: DATABASE()={$actual}, bukan gradpath_test."
            );
        }

        $configDb = (string) config('database.connections.mysql.database');
        if ($configDb !== 'gradpath_test') {
            throw new RuntimeException(
                "Tes dihentikan: config DB={$configDb}, bukan gradpath_test."
            );
        }
    }

    private function cleanupE01Data(): void
    {
        $this->pastikanDatabaseAman();

        $userIds = User::query()
            ->where('email', 'like', self::EMAIL_PREFIX . '%')
            ->pluck('id')
            ->all();

        if (empty($userIds)) {
            $this->assertDatabaseNameMasihAman();

            return;
        }

        $dosenIds = Dosen::query()->whereIn('user_id', $userIds)->pluck('id')->all();
        $pengajuanIds = Pengajuan::query()
            ->whereIn('mahasiswa_id', $userIds)
            ->orWhereIn('dosen_id', $dosenIds)
            ->pluck('id')
            ->all();

        DB::table('pembimbings')
            ->whereIn('mahasiswa_id', $userIds)
            ->orWhereIn('dosen_id', $dosenIds)
            ->orWhereIn('pengajuan_id', $pengajuanIds)
            ->delete();

        DB::table('pengajuans')
            ->whereIn('id', $pengajuanIds)
            ->orWhereIn('mahasiswa_id', $userIds)
            ->orWhereIn('dosen_id', $dosenIds)
            ->delete();

        DB::table('dosens')
            ->whereIn('id', $dosenIds)
            ->orWhereIn('user_id', $userIds)
            ->delete();

        DB::table('users')->whereIn('id', $userIds)->delete();

        $this->assertDatabaseNameMasihAman();
    }

    private function assertDatabaseNameMasihAman(): void
    {
        $actual = DB::selectOne('SELECT DATABASE() AS db')->db ?? null;
        if ($actual !== 'gradpath_test') {
            throw new RuntimeException("Koneksi DB berubah setelah operasi: {$actual}");
        }
    }

    private function terisiDosen(int $dosenId): int
    {
        return (int) DB::table('dosens')->where('id', $dosenId)->value('terisi');
    }

    private function jumlahPembimbingAktifDosen(int $dosenId): int
    {
        return (int) DB::table('pembimbings')
            ->where('dosen_id', $dosenId)
            ->where('aktif', 1)
            ->count();
    }

    /**
     * @param array<int,int> $pengajuanIds
     */
    private function jumlahPengajuanMasihDiajukan(array $pengajuanIds): int
    {
        return (int) DB::table('pengajuans')
            ->whereIn('id', $pengajuanIds)
            ->where('status', StatusPengajuan::Diajukan->value)
            ->count();
    }

    /**
     * @param array<int, array<string, mixed>> $hasil
     * @param array{dosen_id:int,dosen_user_id:int,pengajuan_ids:array<int,int>} $scenario
     */
    private function laporkan(string $judul, array $hasil, array $scenario): void
    {
        $lines = [];
        $lines[] = '';
        $lines[] = "==== {$judul} ====";
        $lines[] = 'DATABASE=' . (DB::selectOne('SELECT DATABASE() AS db')->db ?? 'null');
        foreach ($hasil as $i => $row) {
            $lines[] = 'P' . ($i + 1) . ': ' . json_encode($row, JSON_UNESCAPED_UNICODE);
        }

        $ok = count(array_filter($hasil, static fn (array $r) => ($r['ok'] ?? false) === true));
        $codes = array_map(static fn (array $r) => $r['error_code'] ?? null, $hasil);
        $lines[] = 'SUKSES=' . $ok;
        $lines[] = 'ERROR_CODES=' . json_encode($codes, JSON_UNESCAPED_UNICODE);
        $lines[] = 'TERISI=' . $this->terisiDosen($scenario['dosen_id']);
        $lines[] = 'PEMBIMBING_AKTIF_DOSEN=' . $this->jumlahPembimbingAktifDosen($scenario['dosen_id']);
        $lines[] = 'PENGAJUAN_DIAJUKAN_TERSISA=' . $this->jumlahPengajuanMasihDiajukan($scenario['pengajuan_ids']);

        fwrite(STDERR, implode(PHP_EOL, $lines) . PHP_EOL);
    }

    private function hapusDirektori(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->hapusDirektori($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
