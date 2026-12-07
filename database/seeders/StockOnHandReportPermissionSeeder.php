<?php

namespace Database\Seeders;

use App\Models\ModulePermission;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class StockOnHandReportPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $module = ModulePermission::firstOrCreate(
            ['name' => 'Stock On Hand Report'],
            ['parent_name' => 'Report Management', 'sort_no' => 204]
        );

        foreach (['view' => 'View', 'excel' => 'Excel'] as $action => $label) {
            Permission::firstOrCreate(
                ['name' => 'report-stock-on-hand-' . $action, 'guard_name' => 'web'],
                ['display_name' => $label, 'module_id' => $module->id]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
