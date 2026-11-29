<?php

namespace Database\Factories;

use App\Models\Outbox;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Outbox>
 */
class OutboxFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $messageId = (string) Str::uuid();

        return [
            'message_id' => $messageId,
            'jenis' => 'PesananDikonfirmasi',
            'routing_key' => 'pesanan.dikonfirmasi',
            'payload' => [
                'event_id' => $messageId,
                'event_name' => 'PesananDikonfirmasi',
                'occurred_at' => now()->toIso8601String(),
                'data' => [
                    'kode_pesanan' => fake()->unique()->numerify('PSN-######'),
                    'kanal' => 'grabfood',
                    'nama_pelanggan' => fake()->name(),
                    'status' => 'dikonfirmasi',
                    'total' => 25000,
                    'items' => [[
                        'kode_menu' => 'MNU-001',
                        'nama_menu' => 'Cafe Latte',
                        'jumlah' => 1,
                        'harga_satuan' => 25000,
                        'subtotal' => 25000,
                    ]],
                ],
            ],
            'dikirim_pada' => null,
        ];
    }
}
