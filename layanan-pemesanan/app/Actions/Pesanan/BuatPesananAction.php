<?php

namespace App\Actions\Pesanan;

use App\Exceptions\KonflikCheckoutException;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuatPesananAction
{
    public function cariCheckout(string $key, string $hash): ?Pesanan
    {
        $pesanan = Pesanan::query()->where('checkout_key', $key)->first();

        if ($pesanan !== null) {
            return $this->cocokkanCheckout($pesanan, $hash);
        }

        return null;
    }

    /**
     * @param  array{
     *     kanal: string,
     *     nama_pelanggan: string,
     *     items: array<int, array{
     *         kode_menu: string,
     *         nama_menu: string,
     *         jumlah: int,
     *         harga_satuan: int
     *     }>
     * }  $data
     */
    public function handle(array $data, ?string $key = null, ?string $hash = null): Pesanan
    {
        return DB::transaction(function () use ($data, $key, $hash): Pesanan {
            $items = array_map(
                static fn (array $item): array => [
                    ...$item,
                    'subtotal' => $item['jumlah'] * $item['harga_satuan'],
                ],
                $data['items'],
            );

            $attributes = [
                'kode_pesanan' => Str::uuid()->toString(),
                'kanal' => $data['kanal'],
                'nama_pelanggan' => $data['nama_pelanggan'],
                'status' => 'menunggu',
                'total' => array_sum(array_column($items, 'subtotal')),
                'checkout_hash' => $hash,
            ];

            $pesanan = $key === null
                ? Pesanan::create($attributes)
                : Pesanan::query()->createOrFirst(['checkout_key' => $key], $attributes);

            if (! $pesanan->wasRecentlyCreated) {
                return $this->cocokkanCheckout($pesanan, (string) $hash);
            }

            $pesanan->update([
                'kode_pesanan' => sprintf('PSN-%06d', $pesanan->getKey()),
            ]);

            $pesanan->items()->createMany($items);

            return $pesanan->load('items');
        });
    }

    private function cocokkanCheckout(Pesanan $pesanan, string $hash): Pesanan
    {
        if ($pesanan->checkout_hash !== $hash) {
            throw new KonflikCheckoutException('Percobaan checkout ini sudah dipakai untuk isi pesanan yang berbeda.');
        }

        return $pesanan->load('items');
    }
}
