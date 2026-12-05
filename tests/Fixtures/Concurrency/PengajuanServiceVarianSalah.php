<?php

namespace Tests\Fixtures\Concurrency;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\Pembimbing;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * VARIAN SALAH (hanya untuk kontrol negatif uji konkurensi).
 *
 * Sengaja melanggar RULES.md:
 * - membaca terisi dengan SELECT biasa (tanpa lock)
 * - jeda 200ms untuk memperlebar race window
 * - menulis nilai absolut terisi = nilai_terbaca + 1 (bukan increment atomik)
 * - tanpa lockForUpdate, tanpa whereColumn guard
 *
 * Jangan dipakai di production.
 */
class PengajuanServiceVarianSalah
{
    public function setujui(int $pengajuanId, User $aktor): Pengajuan
    {
        return DB::transaction(function () use ($pengajuanId, $aktor): Pengajuan {
            $pengajuan = Pengajuan::query()->findOrFail($pengajuanId);

            if ($pengajuan->status !== StatusPengajuan::Diajukan) {
                throw PengajuanException::sudahDiputuskan();
            }

            // SALAH: baca kuota dengan SELECT biasa (tanpa kunci).
            $dosen = DB::table('dosens')
                ->select(['id', 'kuota', 'terisi'])
                ->where('id', $pengajuan->dosen_id)
                ->first();

            if ($dosen === null) {
                throw PengajuanException::dataTidakKonsisten();
            }

            $terisiTerbaca = (int) $dosen->terisi;
            $kuota = (int) $dosen->kuota;

            if ($terisiTerbaca >= $kuota) {
                throw PengajuanException::kuotaPenuh();
            }

            // Jeda untuk membuat race condition mudah terjadi.
            usleep(200_000);

            // SALAH: tulis nilai absolut, bukan increment atomik bersyarat.
            DB::table('dosens')
                ->where('id', $dosen->id)
                ->update(['terisi' => $terisiTerbaca + 1]);

            $pengajuan->forceFill([
                'status' => StatusPengajuan::Disetujui,
                'alasan_penolakan' => null,
                'diputuskan_oleh' => $aktor->id,
                'diputuskan_pada' => now(),
            ])->save();

            Pembimbing::query()->create([
                'mahasiswa_id' => $pengajuan->mahasiswa_id,
                'dosen_id' => $pengajuan->dosen_id,
                'pengajuan_id' => $pengajuan->id,
                'aktif' => true,
                'mulai_pada' => now(),
                'selesai_pada' => null,
            ]);

            return $pengajuan->refresh();
        }, 1);
    }
}
