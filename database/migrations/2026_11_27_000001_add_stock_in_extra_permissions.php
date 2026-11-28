<?php

use App\Models\ModulePermission;
use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $module = ModulePermission::where('name', 'Stock In')->first();
            if (!$module) {
                $module = ModulePermission::create([
                    'name' => 'Stock In',
                    'parent_name' => 'Inventory Management',
                    'sort_no' => 13,
                ]);
            }

            $permissions = [
                'stock-in-view' => 'View',
                'stock-in-create' => 'Create',
                'stock-in-update' => 'Edit',
                'stock-in-delete' => 'Delete',
                'stock-in-full-receive' => 'Fully Received',
                'stock-in-add-payment' => 'Add Payment',
                'stock-in-paid' => 'Payment Status (Paid)',
            ];

            foreach ($permissions as $name => $displayName) {
                $perm = Permission::where('name', $name)->where('guard_name', 'web')->first();
                if (!$perm) {
                    Permission::create([
                        'name' => $name,
                        'guard_name' => 'web',
                        'display_name' => $displayName,
                        'module_id' => $module->id,
                    ]);
                } elseif (!$perm->module_id) {
                    $perm->update(['module_id' => $module->id]);
                }
            }
        });

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve permissions that may already have been assigned to users.
    }
};
