<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Fixtures\Concurrency\PengajuanServiceVarianTanpaCekStatus;
use Tests\TestCase;

class PengajuanConcurrencyE07Test extends TestCase
{
    private const EMAIL_PREFIX = 'e07-concurrency-';
    private const ROUNDS_PER_COMBINATION = 3;

    protected function tearDown(): void
    {
        if (app()->bound('db')) {
            try {
                $this->cleanupE07Data();
            } catch (\Throwable) {
                // Jangan menelan error cleanup asli di atas error test.
            }
        }

        parent::tearDown();
    }

    public function test_e07_setujui_vs_setujui(): void
    {
        $this->jalankanKombinasi('setujui', 'setujui');
    }

    public function test_e07_setujui_vs_tolak(): void
    {
        $this->jalankanKombinasi('setujui', 'tolak');
    }

    public function test_e07_tolak_vs_setujui(): void
    {
        $this->jalankanKombinasi('tolak', 'setujui');
    }

    public function test_e07_tolak_vs_tolak(): void
    {
        $this->jalankanKombinasi('tolak', 'tolak');
    }

    public function test_e07_kontrol_negatif_varian_tanpa_cek_status_menghasilkan_keadaan_tidak_konsisten(): void
    {
        // Beberapa putaran karena balapan bisa nondeterministik; cukup satu putaran
        // yang menunjukkan inkonsistensi untuk membuktikan varian salah.
        $inkonsisten = null;

        for ($round = 1; $round <= 5; $round++) {
            $scenario = $this->siapkanSkenario("negatif-r{$round}");

            $hasil = $this->jalankanDuaProsesParalel(
                $scenario,
                [
                    ['action' => 'setujui', 'aktor_user_id' => $scenario['dosen_user_id'], 'alasan' => null],
                    ['action' => 'tolak', 'aktor_user_id' => $scenario['kaprodi_user_id'], 'alasan' => 'Ditolak Kaprodi (varian salah).'],
                ],
                PengajuanServiceVarianTanpaCekStatus::class,
                "negatif-r{$round}"
            );

            $state = $this->ambilState($scenario);
            $this->laporkan("KONTROL NEGATIF (TANPA CEK STATUS) ROUND {$round}", $hasil, $scenario, $state);

            $terisi = $state['terisi'];
            $pembimbingAktif = $state['pembimbing_aktif'];
            $status = $state['status'];
            $sukses = count(array_filter($hasil, static fn (array $r) => ($r['ok'] ?? false) === true));

            // Inkonsistensi A (contoh di prompt): status ditolak tapi pembimbing aktif ada dan terisi bertambah.
            if ($status === StatusPengajuan::Ditolak->value && $pembimbingAktif > 0 && $terisi > 0) {
                $inkonsisten = compact('round', 'terisi', 'pembimbingAktif', 'status', 'sukses') + ['bentuk' => 'A:status_ditolak_tapi_pembimbing_aktif_dan_terisi_bertambah'];

                break;
            }

            // Inkonsistensi B: dua keputusan sama-sama "sukses" (tidak ada 409 SUDAH_DIPUTUSKAN).
            if ($sukses > 1) {
                $inkonsisten = compact('round', 'terisi', 'pembimbingAktif', 'status', 'sukses') + ['bentuk' => 'B:dua_keputusan_sama_sama_sukses'];

                break;
            }
        }

        $this->assertNotNull($inkonsisten, 'Varian tanpa cek status harus terbukti menghasilkan keadaan tidak konsisten dalam 5 putaran.');
        $this->assertTrue(
            ($inkonsisten['sukses'] ?? 0) > 1
            || (($inkonsisten['status'] ?? null) === StatusPengajuan::Ditolak->value
                && ($inkonsisten['pembimbingAktif'] ?? 0) > 0
                && ($inkonsisten['terisi'] ?? 0) > 0),
            'Harus terbukti inkonsisten: dua sukses, atau status ditolak tapi pembimbing aktif ada dan terisi bertambah. Aktual: ' . json_encode($inkonsisten, JSON_UNESCAPED_UNICODE)
        );
    }

    private function jalankanKombinasi(string $actionDosen, string $actionKaprodi): void
    {
        for ($round = 1; $round <= self::ROUNDS_PER_COMBINATION; $round++) {
            $label = "{$actionDosen}-{$actionKaprodi}-r{$round}";
            $scenario = $this->siapkanSkenario($label);

            $hasil = $this->jalankanDuaProsesParalel(
                $scenario,
                [
                    ['action' => $actionDosen, 'aktor_user_id' => $scenario['dosen_user_id'], 'alasan' => $actionDosen === 'tolak' ? 'Ditolak oleh dosen tujuan.' : null],
                    ['action' => $actionKaprodi, 'aktor_user_id' => $scenario['kaprodi_user_id'], 'alasan' => $actionKaprodi === 'tolak' ? 'Ditolak oleh Kaprodi.' : null],
                ],
                PengajuanService::class,
                $label
            );

            $state = $this->ambilState($scenario);
            $this->laporkan("E-07 {$actionDosen} vs {$actionKaprodi} (round {$round})", $hasil, $scenario, $state);

            $sukses = array_values(array_filter($hasil, static fn (array $r) => ($r['ok'] ?? false) === true));
            $gagalSudahDiputuskan = array_values(array_filter(
                $hasil,
                static fn (array $r) => ($r['ok'] ?? false) === false && ($r['error_code'] ?? null) === 'SUDAH_DIPUTUSKAN'
            ));

            $this->assertCount(2, $hasil, "[$label] Harus ada 2 hasil proses.");
            $this->assertCount(1, $sukses, "[$label] Tepat 1 proses harus sukses.");
            $this->assertCount(1, $gagalSudahDiputuskan, "[$label] Tepat 1 proses harus gagal SUDAH_DIPUTUSKAN.");

            $pemenangAction = $sukses[0]['action'] ?? null;
            $this->assertNotNull($pemenangAction, "[$label] Action pemenang harus ada.");

            if ($pemenangAction === 'setujui') {
                $this->assertSame(StatusPengajuan::Disetujui->value, $state['status'], "[$label] Status akhir harus disetujui.");
                $this->assertSame(1, $state['terisi'], "[$label] Terisi harus bertambah tepat 1.");
                $this->assertSame(1, $state['pembimbing_aktif'], "[$label] Harus ada tepat 1 pembimbing aktif.");
            } elseif ($pemenangAction === 'tolak') {
                $this->assertSame(StatusPengajuan::Ditolak->value, $state['status'], "[$label] Status akhir harus ditolak.");
                $this->assertSame(0, $state['terisi'], "[$label] Terisi tidak boleh berubah.");
                $this->assertSame(0, $state['pembimbing_aktif'], "[$label] Pembimbing aktif tidak boleh ada.");
            } else {
                $this->fail("[$label] Action pemenang tidak dikenal: {$pemenangAction}");
            }
        }
    }

    /**
     * @return array{dosen_id:int,dosen_user_id:int,kaprodi_user_id:int,pengajuan_id:int,label:string}
     */
    private function siapkanSkenario(string $label): array
    {
        $this->pastikanDatabaseAman();

        $suffix = substr(md5($label . microtime(true) . random_int(0, PHP_INT_MAX)), 0, 10);

        $dosenUser = User::query()->create([
            'nama' => "E07 Dosen {$suffix}",
            'email' => self::EMAIL_PREFIX . "dosen-{$suffix}@test.local",
            'password' => 'password',
            'role' => Role::Dosen,
        ]);

        $dosen = Dosen::query()->create([
            'user_id' => $dosenUser->id,
            'nidn' => "E07{$suffix}",
            'kuota' => 5,
            'terisi' => 0,
        ]);

        $kaprodi = User::query()->create([
            'nama' => "E07 Kaprodi {$suffix}",
            'email' => self::EMAIL_PREFIX . "kaprodi-{$suffix}@test.local",
            'password' => 'password',
            'role' => Role::Kaprodi,
        ]);

        $mahasiswa = User::query()->create([
            'nama' => "E07 Mhs {$suffix}",
            'email' => self::EMAIL_PREFIX . "mhs-{$suffix}@test.local",
            'password' => 'password',
            'role' => Role::Mahasiswa,
        ]);

        $pengajuan = Pengajuan::query()->create([
            'mahasiswa_id' => $mahasiswa->id,
            'dosen_id' => $dosen->id,
            'judul' => "E07 Judul {$suffix}",
            'deskripsi' => "Deskripsi E07 {$suffix}",
            'status' => StatusPengajuan::Diajukan,
        ]);

        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException(
                'Transaksi aktif terdeteksi (level=' . DB::transactionLevel() . '); data uji belum committed.'
            );
        }

        $this->assertSame('gradpath_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame(0, $this->terisiDosen($dosen->id));

        return [
            'dosen_id' => $dosen->id,
            'dosen_user_id' => $dosenUser->id,
            'kaprodi_user_id' => $kaprodi->id,
            'pengajuan_id' => $pengajuan->id,
            'label' => $label,
        ];
    }

    /**
     * @param array{dosen_id:int,dosen_user_id:int,kaprodi_user_id:int,pengajuan_id:int,label:string} $scenario
     * @param array<int,array{action:string,aktor_user_id:int,alasan:?string}> $workers
     * @return array<int, array<string, mixed>>
     */
    private function jalankanDuaProsesParalel(array $scenario, array $workers, string $serviceClass, string $label): array
    {
        $tmpDir = storage_path('app/e07-' . $label . '-' . uniqid('', true));
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }

        $startAtPath = $tmpDir . DIRECTORY_SEPARATOR . 'start_at_us.txt';
        $processes = [];
        $pipesList = [];

        try {
            foreach (array_values($workers) as $idx => $worker) {
                $readyPath = $tmpDir . DIRECTORY_SEPARATOR . "ready-{$idx}.json";
                $resultPath = $tmpDir . DIRECTORY_SEPARATOR . "result-{$idx}.json";
                $payload = [
                    'database' => 'gradpath_test',
                    'pengajuan_id' => $scenario['pengajuan_id'],
                    'aktor_user_id' => $worker['aktor_user_id'],
                    'action' => $worker['action'],
                    'alasan' => $worker['alasan'],
                    'start_at_path' => $startAtPath,
                    'service_class' => $serviceClass,
                    'ready_path' => $readyPath,
                    'result_path' => $resultPath,
                ];

                $payloadPath = $tmpDir . DIRECTORY_SEPARATOR . "payload-{$idx}.json";
                file_put_contents($payloadPath, json_encode($payload, JSON_UNESCAPED_UNICODE));

                $cmd = escapeshellarg(PHP_BINARY)
                    . ' ' . escapeshellarg(base_path('tests/Fixtures/Concurrency/E07Worker.php'))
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
                    'pengajuan_id' => $scenario['pengajuan_id'],
                    'action' => $worker['action'],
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
                    'action' => $pipesList[$idx]['action'],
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
                        'action' => $out['action'],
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
            throw new RuntimeException("Tes dihentikan: DATABASE()={$actual}, bukan gradpath_test.");
        }

        $configDb = (string) config('database.connections.mysql.database');
        if ($configDb !== 'gradpath_test') {
            throw new RuntimeException("Tes dihentikan: config DB={$configDb}, bukan gradpath_test.");
        }
    }

    private function cleanupE07Data(): void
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
     * @param array{dosen_id:int,dosen_user_id:int,kaprodi_user_id:int,pengajuan_id:int,label:string} $scenario
     * @return array{status:string,terisi:int,pembimbing_aktif:int}
     */
    private function ambilState(array $scenario): array
    {
        return [
            'status' => (string) DB::table('pengajuans')->where('id', $scenario['pengajuan_id'])->value('status'),
            'terisi' => $this->terisiDosen($scenario['dosen_id']),
            'pembimbing_aktif' => $this->jumlahPembimbingAktifDosen($scenario['dosen_id']),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $hasil
     * @param array{dosen_id:int,dosen_user_id:int,kaprodi_user_id:int,pengajuan_id:int,label:string} $scenario
     * @param array{status:string,terisi:int,pembimbing_aktif:int} $state
     */
    private function laporkan(string $judul, array $hasil, array $scenario, array $state): void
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
        $lines[] = 'STATUS_AKHIR=' . $state['status'];
        $lines[] = 'TERISI=' . $state['terisi'];
        $lines[] = 'PEMBIMBING_AKTIF_DOSEN=' . $state['pembimbing_aktif'];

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
