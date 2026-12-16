<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Drop obsolete Consolidated Product Quantity payment tables, linked columns,
     * and payment permission if they were previously migrated or seeded.
     */
    public function up(): void
    {
        Schema::dropIfExists('consolidated_product_income_payments');
        Schema::dropIfExists('consolidated_product_income_settlements');

        if (Schema::hasTable('other_incomes')) {
            Schema::table('other_incomes', function (Blueprint $table) {
                try {
                    $table->dropUnique('other_incomes_source_uq');
                } catch (\Throwable $e) {
                }
            });

            foreach (['source_id', 'source_type'] as $column) {
                if (Schema::hasColumn('other_incomes', $column)) {
                    Schema::table('other_incomes', function (Blueprint $table) use ($column) {
                        $table->dropColumn($column);
                    });
                }
            }
        }

        if (Schema::hasTable('permissions')) {
            $permIds = DB::table('permissions')
                ->where('name', 'report-consolidated-product-quantity-payment')
                ->pluck('id')
                ->all();

            if (!empty($permIds)) {
                if (Schema::hasTable('model_has_permissions')) {
                    DB::table('model_has_permissions')->whereIn('permission_id', $permIds)->delete();
                }
                if (Schema::hasTable('role_has_permissions')) {
                    DB::table('role_has_permissions')->whereIn('permission_id', $permIds)->delete();
                }
                DB::table('permissions')->whereIn('id', $permIds)->delete();
            }

            if (class_exists(PermissionRegistrar::class)) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Obsolete payment feature intentionally not restored on rollback.
    }
};
