<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class PengajuanException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function tidakDitemukan(): self
    {
        return new self('Pengajuan tidak ditemukan.', 404, 'NOT_FOUND');
    }

    public static function dosenTidakDitemukan(): self
    {
        return new self('Dosen tidak ditemukan.', 404, 'NOT_FOUND');
    }

    public static function tidakBerwenang(): self
    {
        return new self('Anda tidak berwenang memutuskan pengajuan ini.', 403, 'FORBIDDEN');
    }

    public static function bukanPemilikPengajuan(): self
    {
        return new self('Anda bukan pemilik pengajuan ini.', 403, 'FORBIDDEN');
    }

    public static function alasanPenolakanWajib(): self
    {
        return new self('Alasan penolakan wajib diisi.', 422, 'VALIDATION_ERROR');
    }

    public static function alasanPembatalanWajib(): self
    {
        return new self('Alasan pembatalan wajib diisi.', 422, 'VALIDATION_ERROR');
    }

    public static function sudahDiputuskan(): self
    {
        return new self('Pengajuan sudah diputuskan.', 409, 'SUDAH_DIPUTUSKAN');
    }

    public static function kuotaPenuh(?Throwable $previous = null): self
    {
        return new self('Kuota dosen sudah penuh.', 409, 'KUOTA_PENUH', $previous);
    }

    public static function kuotaDiBawahTerisi(int $terisi): self
    {
        return new self(
            "Kuota baru tidak boleh lebih kecil dari jumlah terisi saat ini ({$terisi}).",
            409,
            'KUOTA_DI_BAWAH_TERISI',
        );
    }

    public static function kuotaInvariantTerlanggar(?Throwable $previous = null): self
    {
        return new self(
            'Kuota invariant database terlanggar (CHECK terisi <= kuota).',
            500,
            'KUOTA_INVARIAN_TERLANGGAR',
            $previous,
        );
    }

    public static function kuotaInvariantTidakKonsisten(?Throwable $previous = null): self
    {
        return new self(
            'Invarian kuota bimbingan terlanggar.',
            500,
            'KUOTA_INVARIAN_TERLANGGAR',
            $previous,
        );
    }

    public static function konflikPembimbing(?Throwable $previous = null): self
    {
        return new self(
            'Pembimbing aktif untuk mahasiswa ini sudah ada.',
            409,
            'KONFLIK_PEMBIMBING',
            $previous,
        );
    }

    public static function pengajuanAktifSudahAda(?Throwable $previous = null): self
    {
        return new self(
            'Anda sudah memiliki pengajuan aktif.',
            409,
            'PENGAJUAN_AKTIF_SUDAH_ADA',
            $previous,
        );
    }

    public static function konflikSementara(?Throwable $previous = null): self
    {
        return new self(
            'Terjadi konflik sementara. Silakan muat ulang.',
            409,
            'KONFLIK_SEMENTARA',
            $previous,
        );
    }

    public static function dataTidakKonsisten(): self
    {
        return new self('Data pengajuan tidak konsisten.', 500, 'INTERNAL_ERROR');
    }
}
