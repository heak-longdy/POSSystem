<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Recover cleanly if a previous failed run left empty tables without constraints.
        if (
            Schema::hasTable('other_incomes')
            && !Schema::hasColumn('other_incomes', 'source_type')
        ) {
            if (
                Schema::hasTable('consolidated_product_income_payments')
                && DB::table('consolidated_product_income_payments')->count() === 0
            ) {
                Schema::drop('consolidated_product_income_payments');
            }
            if (
                Schema::hasTable('consolidated_product_income_settlements')
                && DB::table('consolidated_product_income_settlements')->count() === 0
            ) {
                Schema::drop('consolidated_product_income_settlements');
            }
        }

        if (!Schema::hasTable('consolidated_product_income_settlements')) {
            Schema::create('consolidated_product_income_settlements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->unsignedBigInteger('shop_id')->nullable();
                $table->unsignedBigInteger('shop_scope_id')->default(0)->comment('0 when shop_id is null, otherwise shop_id');
                $table->date('period_start');
                $table->date('period_end');
                $table->string('active_scope_key', 120)->nullable()->comment('Unique active key product:shop_scope:start:end');
                $table->decimal('expected_income_amount', 15, 2)->default(0.00);
                $table->decimal('paid_amount', 15, 2)->default(0.00);
                $table->decimal('remaining_amount', 15, 2)->default(0.00);
                $table->string('payment_status', 20)->default('unpaid')->comment('unpaid, partial, paid');
                $table->date('last_payment_date')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('product_id', 'cpq_settle_product_idx');
                $table->index('supplier_id', 'cpq_settle_supplier_idx');
                $table->index('shop_id', 'cpq_settle_shop_idx');
                $table->unique('active_scope_key', 'cpq_settle_scope_uq');
                $table->index('payment_status', 'cpq_settle_status_idx');
                $table->index(['product_id', 'period_start', 'period_end'], 'cpq_settle_prod_period_idx');
                $table->index(['payment_status', 'period_start', 'period_end'], 'cpq_settle_stat_period_idx');

                if (Schema::hasTable('products')) {
                    $table->foreign('product_id', 'cpq_settle_product_fk')->references('id')->on('products')->onDelete('restrict');
                }
                if (Schema::hasTable('suppliers')) {
                    $table->foreign('supplier_id', 'cpq_settle_supplier_fk')->references('id')->on('suppliers')->onDelete('set null');
                }
                if (Schema::hasTable('shops')) {
                    $table->foreign('shop_id', 'cpq_settle_shop_fk')->references('id')->on('shops')->onDelete('set null');
                }
                if (Schema::hasTable('users')) {
                    $table->foreign('created_by', 'cpq_settle_created_fk')->references('id')->on('users')->onDelete('set null');
                    $table->foreign('updated_by', 'cpq_settle_updated_fk')->references('id')->on('users')->onDelete('set null');
                }
            });
        }

        if (!Schema::hasTable('consolidated_product_income_payments')) {
            Schema::create('consolidated_product_income_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('settlement_id');
                $table->string('payment_number', 50)->comment('e.g. PAY-CPQ-202612-0001');
                $table->unsignedBigInteger('supplier_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('shop_id')->nullable();
                $table->unsignedBigInteger('other_income_id')->nullable();
                $table->unsignedBigInteger('other_income_payment_id')->nullable();
                $table->decimal('amount', 15, 2);
                $table->date('payment_date');
                $table->string('payment_method', 50)->default('Cash');
                $table->string('reference_no', 100)->nullable();
                $table->string('receipt_path', 500)->nullable();
                $table->string('receipt_name', 255)->nullable();
                $table->text('note')->nullable();
                $table->char('payment_request_key', 36)->nullable();
                $table->char('payment_payload_hash', 64)->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->softDeletes();

                $table->index('settlement_id', 'cpq_pay_settlement_idx');
                $table->unique('payment_number', 'cpq_pay_number_uq');
                $table->index('supplier_id', 'cpq_pay_supplier_idx');
                $table->index('product_id', 'cpq_pay_product_idx');
                $table->index('shop_id', 'cpq_pay_shop_idx');
                $table->unique('other_income_id', 'cpq_pay_oi_uq');
                $table->unique('other_income_payment_id', 'cpq_pay_oip_uq');
                $table->index('payment_date', 'cpq_pay_date_idx');
                $table->unique('payment_request_key', 'cpq_pay_req_key_uq');
                $table->index(['settlement_id', 'payment_date'], 'cpq_pay_settle_date_idx');

                $table->foreign('settlement_id', 'cpq_pay_settlement_fk')
                    ->references('id')->on('consolidated_product_income_settlements')->onDelete('cascade');

                if (Schema::hasTable('suppliers')) {
                    $table->foreign('supplier_id', 'cpq_pay_supplier_fk')
                        ->references('id')->on('suppliers')->onDelete('restrict');
                }
                if (Schema::hasTable('products')) {
                    $table->foreign('product_id', 'cpq_pay_product_fk')
                        ->references('id')->on('products')->onDelete('restrict');
                }
                if (Schema::hasTable('shops')) {
                    $table->foreign('shop_id', 'cpq_pay_shop_fk')
                        ->references('id')->on('shops')->onDelete('set null');
                }
                if (Schema::hasTable('other_incomes')) {
                    $table->foreign('other_income_id', 'cpq_pay_oi_fk')
                        ->references('id')->on('other_incomes')->onDelete('set null');
                }
                if (Schema::hasTable('other_income_payments')) {
                    $table->foreign('other_income_payment_id', 'cpq_pay_oip_fk')
                        ->references('id')->on('other_income_payments')->onDelete('set null');
                }
                if (Schema::hasTable('users')) {
                    $table->foreign('created_by', 'cpq_pay_created_fk')
                        ->references('id')->on('users')->onDelete('restrict');
                }
            });
        }

        if (Schema::hasTable('other_incomes')) {
            Schema::table('other_incomes', function (Blueprint $table) {
                if (!Schema::hasColumn('other_incomes', 'source_type')) {
                    $table->string('source_type', 64)->nullable()->after('description');
                }
                if (!Schema::hasColumn('other_incomes', 'source_id')) {
                    $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
                }
            });

            Schema::table('other_incomes', function (Blueprint $table) {
                $table->unique(['source_type', 'source_id'], 'other_incomes_source_uq');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('other_incomes')) {
            Schema::table('other_incomes', function (Blueprint $table) {
                try {
                    $table->dropUnique('other_incomes_source_uq');
                } catch (\Throwable $e) {
                }
                foreach (['source_id', 'source_type'] as $col) {
                    if (Schema::hasColumn('other_incomes', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('consolidated_product_income_payments');
        Schema::dropIfExists('consolidated_product_income_settlements');
    }
};
