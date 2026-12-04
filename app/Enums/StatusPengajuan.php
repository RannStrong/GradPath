<?php

namespace App\Enums;

enum StatusPengajuan: string
{
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    /**
     * Status yang dihitung sebagai pengajuan aktif.
     * Dipakai oleh generated column pengajuans.mahasiswa_aktif_id.
     *
     * @return array<int, string>
     */
    public static function aktif(): array
    {
        return [self::Diajukan->value, self::Disetujui->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Diajukan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function isAktif(): bool
    {
        return in_array($this->value, self::aktif(), true);
    }
}
