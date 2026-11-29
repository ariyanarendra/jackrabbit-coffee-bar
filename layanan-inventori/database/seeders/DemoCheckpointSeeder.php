<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

class DemoCheckpointSeeder extends Seeder
{
    public function run(): void
    {
        $menu = [
            ['MNU-CP2-001', 'Kopi Susu Aren', 25000, 24],
            ['MNU-CP2-002', 'Cafe Latte', 28000, 18],
            ['MNU-CP2-003', 'Americano', 22000, 20],
            ['MNU-CP2-004', 'Matcha Latte', 32000, 12],
            ['MNU-CP2-005', 'Butter Croissant', 26000, 10],
            ['MNU-CP2-006', 'Chocolate', 30000, 14],
        ];

        foreach ($menu as [$kode, $nama, $harga, $stok]) {
            Menu::query()->firstOrCreate(
                ['kode_menu' => $kode],
                ['nama_menu' => $nama, 'harga_satuan' => $harga, 'stok' => $stok],
            );
        }
    }
}
