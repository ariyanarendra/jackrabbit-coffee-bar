<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_status_operasional', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pesanan_operasional_id')
                ->constrained('pesanan_operasionals')
                ->restrictOnDelete();
            $table->string('status_sebelum');
            $table->string('status_sesudah');
            $table->string('pelaku');
            $table->timestampTz('waktu');

            $table->index(['pesanan_operasional_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_status_operasional');
    }
};
