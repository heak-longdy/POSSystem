<?php

use Database\Seeders\StockOnHandReportPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('module_permissions') || !Schema::hasTable('permissions')) {
            return;
        }

        DB::transaction(function () {
            (new StockOnHandReportPermissionSeeder())->run();
        });
    }

    public function down(): void
    {
        // Preserve permissions that may already have been assigned to users.
    }
};
