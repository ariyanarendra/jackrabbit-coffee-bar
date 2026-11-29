<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RiwayatStokResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'kode_pesanan' => $this->kode_pesanan,
            'perubahan' => $this->perubahan,
            'alasan' => $this->alasan,
            'stok_sesudah' => $this->stok_sesudah,
            'oleh' => $this->oleh,
            'klien' => $this->klien,
            'waktu' => $this->created_at->toIso8601String(),
        ];
    }
}
