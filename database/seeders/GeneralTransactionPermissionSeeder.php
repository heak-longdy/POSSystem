<?php

namespace Database\Seeders;

use App\Models\ModulePermission;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class GeneralTransactionPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $module = ModulePermission::firstOrCreate(
            ['name' => 'General Transaction'],
            ['sort_no' => 230]
        );

        foreach ([
            'view' => 'View',
            'create' => 'Create',
            'update' => 'Edit',
            'delete' => 'Delete',
        ] as $action => $label) {
            Permission::updateOrCreate(
                ['name' => 'general-transaction-' . $action, 'guard_name' => 'web'],
                ['display_name' => $label, 'module_id' => $module->id]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
