<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusPengajuan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AjukanPengajuanRequest;
use App\Http\Requests\Api\BatalkanPersetujuanRequest;
use App\Http\Requests\Api\TolakPengajuanRequest;
use App\Http\Resources\PengajuanResource;
use App\Models\Pengajuan;
use App\Services\PengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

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

    public function store(AjukanPengajuanRequest $request, PengajuanService $service): JsonResponse
    {
        $data = $request->validated();

        // mahasiswa_id/dokumen_path tidak diterima dari klien; identitas diambil dari token.
        $pengajuan = $service->ajukan(
            $request->user(),
            (int) $data['dosen_id'],
            (string) $data['judul'],
            (string) $data['deskripsi'],
        );

        $pengajuan->load(['mahasiswa', 'dosen.user']);

        return (new PengajuanResource($pengajuan))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]])
            ->response()
            ->setStatusCode(201);
    }

    public function setujui(Request $request, Pengajuan $pengajuan, PengajuanService $service): PengajuanResource
    {
        $this->authorize('decide', Pengajuan::class);

        $hasil = $service->setujui($pengajuan->id, $request->user());
        $hasil->load(['mahasiswa', 'dosen.user']);

        return (new PengajuanResource($hasil))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]]);
    }

    public function tolak(TolakPengajuanRequest $request, Pengajuan $pengajuan, PengajuanService $service): PengajuanResource
    {
        $data = $request->validated();

        $hasil = $service->tolak($pengajuan->id, $request->user(), (string) $data['alasan']);
        $hasil->load(['mahasiswa', 'dosen.user']);

        return (new PengajuanResource($hasil))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]]);
    }

    public function batalkan(Request $request, Pengajuan $pengajuan, PengajuanService $service): PengajuanResource
    {
        // Gate awal: hanya mahasiswa. Kepemilikan final di service.
        abort_unless($request->user()?->isMahasiswa(), 403, 'Anda tidak berwenang mengakses resource ini.');

        $hasil = $service->batalkanOlehMahasiswa($pengajuan->id, $request->user());
        $hasil->load(['mahasiswa', 'dosen.user']);

        return (new PengajuanResource($hasil))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]]);
    }

    public function batalkanPersetujuan(BatalkanPersetujuanRequest $request, Pengajuan $pengajuan, PengajuanService $service): PengajuanResource
    {
        $data = $request->validated();

        $hasil = $service->batalkanOlehKaprodi($pengajuan->id, $request->user(), (string) $data['alasan']);
        $hasil->load(['mahasiswa', 'dosen.user']);

        return (new PengajuanResource($hasil))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]]);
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

    private function requestId(Request $request): string
    {
        $existing = $request->attributes->get('request_id');
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $header = $request->header('X-Request-Id');
        $requestId = is_string($header) && $header !== '' ? $header : (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        return $requestId;
    }
}
