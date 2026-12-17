<?php

use Database\Seeders\AppSettingPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('module_permissions') && Schema::hasTable('permissions')) {
            DB::transaction(fn () => (new AppSettingPermissionSeeder())->run());
        }
    }

    public function down(): void
    {
        // Preserve permissions that may already have been assigned to users.
    }
};
