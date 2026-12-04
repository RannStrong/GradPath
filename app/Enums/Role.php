<?php

namespace App\Enums;

enum Role: string
{
    case Mahasiswa = 'mahasiswa';
    case Dosen = 'dosen';
    case Kaprodi = 'kaprodi';

    public function label(): string
    {
        return match ($this) {
            self::Mahasiswa => 'Mahasiswa',
            self::Dosen => 'Dosen',
            self::Kaprodi => 'Ketua Program Studi',
        };
    }
}
