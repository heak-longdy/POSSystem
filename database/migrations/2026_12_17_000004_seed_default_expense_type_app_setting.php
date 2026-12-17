<?php

use Database\Seeders\AppSettingSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings')) {
            (new AppSettingSeeder())->run();
        }
    }

    public function down(): void
    {
        // Preserve administrator-configured EXPENSE_TYPE settings.
    }
};
