<?php

namespace App\Policies;

use App\Models\Pengajuan;
use App\Models\User;

class PengajuanPolicy
{
    /**
     * Gerbang awal: detail pengajuan boleh dilihat pemilik, dosen tujuan, atau Kaprodi.
     * Bukan pengganti validasi bisnis service.
     */
    public function view(User $user, Pengajuan $pengajuan): bool
    {
        if ($user->isKaprodi()) {
            return true;
        }

        if ($user->isMahasiswa()) {
            return (int) $pengajuan->mahasiswa_id === (int) $user->id;
        }

        if ($user->isDosen() && $user->dosen !== null) {
            return (int) $pengajuan->dosen_id === (int) $user->dosen->id;
        }

        return false;
    }

    /**
     * Gerbang awal: pengajuan dibuat oleh mahasiswa.
     */
    public function create(User $user): bool
    {
        return $user->isMahasiswa();
    }

    /**
     * Gerbang awal: keputusan boleh dicoba oleh dosen atau Kaprodi.
     * Validasi dosen tujuan/final tetap di service.
     */
    public function decide(User $user): bool
    {
        return $user->isDosen() || $user->isKaprodi();
    }

    /**
     * Gerbang awal: pembatalan boleh dicoba oleh mahasiswa atau Kaprodi.
     * Validasi kepemilikan/status/final tetap di service.
     */
    public function cancel(User $user): bool
    {
        return $user->isMahasiswa() || $user->isKaprodi();
    }
}
