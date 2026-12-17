<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IncomeExpenseReportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncomeExpenseReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-18 12:00:00');
        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        Schema::create('shops', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->tinyInteger('status')->default(1); $table->softDeletes();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->id(); $table->string('name')->nullable(); $table->string('phone')->nullable(); $table->softDeletes();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('shop_id')->nullable(); $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); $table->string('invoice_number')->nullable();
            $table->string('payment_status')->nullable(); $table->string('pay_way')->nullable(); $table->text('remark')->nullable();
            $table->dateTime('order_date')->nullable(); $table->dateTime('payment_date')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('code')->nullable(); $table->double('cost')->default(0);
            $table->tinyInteger('status')->default(1); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('shop_products', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('shop_id'); $table->unsignedBigInteger('product_id'); $table->double('price')->default(0);
        });
        Schema::create('order_details', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('order_id'); $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable(); $table->string('type')->default('product');
            $table->boolean('is_bonus')->default(false); $table->double('price')->default(0);
            $table->decimal('original_price', 15, 2)->nullable(); $table->decimal('unit_price', 15, 2)->nullable();
            $table->string('pricing_method', 32)->nullable(); $table->decimal('qty', 10, 2)->default(1);
            $table->double('product_discount')->default(0); $table->string('product_discount_type')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('order_payments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('order_id'); $table->double('amount');
            $table->string('payment_method')->nullable(); $table->dateTime('payment_date')->nullable();
            $table->text('note')->nullable(); $table->unsignedBigInteger('created_by')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('other_income_categories', function (Blueprint $table) {
            $table->id(); $table->string('name');
        });
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id(); $table->string('name')->nullable(); $table->softDeletes();
        });
        Schema::create('other_incomes', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('category_id')->nullable(); $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable(); $table->unsignedBigInteger('created_by')->nullable();
            $table->string('title')->nullable(); $table->date('income_date')->nullable(); $table->decimal('received_amount', 15, 2)->default(0);
            $table->string('payment_status')->nullable(); $table->string('reference_no')->nullable(); $table->text('description')->nullable();
            $table->tinyInteger('status')->default(1); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('other_income_payments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('other_income_id'); $table->string('payment_number')->nullable();
            $table->decimal('amount', 15, 2); $table->date('payment_date')->nullable(); $table->string('payment_method')->nullable();
            $table->string('reference_no')->nullable(); $table->text('note')->nullable(); $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('staffs', function (Blueprint $table) {
            $table->id(); $table->string('name')->nullable(); $table->string('phone_number')->nullable(); $table->softDeletes();
        });
        Schema::create('staff_expenses', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('staff_id')->nullable(); $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); $table->string('type'); $table->decimal('amount', 15, 2);
            $table->date('expense_date'); $table->text('description')->nullable(); $table->tinyInteger('status')->default(1);
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('purchases', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('supplier_id')->nullable(); $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); $table->string('purchase_number')->nullable();
            $table->string('reference_no')->nullable(); $table->text('remark')->nullable(); $table->tinyInteger('status')->default(1);
            $table->string('order_status')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('purchase_id'); $table->string('payment_number')->nullable();
            $table->decimal('amount', 15, 2); $table->date('payment_date')->nullable(); $table->string('payment_method')->nullable();
            $table->string('reference_no')->nullable(); $table->text('note')->nullable(); $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps(); $table->softDeletes();
        });

        DB::table('shops')->insert([
            ['id' => 1, 'name' => 'Central', 'status' => 1],
            ['id' => 2, 'name' => 'Airport', 'status' => 1],
        ]);
        DB::table('customers')->insert(['id' => 1, 'name' => 'Mina Customer', 'phone' => '012345678']);
        DB::table('suppliers')->insert(['id' => 1, 'name' => 'Tea Supplier']);
        DB::table('other_income_categories')->insert(['id' => 1, 'name' => 'Supplier Bonus']);
        DB::table('staffs')->insert(['id' => 1, 'name' => 'Sokha Chan', 'phone_number' => '098765432']);
        DB::table('products')->insert([
            ['id' => 1, 'name' => 'Product A', 'code' => 'PA-001', 'cost' => 10.90, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Product B', 'code' => 'PB-002', 'cost' => 5.00, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'Product C', 'code' => 'PC-003', 'cost' => 4.00, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        // Current catalog selling price was raised to $99.00, which must NOT affect historical order income.
        DB::table('shop_products')->insert([
            ['id' => 1, 'shop_id' => 1, 'product_id' => 1, 'price' => 99.00],
        ]);
        DB::table('orders')->insert([
            ['id' => 1, 'shop_id' => 1, 'customer_id' => 1, 'created_by' => 5, 'invoice_number' => 'INV-100', 'payment_status' => 'Partial', 'pay_way' => 'Cash', 'order_date' => '2026-10-18 14:30:00', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'shop_id' => 1, 'customer_id' => 1, 'created_by' => 5, 'invoice_number' => 'INV-CANCEL', 'payment_status' => 'Cancelled', 'pay_way' => 'Cash', 'order_date' => '2026-10-18 10:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'shop_id' => 2, 'customer_id' => 1, 'created_by' => 6, 'invoice_number' => 'INV-PEND', 'payment_status' => 'Pending', 'pay_way' => 'ABA', 'order_date' => '2026-10-17 11:00:00', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('order_details')->insert([
            // Product A: ($11.90 - $10.90) * 1 = $1.00
            ['id' => 1, 'order_id' => 1, 'product_id' => 1, 'type' => 'product', 'is_bonus' => false, 'price' => 11.90, 'original_price' => 11.90, 'unit_price' => 11.90, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 1, 'product_discount' => 0, 'product_discount_type' => null, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Product B with custom unit price: uses raw order_details.price ($12.00 - $5.00) * 2 = $14.00
            ['id' => 2, 'order_id' => 1, 'product_id' => 2, 'type' => 'product', 'is_bonus' => false, 'price' => 12.00, 'original_price' => 12.00, 'unit_price' => 8.50, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 2, 'product_discount' => 3.50, 'product_discount_type' => 'usd', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Product C legacy 20% discount: uses raw order_details.price ($10.00 - $4.00) * 1 = $6.00
            ['id' => 3, 'order_id' => 1, 'product_id' => 3, 'type' => 'product', 'is_bonus' => false, 'price' => 10.00, 'original_price' => null, 'unit_price' => null, 'pricing_method' => null, 'qty' => 1, 'product_discount' => 20, 'product_discount_type' => 'percent', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Bonus item must be excluded ($0.00 impact)
            ['id' => 4, 'order_id' => 1, 'product_id' => 1, 'type' => 'product', 'is_bonus' => true, 'price' => 0, 'original_price' => 0, 'unit_price' => 0, 'pricing_method' => 'bonus', 'qty' => 3, 'product_discount' => 0, 'product_discount_type' => null, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Soft-deleted line must be excluded
            ['id' => 5, 'order_id' => 1, 'product_id' => 1, 'type' => 'product', 'is_bonus' => false, 'price' => 50.00, 'original_price' => 50.00, 'unit_price' => 50.00, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 1, 'product_discount' => 0, 'product_discount_type' => null, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
            // Cancelled order must be excluded
            ['id' => 6, 'order_id' => 2, 'product_id' => 1, 'type' => 'product', 'is_bonus' => false, 'price' => 20.00, 'original_price' => 20.00, 'unit_price' => 20.00, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 5, 'product_discount' => 0, 'product_discount_type' => null, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Prior-day pending order for date range and shop filter checks: ($12.90 - $10.90) * 1 = $2.00
            ['id' => 7, 'order_id' => 3, 'product_id' => 1, 'type' => 'product', 'is_bonus' => false, 'price' => 12.90, 'original_price' => 12.90, 'unit_price' => 12.90, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 1, 'product_discount' => 0, 'product_discount_type' => null, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
        ]);
        // Order payments are no longer included in Income and Expense Report
        DB::table('order_payments')->insert([
            ['id' => 1, 'order_id' => 1, 'amount' => 500, 'payment_method' => 'Cash', 'payment_date' => '2026-10-18 09:00:00', 'note' => 'Installment', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('other_incomes')->insert([
            ['id' => 1, 'category_id' => 1, 'supplier_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'title' => 'Quarterly supplier bonus', 'income_date' => '2026-10-18', 'received_amount' => 40, 'payment_status' => 'paid', 'reference_no' => 'OI-001', 'description' => null, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'category_id' => 1, 'supplier_id' => null, 'shop_id' => 1, 'created_by' => 5, 'title' => 'Disabled income', 'income_date' => '2026-10-18', 'received_amount' => 200, 'payment_status' => null, 'reference_no' => null, 'description' => null, 'status' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('other_income_payments')->insert([
            ['id' => 1, 'other_income_id' => 1, 'payment_number' => 'PAY-CPQ-1', 'amount' => 40, 'payment_date' => '2026-10-19', 'payment_method' => 'ABA Pay', 'reference_no' => null, 'note' => 'Payment next day', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('staff_expenses')->insert([
            ['id' => 1, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Salary', 'amount' => 20, 'expense_date' => '2026-10-18', 'description' => 'October salary', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Deduction', 'amount' => 5, 'expense_date' => '2026-10-18', 'description' => 'Uniform deduction', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Other', 'amount' => 100, 'expense_date' => '2026-10-18', 'description' => 'Disabled expense', 'status' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        // Stock purchases are no longer included in Income and Expense Report
        DB::table('purchases')->insert(['id' => 1, 'supplier_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'purchase_number' => 'PO-100', 'status' => 1, 'order_status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_payments')->insert([
            ['id' => 1, 'purchase_id' => 1, 'payment_number' => 'PAY-PO-1', 'amount' => 300, 'payment_date' => '2026-10-18', 'payment_method' => 'bank_transfer', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs(new User(['name' => 'Report admin', 'role' => 'super_admin', 'data_access' => 'all', 'language_preference' => 'en']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_income_and_expense_report_computes_order_margin_other_income_and_staff_expenses(): void
    {
        $response = $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'ungrouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18',
        ]))->assertOk();

        // 3 active non-bonus order details + 1 active other income + 2 active staff expenses = 6 rows
        $response->assertJsonCount(6, 'rows');
        $response->assertJsonPath('summary.transactions_count', 6);
        // Order income = 1.00 + 14.00 + 6.00 = 21.00
        $response->assertJsonPath('summary.order_income', 21);
        $response->assertJsonPath('summary.other_income', 40);
        // Total income = 21.00 + 40.00 = 61.00
        $response->assertJsonPath('summary.total_income', 61);
        $response->assertJsonPath('summary.staff_expense_gross', 20);
        $response->assertJsonPath('summary.staff_deductions', 5);
        $response->assertJsonPath('summary.staff_expenses', 15);
        // Total expense = Total staff expense = 15.00 (Stock purchases ignored)
        $response->assertJsonPath('summary.total_expenses', 15);
        // Net income = 61.00 - 15.00 = 46.00
        $response->assertJsonPath('summary.net_income', 46);

        $rows = $response->json('rows');
        $productA = collect($rows)->firstWhere('id', 1);
        $this->assertSame('order_income', $productA['source_key']);
        $this->assertSame('2026-10-18', $productA['transaction_date']);
        $this->assertSame('INV-100', $productA['reference']);
        $this->assertSame('Product A (INV-100)', $productA['description']);
        $this->assertEquals(1.0, $productA['income_amount']);

        $productB = collect($rows)->firstWhere('id', 2);
        $this->assertEquals(12.0, $productB['selling_price']);
        $this->assertEquals(14.0, $productB['income_amount']);

        $productC = collect($rows)->firstWhere('id', 3);
        $this->assertEquals(10.0, $productC['selling_price']);
        $this->assertEquals(6.0, $productC['income_amount']);

        $otherIncome = collect($rows)->firstWhere('source_key', 'other_income');
        $this->assertSame('2026-10-18', $otherIncome['transaction_date']);
        $this->assertSame('OI-001', $otherIncome['reference']);
        $this->assertEquals(40.0, $otherIncome['income_amount']);

        $deduction = collect($rows)->firstWhere('expense_type', 'Deduction');
        $this->assertEquals(-5.0, $deduction['expense_amount']);
        $this->assertEquals(5.0, $deduction['net_amount']);
    }

    public function test_grouping_filters_monthly_period_details_and_export_ignore_page(): void
    {
        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'ungrouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18', 'page' => 99,
        ]))->assertOk()->assertJsonCount(6, 'rows');

        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'grouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18',
        ]))->assertOk()->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.order_income', 21)
            ->assertJsonPath('rows.0.other_income', 40)
            ->assertJsonPath('rows.0.total_income', 61)
            ->assertJsonPath('rows.0.total_expenses', 15)
            ->assertJsonPath('rows.0.net_income', 46);

        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'monthly', 'grouping' => 'grouped', 'year' => 2026, 'from_month' => 10, 'to_month' => 10,
            'source' => 'order_income', 'shop_id' => 2, 'payment_method' => 'aba', 'search' => 'Mina Customer', 'page' => 9,
        ]))->assertOk()->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.transactions_count', 1)
            ->assertJsonPath('rows.0.order_income', 2);

        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'grouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18',
            'source' => 'stock_purchase',
        ]))->assertStatus(422);

        $this->getJson(route('admin-report-income-expense-details', ['period' => '2026-10-18', 'source' => 'staff_expense']))
            ->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('summary.total_expenses', 15);

        $this->getJson(route('admin-report-income-expense-details', ['period' => '2026-99-99']))
            ->assertNotFound();
    }

    public function test_daily_and_monthly_report_views_render(): void
    {
        $this->get(route('admin-report-income-expense-daily', ['grouping' => 'grouped']))
            ->assertOk()
            ->assertSee('Income and Expense Report')
            ->assertSee('income-expense-report-datepicker')
            ->assertSee('btn-view-details', false)
            ->assertSee('View Details')
            ->assertSee('Total order income')
            ->assertSee('Net income')
            ->assertDontSee('Stock purchase')
            ->assertSee('Close');

        $this->get(route('admin-report-income-expense-monthly', ['grouping' => 'grouped']))
            ->assertOk()
            ->assertSee('Monthly income &amp; expense', false);
    }

    public function test_ownership_scope_filters_all_source_records_for_own_data_users(): void
    {
        $owner = new User(['name' => 'Own data user', 'role' => 'admin', 'data_access' => 'own', 'language_preference' => 'en']);
        $owner->setAttribute('id', 5);
        $this->actingAs($owner);

        $query = app(IncomeExpenseReportService::class)->query('2026-10-18', '2026-10-18', [
            'source' => 'all', 'shop_id' => '', 'payment_method' => 'all', 'expense_type' => 'all', 'search' => '',
        ]);

        $this->assertSame(6, $query->count());
        DB::table('orders')->where('id', 1)->update(['created_by' => 6]);
        DB::table('other_incomes')->where('id', 1)->update(['created_by' => 6]);
        DB::table('staff_expenses')->whereIn('id', [1, 2])->update(['created_by' => 6]);
        $this->assertSame(0, app(IncomeExpenseReportService::class)->query('2026-10-18', '2026-10-18', [
            'source' => 'all', 'shop_id' => '', 'payment_method' => 'all', 'expense_type' => 'all', 'search' => '',
        ])->count());
    }

    public function test_negative_order_margin_legacy_usd_discount_and_other_income_without_payments(): void
    {
        DB::table('orders')->insert([
            ['id' => 4, 'shop_id' => 1, 'customer_id' => 1, 'created_by' => 5, 'invoice_number' => 'INV-LOSS', 'payment_status' => 'Paid', 'pay_way' => 'Cash', 'order_date' => '2026-11-05 16:45:00', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('order_details')->insert([
            // Below cost raw order_details.price (ignores higher unit_price): ($8.00 - $10.90) * 2 = -$5.80
            ['id' => 8, 'order_id' => 4, 'product_id' => 1, 'type' => 'product', 'is_bonus' => false, 'price' => 8.00, 'original_price' => 12.00, 'unit_price' => 9.00, 'pricing_method' => 'auto_unit_price_v1', 'qty' => 2, 'product_discount' => 3.00, 'product_discount_type' => 'usd', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            // Legacy USD discount ignored in favor of raw order_details.price: ($10.00 - $5.00) * 1 = +$5.00
            ['id' => 9, 'order_id' => 4, 'product_id' => 2, 'type' => 'product', 'is_bonus' => false, 'price' => 10.00, 'original_price' => null, 'unit_price' => null, 'pricing_method' => null, 'qty' => 1, 'product_discount' => 2.50, 'product_discount_type' => 'usd', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
        ]);
        // Other Income with no rows in other_income_payments should still count by income_date and received_amount
        DB::table('other_incomes')->insert([
            ['id' => 3, 'category_id' => 1, 'supplier_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'title' => 'Direct Rebate', 'income_date' => '2026-11-05', 'received_amount' => 10.00, 'payment_status' => 'paid', 'reference_no' => 'OI-NOV', 'description' => null, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('staff_expenses')->insert([
            ['id' => 4, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Bonus', 'amount' => 15.00, 'expense_date' => '2026-11-05', 'description' => 'Sales target bonus', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'grouped', 'from_date' => '2026-11-05', 'to_date' => '2026-11-05',
        ]))->assertOk();

        // Order income = -5.80 + 5.00 = -0.80; Other income = 10.00; Total income = 9.20; Total expense = 15.00; Net income = -5.80
        $response->assertJsonPath('summary.order_income', -0.8);
        $response->assertJsonPath('summary.other_income', 10);
        $response->assertJsonPath('summary.total_income', 9.2);
        $response->assertJsonPath('summary.total_expenses', 15);
        $response->assertJsonPath('summary.net_income', -5.8);
    }
}
