<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'suspended_until')) {
                $table->timestamp('suspended_until')->nullable()->after('dni');
            }
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->index(['user_id', 'returned_at'], 'loans_user_id_returned_at_index');
            $table->index(['item_id', 'returned_at'], 'loans_item_id_returned_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex('loans_user_id_returned_at_index');
            $table->dropIndex('loans_item_id_returned_at_index');
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'suspended_until')) {
                $table->dropColumn('suspended_until');
            }
        });
    }
};
