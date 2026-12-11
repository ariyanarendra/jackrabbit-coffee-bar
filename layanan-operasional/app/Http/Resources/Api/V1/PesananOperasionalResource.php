<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class PesananOperasionalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $riwayat = DB::table('riwayat_status_operasional')
            ->where('pesanan_operasional_id', $this->id)
            ->orderBy('id')
            ->get(['status_sebelum', 'status_sesudah', 'pelaku', 'waktu'])
            ->map(fn (object $perubahan): array => [
                'status_sebelum' => $perubahan->status_sebelum,
                'status_sesudah' => $perubahan->status_sesudah,
                'pelaku' => $perubahan->pelaku,
                'waktu' => CarbonImmutable::parse($perubahan->waktu)->toIso8601String(),
            ])
            ->all();

        return [
            'kode_pesanan' => $this->kode_pesanan,
            'kanal' => $this->kanal,
            'nama_pelanggan' => $this->nama_pelanggan,
            'status_pesanan' => $this->status_pesanan,
            'status_operasional' => $this->status_operasional,
            'total' => $this->total,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'received_at' => $this->received_at->toIso8601String(),
            'items' => $this->payload['data']['items'] ?? [],
            'riwayat_status' => $riwayat,
        ];
    }
}
