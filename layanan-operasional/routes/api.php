<?php

use App\Http\Controllers\Api\V1\OperasionalController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('pantau-pesanan', [OperasionalController::class, 'pantauPesananKasir'])
        ->middleware('akses:pesanan:tulis')
        ->name('operasional.pantau-pesanan');

    Route::patch('pantau-pesanan/{kode}/selesai', [OperasionalController::class, 'selesaikanPesananKasir'])
        ->middleware('akses:pesanan:tulis,kasir')
        ->name('operasional.pesanan.selesai-kasir');

    Route::get('pantau-pesanan/{kode}/struk', [OperasionalController::class, 'lihatStrukKasir'])
        ->middleware('akses:pesanan:tulis,kasir')
        ->name('operasional.pesanan.struk-kasir');

    Route::get('pesanan', [OperasionalController::class, 'index'])
        ->middleware('akses:operasional:baca')
        ->name('operasional.pesanan.index');

    Route::get('pesanan/{kode}', [OperasionalController::class, 'show'])
        ->middleware('akses:operasional:baca')
        ->name('operasional.pesanan.show');

    Route::patch(
        'pesanan/{kode}/status',
        [OperasionalController::class, 'updateStatus'],
    )->middleware('akses:operasional:tulis')
        ->name('operasional.pesanan.status.update');
});
