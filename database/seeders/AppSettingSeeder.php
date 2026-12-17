<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\StaffExpense;
use Illuminate\Database\Seeder;

class AppSettingSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::firstOrCreate(
            ['key' => StaffExpense::EXPENSE_TYPE_SETTING_KEY],
            [
                'value' => json_encode(StaffExpense::DEFAULT_EXPENSE_TYPES, JSON_UNESCAPED_UNICODE),
                'status' => AppSetting::STATUS_ACTIVE,
                'user_id' => auth()->check() ? auth()->id() : null,
            ]
        );
    }
}
