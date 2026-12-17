<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('general_transactions') && !Schema::hasColumn('general_transactions', 'status')) {
            Schema::table('general_transactions', function (Blueprint $table) {
                $table->tinyInteger('status')->default(1)->after('total_amount');
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('general_transactions') && Schema::hasColumn('general_transactions', 'status')) {
            Schema::table('general_transactions', function (Blueprint $table) {
                $table->dropIndex(['status']);
                $table->dropColumn('status');
            });
        }
    }
};
