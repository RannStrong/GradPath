<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateDosenKuotaRequest;
use App\Http\Resources\DosenResource;
use App\Models\Dosen;
use App\Services\PengajuanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class DosenController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Dosen::query()
            ->with('user')
            ->orderBy('id');

        if ($request->query('tersedia') === '1') {
            $query->whereColumn('terisi', '<', 'kuota');
        }

        $dosens = $query->paginate(15)->withQueryString();

        return DosenResource::collection($dosens);
    }

    public function show(Dosen $dosen): DosenResource
    {
        $dosen->load('user');

        return new DosenResource($dosen);
    }

    public function updateKuota(UpdateDosenKuotaRequest $request, Dosen $dosen, PengajuanService $service): DosenResource
    {
        $data = $request->validated();

        $hasil = $service->ubahKuota($dosen->id, (int) $data['kuota'], $request->user());
        $hasil->load('user');

        return (new DosenResource($hasil))
            ->additional(['meta' => ['request_id' => $this->requestId($request)]]);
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
