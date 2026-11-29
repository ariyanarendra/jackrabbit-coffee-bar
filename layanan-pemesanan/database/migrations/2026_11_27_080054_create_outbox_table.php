<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox', function (Blueprint $table): void {
            $table->id();
            $table->uuid('message_id')->unique();
            $table->string('jenis', 60);
            $table->string('routing_key', 60);
            $table->json('payload');
            $table->timestamp('dikirim_pada')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['dikirim_pada', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox');
    }
};
