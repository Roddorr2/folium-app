<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reservations')) {
            Schema::create('reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('pickup_branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
                $table->enum('status', ['pending', 'ready', 'fulfilled', 'cancelled', 'expired'])->default('pending');
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['work_id', 'status', 'created_at', 'id'], 'reservations_fifo_queue_idx');
                $table->index(['user_id', 'status'], 'reservations_user_status_idx');
                $table->index(['item_id', 'status'], 'reservations_item_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
