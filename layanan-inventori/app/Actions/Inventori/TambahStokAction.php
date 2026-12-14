<?php

namespace App\Actions\Inventori;

use App\Exceptions\KonflikIdempotensiException;
use App\Models\Menu;
use App\Models\RiwayatStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TambahStokAction
{
    /** @param array{sub: string, username: string} $pengguna */
    public function handle(string $kodeMenu, int $jumlah, string $restokId, array $pengguna, string $klien): Menu
    {
        return DB::transaction(function () use ($kodeMenu, $jumlah, $restokId, $pengguna, $klien): Menu {
            $menu = Menu::query()->where('kode_menu', $kodeMenu)->lockForUpdate()->firstOrFail();
            $sebelumnya = RiwayatStok::query()
                ->where('menu_id', $menu->id)
                ->where('restok_id', $restokId)
                ->first();

            if ($sebelumnya !== null) {
                if ($sebelumnya->perubahan !== $jumlah || $sebelumnya->sub !== $pengguna['sub']) {
                    throw new KonflikIdempotensiException($restokId, 'ID penambahan stok sudah digunakan untuk pencatatan lain.');
                }

                return $menu;
            }

            if ($menu->stok + $jumlah > 4_294_967_295) {
                throw ValidationException::withMessages(['jumlah' => 'Stok setelah penambahan melebihi batas kapasitas sistem.']);
            }

            $menu->increment('stok', $jumlah);
            RiwayatStok::query()->create([
                'menu_id' => $menu->id,
                'restok_id' => $restokId,
                'perubahan' => $jumlah,
                'alasan' => 'restok',
                'stok_sesudah' => $menu->stok,
                'oleh' => $pengguna['username'],
                'sub' => $pengguna['sub'],
                'klien' => $klien,
            ]);

            return $menu;
        }, 3);
    }
}
