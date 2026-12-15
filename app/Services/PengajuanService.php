<?php

namespace App\Services;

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

class PengajuanService
{
    private const MAKS_PERCOBAAN = 3;

    /**
     * Setujui pengajuan dalam satu transaksi.
     *
     * Urutan kunci: dosen -> pengajuan -> pembimbing.
     * Retry hanya untuk deadlock MySQL 1213; konflik bisnis tidak diulang.
     * Jangan panggil method ini dari dalam DB::transaction lain; retry deadlock
     * hanya valid saat transaksi ini adalah transaksi terluar.
     */
    public function setujui(int $pengajuanId, User $aktor): Pengajuan
    {
        // Pembacaan tanpa kunci hanya untuk 404 dan otorisasi awal.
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

    /**
     * Tolak pengajuan (hanya dosen tujuan atau Kaprodi).
     *
     * Urutan kunci: pengajuan saja (tidak mengubah kuota).
     * Jangan panggil method ini dari dalam DB::transaction lain.
     */
    public function tolak(int $pengajuanId, User $aktor, ?string $alasan): Pengajuan
    {
        $alasan = is_string($alasan) ? trim($alasan) : '';
        if ($alasan === '') {
            throw PengajuanException::alasanPenolakanWajib();
        }

        // Pembacaan tanpa kunci hanya untuk 404 dan otorisasi awal.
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

    /**
     * Batalkan pengajuan oleh mahasiswa pemilik (hanya saat diajukan).
     *
     * Urutan kunci: pengajuan saja (tidak mengubah kuota).
     * Jangan panggil method ini dari dalam DB::transaction lain.
     */
    public function batalkanOlehMahasiswa(int $pengajuanId, User $aktor): Pengajuan
    {
        // Pembacaan tanpa kunci hanya untuk 404 dan otorisasi awal.
        $awal = Pengajuan::query()
            ->select(['id', 'mahasiswa_id'])
            ->find($pengajuanId);

        if ($awal === null) {
            throw PengajuanException::tidakDitemukan();
        }

        $this->pastikanPemilik($awal, $aktor);

        return $this->jalankanTransaksiDenganRetryDeadlock(
            fn (): Pengajuan => $this->prosesBatalMahasiswa($pengajuanId, $aktor),
        );
    }

    /**
     * Ajukan bimbingan baru (mahasiswa).
     *
     * Tidak mengunci/mengubah kuota dosen. Pengajuan ke dosen penuh tetap
     * diizinkan (E-05/BR-04); penolakan kuota terjadi saat persetujuan.
     */
    public function ajukan(User $mahasiswa, int $dosenId, string $judul, string $deskripsi): Pengajuan
    {
        if (! $mahasiswa->isMahasiswa()) {
            throw PengajuanException::tidakBerwenang();
        }

        $dosen = Dosen::query()->select('id')->find($dosenId);
        if ($dosen === null) {
            throw PengajuanException::dosenTidakDitemukan();
        }

        // Guard ramah: jika sudah punya pembimbing aktif, tolak jelas (invarian juga dijaga constraint).
        $sudahPunyaPembimbingAktif = Pembimbing::query()
            ->where('mahasiswa_id', $mahasiswa->id)
            ->where('aktif', true)
            ->exists();
        if ($sudahPunyaPembimbingAktif) {
            throw PengajuanException::konflikPembimbing();
        }

        try {
            $pengajuan = Pengajuan::query()->create([
                'mahasiswa_id' => $mahasiswa->id,
                'dosen_id' => $dosen->id,
                'judul' => $judul,
                'deskripsi' => $deskripsi,
                'status' => StatusPengajuan::Diajukan,
            ]);
        } catch (QueryException $e) {
            // Double-click / balapan: unique pengajuan aktif (1062) -> 409.
            if ($this->adalahDuplikat($e)) {
                throw PengajuanException::pengajuanAktifSudahAda($e);
            }

            throw $e;
        }

        return $pengajuan->refresh();
    }

    /**
     * Batalkan pengajuan yang sudah disetujui (hanya Kaprodi).
     *
     * Urutan kunci: dosen -> pengajuan -> pembimbing.
     * Kuota dikurangi secara atomik (terisi - 1) dan pembimbing dinonaktifkan
     * dalam transaksi yang sama. Jangan panggil dari dalam DB::transaction lain.
     */
    public function batalkanOlehKaprodi(int $pengajuanId, User $aktor, ?string $alasan = null): Pengajuan
    {
        if (! $aktor->isKaprodi()) {
            throw PengajuanException::tidakBerwenang();
        }

        $alasan = is_string($alasan) ? trim($alasan) : '';
        if ($alasan === '') {
            throw PengajuanException::alasanPembatalanWajib();
        }

        // Pembacaan tanpa kunci hanya untuk 404 dan memperoleh dosen_id.
        $awal = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->find($pengajuanId);

        if ($awal === null) {
            throw PengajuanException::tidakDitemukan();
        }

        return $this->jalankanTransaksiDenganRetryDeadlock(
            fn (): Pengajuan => $this->prosesBatalKaprodi($pengajuanId, $aktor, $alasan),
        );
    }

    /**
     * Ubah kuota dosen (hanya Kaprodi).
     *
     * Urutan kunci: dosen saja. Tidak mengubah terisi.
     * Jangan panggil method ini dari dalam DB::transaction lain.
     */
    public function ubahKuota(int $dosenId, int $kuotaBaru, User $aktor): Dosen
    {
        if (! $aktor->isKaprodi()) {
            throw PengajuanException::tidakBerwenang();
        }

        // 404 awal (route model binding juga menangani; ini menjaga perilaku service).
        $ada = Dosen::query()->select('id')->find($dosenId);
        if ($ada === null) {
            throw PengajuanException::dosenTidakDitemukan();
        }

        return $this->jalankanTransaksiDenganRetryDeadlock(
            fn (): Dosen => $this->prosesUbahKuota($dosenId, $kuotaBaru),
        );
    }

    /**
     * @template T
     * @param callable():T $operasi
     * @return T
     */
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
        // Pembacaan tanpa kunci hanya untuk memperoleh dosen_id.
        $petunjuk = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->findOrFail($pengajuanId);

        // Kunci 1: dosen.
        $dosen = Dosen::query()
            ->select('id')
            ->whereKey($petunjuk->dosen_id)
            ->lockForUpdate()
            ->firstOrFail();

        // Kunci 2: pengajuan.
        $pengajuan = Pengajuan::query()
            ->whereKey($pengajuanId)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $pengajuan->dosen_id !== (int) $dosen->id) {
            throw PengajuanException::dataTidakKonsisten();
        }

        // Periksa ulang otorisasi setelah baris pengajuan dikunci.
        $this->pastikanBerwenang($pengajuan, $aktor);

        if ($pengajuan->status !== StatusPengajuan::Diajukan) {
            throw PengajuanException::sudahDiputuskan();
        }

        try {
            // Update atomik: 0 baris berarti kuota penuh.
            $terpengaruh = DB::table('dosens')
                ->where('id', $dosen->id)
                ->whereColumn('terisi', '<', 'kuota')
                ->increment('terisi');
        } catch (QueryException $e) {
            if ($this->adalahCheckKuota($e)) {
                Log::critical('Kuota invariant terlanggar: CHECK terisi <= kuota terpicu.', [
                    'pengajuan_id' => $pengajuan->id,
                    'dosen_id' => $dosen->id,
                    'error' => $e->getMessage(),
                ]);

                throw PengajuanException::kuotaInvariantTerlanggar($e);
            }

            throw $e;
        }

        if ($terpengaruh !== 1) {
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
                'selesai_pada' => null,
            ]);
        } catch (QueryException $e) {
            if ($this->adalahDuplikat($e)) {
                throw PengajuanException::konflikPembimbing($e);
            }

            throw $e;
        }

        return $pengajuan->refresh();
    }

    private function prosesBatalKaprodi(int $pengajuanId, User $aktor, string $alasan): Pengajuan
    {
        // Pembacaan tanpa kunci hanya untuk memperoleh dosen_id.
        $petunjuk = Pengajuan::query()
            ->select(['id', 'dosen_id'])
            ->findOrFail($pengajuanId);

        // Kunci 1: dosen.
        $dosen = Dosen::query()
            ->whereKey($petunjuk->dosen_id)
            ->lockForUpdate()
            ->firstOrFail();

        // Kunci 2: pengajuan.
        $pengajuan = Pengajuan::query()
            ->whereKey($pengajuanId)
            ->lockForUpdate()
            ->firstOrFail();

        // Periksa ulang otorisasi setelah baris pengajuan dikunci.
        if (! $aktor->isKaprodi()) {
            throw PengajuanException::tidakBerwenang();
        }

        if ($pengajuan->status !== StatusPengajuan::Disetujui) {
            throw PengajuanException::sudahDiputuskan();
        }

        if ((int) $pengajuan->dosen_id !== (int) $dosen->id) {
            Log::critical('Invarian pembatalan Kaprodi: dosen pengajuan tidak konsisten.', [
                'pengajuan_id' => $pengajuan->id,
                'dosen_id_pengajuan' => $pengajuan->dosen_id,
                'dosen_id_kunci' => $dosen->id,
            ]);

            throw PengajuanException::kuotaInvariantTidakKonsisten();
        }

        // Kunci 3: pembimbing aktif.
        $pembimbing = Pembimbing::query()
            ->where('pengajuan_id', $pengajuan->id)
            ->where('aktif', true)
            ->lockForUpdate()
            ->first();

        if ($pembimbing === null) {
            Log::critical('Invarian pembatalan Kaprodi: pembimbing aktif tidak ditemukan.', [
                'pengajuan_id' => $pengajuan->id,
                'dosen_id' => $dosen->id,
            ]);

            throw PengajuanException::kuotaInvariantTidakKonsisten();
        }

        // Kurangi kuota secara atomik (satu UPDATE bersyarat, cek affected rows).
        $affected = Dosen::query()
            ->whereKey($dosen->id)
            ->where('terisi', '>', 0)
            ->decrement('terisi');

        if ($affected !== 1) {
            Log::critical('Invarian pembatalan Kaprodi: decrement kuota gagal (terisi tidak konsisten).', [
                'pengajuan_id' => $pengajuan->id,
                'dosen_id' => $dosen->id,
            ]);

            throw PengajuanException::kuotaInvariantTidakKonsisten();
        }

        // Nonaktifkan pembimbing.
        $pembimbing->forceFill([
            'aktif' => false,
            'selesai_pada' => now(),
        ])->save();

        // Ubah status pengajuan menjadi dibatalkan.
        $pengajuan->forceFill([
            'status' => StatusPengajuan::Dibatalkan,
            'alasan_penolakan' => $alasan,
            'diputuskan_oleh' => $aktor->id,
            'diputuskan_pada' => now(),
        ])->save();

        return $pengajuan->refresh();
    }

    private function prosesUbahKuota(int $dosenId, int $kuotaBaru): Dosen
    {
        // Kunci dosen (satu-satunya kunci; tidak mengubah terisi).
        $dosen = Dosen::query()
            ->whereKey($dosenId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($kuotaBaru < $dosen->terisi) {
            throw PengajuanException::kuotaDiBawahTerisi($dosen->terisi);
        }

        try {
            $dosen->forceFill(['kuota' => $kuotaBaru])->save();
        } catch (QueryException $e) {
            if ($this->adalahCheckKuota($e)) {
                Log::critical('Kuota invariant terlanggar saat ubah kuota: CHECK terisi <= kuota terpicu.', [
                    'dosen_id' => $dosen->id,
                    'kuota_baru' => $kuotaBaru,
                    'terisi' => $dosen->terisi,
                    'error' => $e->getMessage(),
                ]);

                throw PengajuanException::kuotaInvariantTerlanggar($e);
            }

            throw $e;
        }

        return $dosen->refresh();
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

        if ($pengajuan->status !== StatusPengajuan::Diajukan) {
            throw PengajuanException::sudahDiputuskan();
        }

        $pengajuan->forceFill([
            'status' => StatusPengajuan::Ditolak,
            'alasan_penolakan' => $alasan,
            'diputuskan_oleh' => $aktor->id,
            'diputuskan_pada' => now(),
        ])->save();

        return $pengajuan->refresh();
    }

    private function prosesBatalMahasiswa(int $pengajuanId, User $aktor): Pengajuan
    {
        // Kunci pengajuan (satu-satunya kunci; tidak mengubah kuota).
        $pengajuan = Pengajuan::query()
            ->whereKey($pengajuanId)
            ->lockForUpdate()
            ->firstOrFail();

        // Periksa ulang otorisasi setelah baris pengajuan dikunci.
        $this->pastikanPemilik($pengajuan, $aktor);

        if ($pengajuan->status !== StatusPengajuan::Diajukan) {
            throw PengajuanException::sudahDiputuskan();
        }

        $pengajuan->forceFill([
            'status' => StatusPengajuan::Dibatalkan,
            'alasan_penolakan' => null,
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

    private function pastikanPemilik(Pengajuan $pengajuan, User $aktor): void
    {
        if ((int) $pengajuan->mahasiswa_id !== (int) $aktor->id) {
            throw PengajuanException::bukanPemilikPengajuan();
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

            if (str_contains($saatIni->getMessage(), 'Deadlock found when trying to get lock')) {
                return true;
            }
        }

        return false;
    }

    private function adalahLockTimeout(Throwable $e): bool
    {
        foreach ($this->rantaiException($e) as $saatIni) {
            if ($saatIni instanceof QueryException
                && (int) ($saatIni->errorInfo[1] ?? 0) === 1205) {
                return true;
            }

            if (str_contains($saatIni->getMessage(), 'Lock wait timeout exceeded')) {
                return true;
            }
        }

        return false;
    }

    private function adalahCheckKuota(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 3819;
    }

    private function adalahDuplikat(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    private function adalahDuplikatPengajuanAktif(QueryException $e): bool
    {
        if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
            return false;
        }

        $message = $e->getMessage();

        return str_contains($message, 'pengajuans_mahasiswa_aktif_unique')
            || str_contains($message, 'mahasiswa_aktif_id');
    }

    /**
     * @return array<int, Throwable>
     */
    private function rantaiException(Throwable $e): array
    {
        $rantai = [];

        while ($e !== null) {
            $rantai[] = $e;
            $e = $e->getPrevious();
        }

        return $rantai;
    }
}
