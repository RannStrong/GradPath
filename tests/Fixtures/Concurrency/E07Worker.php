<?php

declare(strict_types=1);

use App\Exceptions\PengajuanException;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$arg = $argv[1] ?? '{}';
if (is_string($arg) && is_file($arg)) {
    $raw = (string) file_get_contents($arg);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $payload = json_decode($raw, true);
} else {
    $payload = json_decode($arg, true);
}
if (! is_array($payload)) {
    fwrite(STDERR, "Payload JSON tidak valid.\n");
    exit(2);
}

$resultPath = $payload['result_path'] ?? null;
$readyPath = $payload['ready_path'] ?? null;
$startAtPath = $payload['start_at_path'] ?? null;
$startAtUs = (int) ($payload['start_at_us'] ?? 0);
$database = (string) ($payload['database'] ?? 'gradpath_test');
$pengajuanId = (int) ($payload['pengajuan_id'] ?? 0);
$aktorUserId = (int) ($payload['aktor_user_id'] ?? 0);
$serviceClass = (string) ($payload['service_class'] ?? PengajuanService::class);
$action = (string) ($payload['action'] ?? 'setujui');
$alasan = $payload['alasan'] ?? null;

$writeResult = static function (array $result) use ($resultPath): void {
    $json = json_encode($result, JSON_UNESCAPED_UNICODE);
    if (is_string($resultPath) && $resultPath !== '') {
        file_put_contents($resultPath, $json);
    }
    echo $json;
};

try {
    require __DIR__ . '/../../../vendor/autoload.php';
    $app = require __DIR__ . '/../../../bootstrap/app.php';

    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    config(['database.connections.mysql.database' => $database]);
    DB::purge('mysql');
    DB::reconnect('mysql');

    $actual = DB::selectOne('SELECT DATABASE() AS db')->db ?? null;
    if ($actual !== 'gradpath_test') {
        throw new RuntimeException(
            "Worker menolak berjalan: DATABASE()={$actual}, diharapkan gradpath_test."
        );
    }

    if (is_string($readyPath) && $readyPath !== '') {
        file_put_contents($readyPath, (string) microtime(true));
    }

    // Tunggu sampai waktu mulai bersama (mikrodetik) tersedia.
    if (is_string($startAtPath) && $startAtPath !== '') {
        $deadline = microtime(true) + 60;
        while (! is_file($startAtPath)) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Timeout menunggu start_at_path.');
            }
            usleep(1000);
        }
        $startAtUs = (int) trim((string) file_get_contents($startAtPath));
    }

    if ($startAtUs <= 0) {
        throw new RuntimeException('start_at_us tidak valid.');
    }

    while ((int) (microtime(true) * 1_000_000) < $startAtUs) {
        usleep(100);
    }
    while ((int) (microtime(true) * 1_000_000) < $startAtUs) {
        // spin singkat untuk presisi
    }

    $aktor = User::query()->findOrFail($aktorUserId);

    /** @var object $service */
    $service = $app->make($serviceClass);

    if ($action === 'setujui') {
        $result = $service->setujui($pengajuanId, $aktor);
    } elseif ($action === 'tolak') {
        $result = $service->tolak($pengajuanId, $aktor, is_string($alasan) ? $alasan : 'Ditolak pada uji E-07.');
    } else {
        throw new RuntimeException("Action tidak dikenal: {$action}");
    }

    if (! $result instanceof Pengajuan) {
        throw new RuntimeException('Service tidak mengembalikan Pengajuan.');
    }

    $writeResult([
        'ok' => true,
        'action' => $action,
        'pengajuan_id' => $result->id,
        'status' => $result->status->value,
        'error_code' => null,
        'worker_pid' => getmypid(),
    ]);
    exit(0);
} catch (PengajuanException $e) {
    $writeResult([
        'ok' => false,
        'action' => $action,
        'pengajuan_id' => $pengajuanId,
        'status' => null,
        'error_code' => $e->errorCode,
        'http_status' => $e->status,
        'worker_pid' => getmypid(),
    ]);
    exit(0);
} catch (Throwable $e) {
    $writeResult([
        'ok' => false,
        'action' => $action,
        'pengajuan_id' => $pengajuanId,
        'status' => null,
        'error_code' => 'EXCEPTION',
        'message' => $e->getMessage(),
        'class' => get_class($e),
        'worker_pid' => getmypid(),
    ]);
    exit(1);
}
