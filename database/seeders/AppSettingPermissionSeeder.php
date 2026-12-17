<?php

namespace Database\Seeders;

use App\Models\ModulePermission;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class AppSettingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $module = ModulePermission::firstOrCreate(
            ['name' => 'App Setting'],
            ['parent_name' => 'Setting', 'sort_no' => 235]
        );

        if (!$module->parent_name) {
            $module->update(['parent_name' => 'Setting']);
        }

        foreach ([
            'view' => 'View',
            'create' => 'Create',
            'update' => 'Edit',
            'delete' => 'Delete',
        ] as $action => $label) {
            Permission::updateOrCreate(
                ['name' => 'app-setting-' . $action, 'guard_name' => 'web'],
                ['display_name' => $label, 'module_id' => $module->id]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
