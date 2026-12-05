<?php

namespace Tests\Fixtures\Concurrency;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\Dosen;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * VARIAN SALAH (hanya untuk uji kontrol negatif E-07).
 *
 * Sengaja TIDAK memeriksa ulang status setelah pengajuan dikunci.
 * Tujuan: membuktikan bahwa tanpa pemeriksaan ulang status, keputusan kedua
 * bisa menimpa keputusan pertama (keadaan tidak konsisten).
 */
class PengajuanServiceVarianTanpaCekStatus
{
    private const MAKS_PERCOBAAN = 3;

    public function setujui(int $pengajuanId, User $aktor): Pengajuan
    {
        $awal = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->find($pengajuanId);

        if ($awal === null) {
            throw PengajuanException::tidakDitemukan();
        }

        $this->pastikanBerwenang($awal, $aktor);

        return $this->jalankanTransaksiDenganRetryDeadlock(
            fn (): Pengajuan => $this->prosesPersetujuan($pengajuanId, $aktor),
        );
    }

    public function tolak(int $pengajuanId, User $aktor, ?string $alasan): Pengajuan
    {
        $alasan = is_string($alasan) ? trim($alasan) : '';
        if ($alasan === '') {
            throw PengajuanException::alasanPenolakanWajib();
        }

        $awal = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->find($pengajuanId);

        if ($awal === null) {
            throw PengajuanException::tidakDitemukan();
        }

        $this->pastikanBerwenang($awal, $aktor);

        return $this->jalankanTransaksiDenganRetryDeadlock(
            fn (): Pengajuan => $this->prosesTolak($pengajuanId, $aktor, $alasan),
        );
    }

    private function jalankanTransaksiDenganRetryDeadlock(callable $operasi): mixed
    {
        $percobaan = 0;

        while (true) {
            $percobaan++;

            try {
                return DB::transaction($operasi, 1);
            } catch (Throwable $e) {
                if ($this->adalahDeadlock($e)) {
                    if ($percobaan >= self::MAKS_PERCOBAAN) {
                        throw PengajuanException::konflikSementara($e);
                    }

                    usleep(random_int(20_000, 50_000));

                    continue;
                }

                if ($this->adalahLockTimeout($e)) {
                    throw PengajuanException::konflikSementara($e);
                }

                throw $e;
            }
        }
    }

    private function prosesPersetujuan(int $pengajuanId, User $aktor): Pengajuan
    {
        $petunjuk = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->findOrFail($pengajuanId);

        // Kunci 1: dosen.
        Dosen::query()
            ->whereKey($petunjuk->dosen_id)
            ->lockForUpdate()
            ->firstOrFail();

        // Kunci 2: pengajuan.
        $pengajuan = Pengajuan::query()
            ->whereKey($pengajuanId)
            ->lockForUpdate()
            ->firstOrFail();

        // Periksa ulang otorisasi setelah baris pengajuan dikunci.
        $this->pastikanBerwenang($pengajuan, $aktor);

        // BUG SENGAJA: TIDAK memeriksa ulang status setelah kunci.

        $affected = Dosen::query()
            ->whereKey($pengajuan->dosen_id)
            ->whereColumn('terisi', '<', 'kuota')
            ->increment('terisi');

        if ($affected !== 1) {
            $dosen = Dosen::query()
                ->select(['id', 'kuota', 'terisi'])
                ->findOrFail($pengajuan->dosen_id);

            if ($dosen->terisi >= $dosen->kuota) {
                throw PengajuanException::kuotaPenuh();
            }

            throw PengajuanException::kuotaPenuh();
        }

        $pengajuan->forceFill([
            'status' => StatusPengajuan::Disetujui,
            'alasan_penolakan' => null,
            'diputuskan_oleh' => $aktor->id,
            'diputuskan_pada' => now(),
        ])->save();

        try {
            Pembimbing::query()->create([
                'mahasiswa_id' => $pengajuan->mahasiswa_id,
                'dosen_id' => $pengajuan->dosen_id,
                'pengajuan_id' => $pengajuan->id,
                'aktif' => true,
                'mulai_pada' => now(),
            ]);
        } catch (QueryException $e) {
            if ($this->adalahPelanggaranUnikPembimbingAktif($e)) {
                throw PengajuanException::konflikPembimbing($e);
            }

            throw $e;
        }

        return $pengajuan->refresh();
    }

    private function prosesTolak(int $pengajuanId, User $aktor, string $alasan): Pengajuan
    {
        // Kunci pengajuan (satu-satunya kunci; tidak mengubah kuota).
        $pengajuan = Pengajuan::query()
            ->whereKey($pengajuanId)
            ->lockForUpdate()
            ->firstOrFail();

        // Periksa ulang otorisasi setelah baris pengajuan dikunci.
        $this->pastikanBerwenang($pengajuan, $aktor);

        // BUG SENGAJA: TIDAK memeriksa ulang status setelah kunci.

        $pengajuan->forceFill([
            'status' => StatusPengajuan::Ditolak,
            'alasan_penolakan' => $alasan,
            'diputuskan_oleh' => $aktor->id,
            'diputuskan_pada' => now(),
        ])->save();

        return $pengajuan->refresh();
    }

    private function pastikanBerwenang(Pengajuan $pengajuan, User $aktor): void
    {
        if ($aktor->isKaprodi()) {
            return;
        }

        if (! $aktor->isDosen()
            || $aktor->dosen === null
            || (int) $aktor->dosen->id !== (int) $pengajuan->dosen_id) {
            throw PengajuanException::tidakBerwenang();
        }
    }

    private function adalahDeadlock(Throwable $e): bool
    {
        foreach ($this->rantaiException($e) as $saatIni) {
            if ($saatIni instanceof QueryException
                && (($saatIni->errorInfo[0] ?? null) === '40001'
                    || (int) ($saatIni->errorInfo[1] ?? 0) === 1213)) {
                return true;
            }
        }

        return false;
    }

    private function adalahLockTimeout(Throwable $e): bool
    {
        foreach ($this->rantaiException($e) as $saatIni) {
            if ($saatIni instanceof QueryException
                && (($saatIni->errorInfo[0] ?? null) === 'HY000'
                    || (int) ($saatIni->errorInfo[1] ?? 0) === 1205)) {
                return true;
            }
        }

        return false;
    }

    private function adalahPelanggaranUnikPembimbingAktif(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = $e->getMessage();

        if ($sqlState !== '23000' || $driverCode !== 1062) {
            return false;
        }

        return str_contains($message, 'pembimbings.uq_pembimbings_mahasiswa_aktif')
            || str_contains($message, 'uq_pembimbings_mahasiswa_aktif');
    }

    /**
     * @return array<int, Throwable>
     */
    private function rantaiException(Throwable $e): array
    {
        $rantai = [];
        $saatIni = $e;

        while ($saatIni !== null) {
            $rantai[] = $saatIni;
            $sebelumnya = $saatIni->getPrevious();

            if (! $sebelumnya instanceof Throwable) {
                break;
            }

            $saatIni = $sebelumnya;
        }

        return $rantai;
    }
}
