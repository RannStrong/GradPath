<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusPengajuan;
use App\Http\Controllers\Controller;
use App\Http\Resources\PengajuanResource;
use App\Models\Pengajuan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PengajuanController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = Pengajuan::query()
            ->with(['mahasiswa', 'dosen.user'])
            ->orderByDesc('id');

        if ($user->isMahasiswa()) {
            $query->where('mahasiswa_id', $user->id);
        } elseif ($user->isDosen()) {
            $dosenId = $user->dosen?->id;
            // Dosen tanpa profil dosen tidak boleh melihat pengajuan milik dosen lain.
            $query->where('dosen_id', $dosenId ?? -1);
        } elseif ($user->isKaprodi()) {
            $this->applyKaprodiFilters($request, $query);
        } else {
            // Peran tidak dikenal: jangan bocorkan data.
            $query->whereRaw('1 = 0');
        }

        $pengajuans = $query->paginate(15)->withQueryString();

        return PengajuanResource::collection($pengajuans);
    }

    public function show(Request $request, Pengajuan $pengajuan): PengajuanResource
    {
        $this->authorize('view', $pengajuan);

        $pengajuan->load(['mahasiswa', 'dosen.user']);

        return new PengajuanResource($pengajuan);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Pengajuan>  $query
     */
    private function applyKaprodiFilters(Request $request, $query): void
    {
        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $allowed = array_map(fn (StatusPengajuan $s) => $s->value, StatusPengajuan::cases());
            if (in_array($status, $allowed, true)) {
                $query->where('status', $status);
            }
        }

        $q = $request->query('q');
        if (is_string($q) && trim($q) !== '') {
            $term = '%' . trim($q) . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('judul', 'like', $term)
                    ->orWhereHas('mahasiswa', function ($m) use ($term) {
                        $m->where('nama', 'like', $term);
                    })
                    ->orWhereHas('dosen.user', function ($d) use ($term) {
                        $d->where('nama', 'like', $term);
                    });
            });
        }
    }
}
