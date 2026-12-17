<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Module tables that use Tools::onSave / Tools::onUpdateStatus and require a `user` column.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'products',
        'shops',
        'categories',
        'uoms',
        'suppliers',
        'users',
        'staff_expenses',
        'other_income_categories',
        'other_incomes',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'user')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $column = $table->unsignedBigInteger('user')->nullable();
                    if (Schema::hasColumn($tableName, 'status')) {
                        $column->after('status');
                    }
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse($this->tables) as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'user')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('user');
                });
            }
        }
    }
};
