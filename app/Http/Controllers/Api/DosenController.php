<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DosenResource;
use App\Models\Dosen;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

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
}
