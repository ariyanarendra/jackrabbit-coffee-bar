<?php

use App\Http\Controllers\SesiKasirController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'checkpoint')->name('cp2.home');
Route::get('/cp2/login', [SesiKasirController::class, 'masuk'])->name('cp2.login');
Route::get('/cp2/callback', [SesiKasirController::class, 'callback']);
Route::get('/cp2/session', [SesiKasirController::class, 'sesi']);
Route::post('/cp2/logout', [SesiKasirController::class, 'keluar'])->name('cp2.logout');
