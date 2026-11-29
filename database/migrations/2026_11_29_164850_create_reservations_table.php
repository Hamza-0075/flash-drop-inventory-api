<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('user_uuid')
                ->constrained('users', 'uuid')
                ->cascadeOnDelete();
            $table->foreignUuid('drop_uuid')
                ->constrained('drops', 'uuid')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('quantity');
            $table->enum('status', [
                'pending',
                'confirmed',
                'expired',
            ])->default('pending');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['drop_uuid', 'status', 'expires_at']);
            $table->index(['user_uuid', 'drop_uuid', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
