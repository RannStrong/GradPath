<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Pengajuan */
class PengajuanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mahasiswa' => $this->whenLoaded('mahasiswa', function () {
                return [
                    'id' => $this->mahasiswa?->id,
                    'nama' => $this->mahasiswa?->nama,
                ];
            }),
            'dosen' => $this->whenLoaded('dosen', function () {
                return [
                    'id' => $this->dosen?->id,
                    'nama' => $this->dosen?->user?->nama,
                    'nidn' => $this->dosen?->nidn,
                ];
            }),
            'judul' => $this->judul,
            'deskripsi' => $this->deskripsi,
            'dokumen_path' => $this->dokumen_path,
            'status' => $this->status?->value,
            // Kolom DB bernama alasan_penolakan; API mengekspos sebagai "alasan" (lihat catatan REQUIREMENTS/ARSITEKTUR).
            'alasan' => $this->alasan_penolakan,
            'diputuskan_oleh' => $this->diputuskan_oleh,
            'diputuskan_pada' => $this->diputuskan_pada?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
