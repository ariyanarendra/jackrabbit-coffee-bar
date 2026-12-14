<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventori\CekStokAction;
use App\Actions\Inventori\KurangiStokAction;
use App\Actions\Inventori\TambahStokAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Inventori\CekStokRequest;
use App\Http\Requests\Api\V1\Inventori\KurangiStokRequest;
use App\Http\Requests\Api\V1\Inventori\TambahStokRequest;
use App\Http\Resources\Api\V1\MenuResource;
use App\Http\Resources\Api\V1\RiwayatStokResource;
use App\Models\Menu;
use App\Models\RiwayatStok;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InventoriController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return MenuResource::collection(Menu::query()->orderBy('nama_menu')->orderBy('kode_menu')->get());
    }

    public function show(string $kode): MenuResource
    {
        return new MenuResource($this->cariMenu($kode));
    }

    public function riwayatStok(string $kode): AnonymousResourceCollection
    {
        $menu = $this->cariMenu($kode);
        $riwayat = RiwayatStok::query()
            ->where('menu_id', $menu->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return RiwayatStokResource::collection($riwayat);
    }

    public function cekStok(
        CekStokRequest $request,
        CekStokAction $action,
    ): JsonResponse {
        $validated = $request->validated();

        return response()->json([
            'data' => $action->handle($validated['items']),
        ]);
    }

    public function tambahStok(TambahStokRequest $request, TambahStokAction $action): MenuResource
    {
        $data = $request->validated();

        return new MenuResource($action->handle(
            $data['kode_menu'],
            (int) $data['jumlah'],
            strtolower($data['restok_id']),
            $request->attributes->get('pengguna'),
            $request->attributes->get('klien'),
        ));
    }

    public function kurangiStok(
        KurangiStokRequest $request,
        KurangiStokAction $action,
    ): JsonResponse {
        $validated = $request->validated();

        return response()->json([
            'data' => $action->handle(
                $validated['kode_pesanan'],
                $validated['items'],
                $request->attributes->get('klien'),
                $request->attributes->get('pengguna'),
            ),
        ]);
    }

    public function batalkanPengurangan(KurangiStokRequest $request, KurangiStokAction $action): JsonResponse
    {
        $klien = $request->attributes->get('klien');

        if ($klien !== 'layanan-pemesanan' || $request->attributes->get('pengguna') !== null) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Akses ditolak',
                'status' => 403,
                'detail' => 'Pembatalan pengurangan stok hanya dapat dilakukan oleh layanan Pemesanan.',
                'instance' => $request->getPathInfo(),
            ], 403, ['Content-Type' => 'application/problem+json']);
        }

        $validated = $request->validated();

        return response()->json([
            'data' => $action->batalkan($validated['kode_pesanan'], $validated['items'], $klien),
        ]);
    }

    private function cariMenu(string $kode): Menu
    {
        return Menu::query()
            ->where('kode_menu', $kode)
            ->firstOrFail();
    }
}
