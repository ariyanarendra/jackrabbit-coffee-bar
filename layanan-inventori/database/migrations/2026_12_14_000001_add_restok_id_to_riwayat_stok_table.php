<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_stok', function (Blueprint $table): void {
            $table->string('kode_pesanan')->nullable()->change();
            $table->uuid('restok_id')->nullable();
            $table->unique(['menu_id', 'restok_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('riwayat_stok')->whereNull('kode_pesanan')->exists()) {
            throw new RuntimeException('Rollback akan menghilangkan riwayat restok yang sudah tercatat.');
        }

        Schema::table('riwayat_stok', function (Blueprint $table): void {
            $table->dropUnique(['menu_id', 'restok_id']);
            $table->dropColumn('restok_id');
            $table->string('kode_pesanan')->nullable(false)->change();
        });
    }
};
