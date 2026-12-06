<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Dosen */
class DosenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->whenLoaded('user', fn () => $this->user?->nama),
            'nidn' => $this->nidn,
            'kuota' => $this->kuota,
            'terisi' => $this->terisi,
            'sisa_kuota' => $this->sisaKuota(),
        ];
    }
}
