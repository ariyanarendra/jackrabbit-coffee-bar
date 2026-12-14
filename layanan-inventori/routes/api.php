<?php

use App\Http\Controllers\Api\V1\InventoriController;
use App\Http\Controllers\Api\V1\ProfilSayaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:per-klien')->group(function (): void {
    Route::get('saya', ProfilSayaController::class)
        ->middleware('jwt')
        ->name('inventori.saya');

    Route::get('menu', [InventoriController::class, 'index'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.menu.index');

    Route::get('menu/{kode}', [InventoriController::class, 'show'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.menu.show');

    Route::get('menu/{kode}/riwayat-stok', [InventoriController::class, 'riwayatStok'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.menu.riwayat-stok');

    Route::get('stok/operasional', [InventoriController::class, 'index'])
        ->middleware('jwt:operasional:tulis,petugas-operasional')
        ->name('inventori.stok.operasional');

    Route::post('stok/tambah', [InventoriController::class, 'tambahStok'])
        ->middleware('jwt:operasional:tulis,petugas-operasional')
        ->name('inventori.stok.tambah');

    Route::post('stok/cek', [InventoriController::class, 'cekStok'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.stok.cek');

    Route::post('stok/kurangi', [InventoriController::class, 'kurangiStok'])
        ->middleware('jwt:inventori:tulis')
        ->name('inventori.stok.kurangi');

    Route::post('stok/batalkan-pengurangan', [InventoriController::class, 'batalkanPengurangan'])
        ->middleware('jwt:inventori:tulis')
        ->name('inventori.stok.batalkan-pengurangan');
});
