<?php

namespace App\Models;

use Database\Factories\OutboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['message_id', 'jenis', 'routing_key', 'payload', 'dikirim_pada'])]
class Outbox extends Model
{
    /** @use HasFactory<OutboxFactory> */
    use HasFactory;

    protected $table = 'outbox';

    public $timestamps = false;

    /**
     * Simpan snapshot event dalam transaksi konfirmasi pesanan.
     */
    public static function catatPesananDikonfirmasi(Pesanan $pesanan): void
    {
        $messageId = (string) Str::uuid();
        $jenis = 'PesananDikonfirmasi';

        static::query()->create([
            'message_id' => $messageId,
            'jenis' => $jenis,
            'routing_key' => config('services.rabbitmq.routing_key'),
            'payload' => [
                'event_id' => $messageId,
                'event_name' => $jenis,
                'occurred_at' => now()->toIso8601String(),
                'data' => [
                    'kode_pesanan' => $pesanan->kode_pesanan,
                    'kanal' => $pesanan->kanal,
                    'nama_pelanggan' => $pesanan->nama_pelanggan,
                    'status' => $pesanan->status,
                    'total' => $pesanan->total,
                    'items' => $pesanan->items
                        ->map(fn (PesananItem $item): array => [
                            'kode_menu' => $item->kode_menu,
                            'nama_menu' => $item->nama_menu,
                            'jumlah' => $item->jumlah,
                            'harga_satuan' => $item->harga_satuan,
                            'subtotal' => $item->subtotal,
                        ])
                        ->values()
                        ->all(),
                ],
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'dikirim_pada' => 'immutable_datetime',
        ];
    }
}
