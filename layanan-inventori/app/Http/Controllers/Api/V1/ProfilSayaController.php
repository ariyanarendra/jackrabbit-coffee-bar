<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfilSayaController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $pengguna = $request->attributes->get('pengguna');

        return response()->json([
            'data' => [
                'jenis' => $pengguna === null ? 'service-account' : 'pengguna',
                'username' => $pengguna['username'] ?? null,
                'nama' => $pengguna['nama'] ?? null,
                'peran' => $pengguna['peran'] ?? [],
                'scope' => $request->attributes->get('scope'),
                'klien' => $request->attributes->get('klien'),
            ],
        ]);
    }
}
