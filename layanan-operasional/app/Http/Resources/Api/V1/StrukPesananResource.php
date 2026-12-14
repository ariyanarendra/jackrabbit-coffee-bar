<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class StrukPesananResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $penyelesaian = DB::table('riwayat_status_operasional')
            ->where('pesanan_operasional_id', $this->id)
            ->where('status_sesudah', 'selesai')
            ->latest('id')
            ->first(['waktu', 'pelaku']);

        return [
            'kode_pesanan' => $this->kode_pesanan,
            'nama_pelanggan' => $this->nama_pelanggan,
            'status_operasional' => $this->status_operasional,
            'total' => $this->total,
            'waktu_transaksi' => $this->occurred_at->toIso8601String(),
            'waktu_selesai' => $penyelesaian
                ? CarbonImmutable::parse($penyelesaian->waktu)->toIso8601String()
                : null,
            'diselesaikan_oleh' => $penyelesaian->pelaku ?? null,
            'items' => $this->payload['data']['items'] ?? [],
        ];
    }
}
