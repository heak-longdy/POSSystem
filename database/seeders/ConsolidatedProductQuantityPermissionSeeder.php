<?php

namespace Database\Seeders;

use App\Models\ModulePermission;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class ConsolidatedProductQuantityPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $module = ModulePermission::firstOrCreate(
            ['name' => 'Consolidated Product Quantity'],
            ['parent_name' => 'Report Management', 'sort_no' => 203]
        );
        foreach (['view' => 'View', 'excel' => 'Excel'] as $action => $label) {
            Permission::firstOrCreate(
                ['name' => 'report-consolidated-product-quantity-' . $action, 'guard_name' => 'web'],
                ['display_name' => $label, 'module_id' => $module->id]
            );
        }

        $obsoletePermissionIds = DB::table('permissions')
            ->where('name', 'report-consolidated-product-quantity-payment')
            ->pluck('id')
            ->all();

        if (!empty($obsoletePermissionIds)) {
            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')->whereIn('permission_id', $obsoletePermissionIds)->delete();
            }
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $obsoletePermissionIds)->delete();
            }
            DB::table('permissions')->whereIn('id', $obsoletePermissionIds)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
