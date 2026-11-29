<?php

use App\Http\Controllers\Api\V1\InventoriController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:per-klien')->group(function (): void {
    Route::get('menu/{kode}', [InventoriController::class, 'show'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.menu.show');

    Route::post('stok/cek', [InventoriController::class, 'cekStok'])
        ->middleware('jwt:inventori:baca')
        ->name('inventori.stok.cek');

    Route::post('stok/kurangi', [InventoriController::class, 'kurangiStok'])
        ->middleware('jwt:inventori:tulis')
        ->name('inventori.stok.kurangi');
});