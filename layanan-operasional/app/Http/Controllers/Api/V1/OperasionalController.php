<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Operasional\PerbaruiStatusOperasionalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Operasional\PerbaruiStatusOperasionalRequest;
use App\Http\Resources\Api\V1\PesananOperasionalResource;
use App\Http\Resources\Api\V1\RingkasanPesananOperasionalResource;
use App\Http\Resources\Api\V1\StrukPesananResource;
use App\Models\PesananOperasional;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OperasionalController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PesananOperasional::query()
            ->latest('received_at');

        $statusOperasional = $request
            ->string('status_operasional')
            ->toString();

        if ($statusOperasional !== '') {
            $query->where(
                'status_operasional',
                $statusOperasional,
            );
        }

        $periode = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'prohibits:tanggal_dari,tanggal_sampai'],
            'tanggal_dari' => ['nullable', 'required_with:tanggal_sampai', 'date_format:Y-m-d'],
            'tanggal_sampai' => ['nullable', 'required_with:tanggal_dari', 'date_format:Y-m-d', 'after_or_equal:tanggal_dari'],
        ]);
        $tanggal = $periode['tanggal'] ?? null;
        $tanggalAwal = $tanggal ?? $periode['tanggal_dari'] ?? null;
        $tanggalAkhir = $tanggal ?? $periode['tanggal_sampai'] ?? null;

        if ($tanggalAwal !== null && $tanggalAkhir !== null) {
            $awal = CarbonImmutable::parse($tanggalAwal, 'Asia/Jakarta')->startOfDay();
            $akhirEksklusif = CarbonImmutable::parse($tanggalAkhir, 'Asia/Jakarta')->startOfDay()->addDay();

            $query->where('occurred_at', '>=', $awal->utc())
                ->where('occurred_at', '<', $akhirEksklusif->utc());
        }

        return RingkasanPesananOperasionalResource::collection(
            $query->get(),
        );
    }

    public function pantauPesananKasir(): JsonResponse
    {
        $awal = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $pesanan = PesananOperasional::query()
            ->where('kanal', 'pos')
            ->where('occurred_at', '>=', $awal->utc())
            ->where('occurred_at', '<', $awal->addDay()->utc())
            ->latest('occurred_at')
            ->orderByDesc('id')
            ->toBase()
            ->get(['kode_pesanan', 'nama_pelanggan', 'status_operasional']);

        return response()->json(['data' => $pesanan], headers: ['Cache-Control' => 'no-store, private']);
    }

    public function selesaikanPesananKasir(
        string $kode,
        Request $request,
        PerbaruiStatusOperasionalAction $action,
    ): JsonResponse {
        $pesanan = $action->handle($kode, 'selesai', $request->attributes->get('oidc_pelaku'), kanal: 'pos');

        return (new StrukPesananResource($pesanan))->response()->header('Cache-Control', 'no-store, private');
    }

    public function lihatStrukKasir(string $kode, Request $request): JsonResponse
    {
        $pesanan = PesananOperasional::query()
            ->where('kode_pesanan', $kode)
            ->where('kanal', 'pos')
            ->firstOrFail();

        if ($pesanan->status_operasional !== 'selesai') {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Pesanan belum selesai',
                'status' => 409,
                'detail' => 'Struk tersedia setelah pesanan selesai.',
                'instance' => $request->getPathInfo(),
            ], 409, ['Content-Type' => 'application/problem+json']);
        }

        return (new StrukPesananResource($pesanan))->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(string $kode): PesananOperasionalResource
    {
        $pesanan = PesananOperasional::query()
            ->where('kode_pesanan', $kode)
            ->firstOrFail();

        return new PesananOperasionalResource($pesanan);
    }

    public function updateStatus(
        string $kode,
        PerbaruiStatusOperasionalRequest $request,
        PerbaruiStatusOperasionalAction $action,
    ): PesananOperasionalResource {
        $pesanan = $action->handle(
            kode: $kode,
            statusTujuan: $request->validated('status_operasional'),
            pelaku: $request->attributes->get('oidc_pelaku'),
        );

        return new PesananOperasionalResource($pesanan);
    }
}
