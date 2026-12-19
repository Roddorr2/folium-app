<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transfers') && ! Schema::hasColumn('transfers', 'reported_by_user_id')) {
            Schema::table('transfers', function (Blueprint $table) {
                $table->foreignId('reported_by_user_id')
                    ->nullable()
                    ->after('requested_by_user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transfers') && Schema::hasColumn('transfers', 'reported_by_user_id')) {
            Schema::table('transfers', function (Blueprint $table) {
                $table->dropForeign(['reported_by_user_id']);
                $table->dropColumn('reported_by_user_id');
            });
        }
    }
};
