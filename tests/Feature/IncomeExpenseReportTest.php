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
            $table->string('source_type')->nullable(); $table->unsignedBigInteger('source_id')->nullable();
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
        DB::table('orders')->insert([
            ['id' => 1, 'shop_id' => 1, 'customer_id' => 1, 'created_by' => 5, 'invoice_number' => 'INV-100', 'payment_status' => 'Partial', 'pay_way' => 'Cash', 'order_date' => '2026-10-01 10:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'shop_id' => 1, 'customer_id' => 1, 'created_by' => 5, 'invoice_number' => 'INV-CANCEL', 'payment_status' => 'Cancelled', 'pay_way' => 'Cash', 'order_date' => '2026-10-18 10:00:00', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('order_payments')->insert([
            ['id' => 1, 'order_id' => 1, 'amount' => 100, 'payment_method' => 'Cash', 'payment_date' => '2026-10-18 09:00:00', 'note' => 'Installment', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'order_id' => 2, 'amount' => 90, 'payment_method' => 'Cash', 'payment_date' => '2026-10-18 10:00:00', 'note' => null, 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('other_incomes')->insert([
            ['id' => 1, 'category_id' => 1, 'supplier_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'title' => 'Quarterly supplier bonus', 'income_date' => '2026-10-01', 'received_amount' => 40, 'payment_status' => 'paid', 'reference_no' => null, 'description' => null, 'source_type' => 'consolidated_product_income', 'source_id' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'category_id' => 1, 'supplier_id' => null, 'shop_id' => 1, 'created_by' => 5, 'title' => 'Disabled income', 'income_date' => '2026-10-18', 'received_amount' => 200, 'payment_status' => null, 'reference_no' => null, 'description' => null, 'source_type' => null, 'source_id' => null, 'status' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('other_income_payments')->insert([
            ['id' => 1, 'other_income_id' => 1, 'payment_number' => 'PAY-CPQ-1', 'amount' => 40, 'payment_date' => '2026-10-18', 'payment_method' => 'ABA Pay', 'reference_no' => null, 'note' => 'Linked consolidated receipt', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'other_income_id' => 2, 'payment_number' => 'PAY-DISABLED', 'amount' => 200, 'payment_date' => '2026-10-18', 'payment_method' => 'Cash', 'reference_no' => null, 'note' => null, 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'other_income_id' => 1, 'payment_number' => 'PAY-OLD', 'amount' => 15, 'payment_date' => '2026-10-17', 'payment_method' => 'Cash', 'reference_no' => null, 'note' => null, 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('staff_expenses')->insert([
            ['id' => 1, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Salary', 'amount' => 20, 'expense_date' => '2026-10-18', 'description' => 'October salary', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Deduction', 'amount' => 5, 'expense_date' => '2026-10-18', 'description' => 'Uniform deduction', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'staff_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'type' => 'Other', 'amount' => 100, 'expense_date' => '2026-10-18', 'description' => 'Disabled expense', 'status' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('purchases')->insert(['id' => 1, 'supplier_id' => 1, 'shop_id' => 1, 'created_by' => 5, 'purchase_number' => 'PO-100', 'status' => 1, 'order_status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_payments')->insert([
            ['id' => 1, 'purchase_id' => 1, 'payment_number' => 'PAY-PO-1', 'amount' => 30, 'payment_date' => '2026-10-18', 'payment_method' => 'bank_transfer', 'created_by' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs(new User(['name' => 'Report admin', 'role' => 'super_admin', 'data_access' => 'all', 'language_preference' => 'en']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_cash_movement_report_uses_payment_dates_and_aggregates_all_sources(): void
    {
        $response = $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'ungrouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18',
        ]))->assertOk();

        $response->assertJsonCount(5, 'rows');
        $response->assertJsonPath('summary.transactions_count', 5);
        $response->assertJsonPath('summary.sales_income', 100);
        $response->assertJsonPath('summary.other_income', 40);
        $response->assertJsonPath('summary.total_income', 140);
        $response->assertJsonPath('summary.staff_expense_gross', 20);
        $response->assertJsonPath('summary.staff_deductions', 5);
        $response->assertJsonPath('summary.staff_expenses', 15);
        $response->assertJsonPath('summary.stock_purchase_expenses', 30);
        $response->assertJsonPath('summary.total_expenses', 45);
        $response->assertJsonPath('summary.net_cash_movement', 95);

        $rows = $response->json('rows');
        $sales = collect($rows)->firstWhere('source_key', 'sales');
        $this->assertSame('2026-10-18', $sales['transaction_date']);
        $this->assertSame('INV-100', $sales['reference']);
        $this->assertEquals(100.0, $sales['income_amount']);

        $deduction = collect($rows)->firstWhere('expense_type', 'Deduction');
        $this->assertEquals(-5.0, $deduction['expense_amount']);
        $this->assertEquals(5.0, $deduction['net_amount']);
    }

    public function test_grouping_filters_monthly_period_details_and_export_ignore_page(): void
    {
        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'ungrouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18', 'page' => 99,
        ]))->assertOk()->assertJsonCount(5, 'rows');

        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'daily', 'grouping' => 'grouped', 'from_date' => '2026-10-18', 'to_date' => '2026-10-18',
        ]))->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.net_cash_movement', 95);

        $this->getJson(route('admin-report-income-expense-report', [
            'view_mode' => 'monthly', 'grouping' => 'grouped', 'year' => 2026, 'from_month' => 10, 'to_month' => 10,
            'source' => 'stock_purchase', 'shop_id' => 1, 'payment_method' => 'BANK_TRANSFER', 'page' => 9,
        ]))->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.transactions_count', 1)
            ->assertJsonPath('rows.0.stock_purchase_expenses', 30);

        $this->getJson(route('admin-report-income-expense-details', ['period' => '2026-10-18', 'source' => 'staff_expense']))
            ->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('summary.staff_expenses', 15);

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
            ->assertSee('Close');

        $this->get(route('admin-report-income-expense-monthly', ['grouping' => 'grouped']))
            ->assertOk()
            ->assertSee('Monthly cash movement');
    }

    public function test_ownership_scope_filters_all_source_records_for_own_data_users(): void
    {
        $owner = new User(['name' => 'Own data user', 'role' => 'admin', 'data_access' => 'own', 'language_preference' => 'en']);
        $owner->setAttribute('id', 5);
        $this->actingAs($owner);

        $query = app(IncomeExpenseReportService::class)->query('2026-10-18', '2026-10-18', [
            'source' => 'all', 'shop_id' => '', 'payment_method' => 'all', 'expense_type' => 'all', 'search' => '',
        ]);

        $this->assertSame(5, $query->count());
        DB::table('orders')->where('id', 1)->update(['created_by' => 6]);
        DB::table('other_incomes')->where('id', 1)->update(['created_by' => 6]);
        DB::table('staff_expenses')->whereIn('id', [1, 2])->update(['created_by' => 6]);
        DB::table('purchases')->where('id', 1)->update(['created_by' => 6]);
        $this->assertSame(0, app(IncomeExpenseReportService::class)->query('2026-10-18', '2026-10-18', [
            'source' => 'all', 'shop_id' => '', 'payment_method' => 'all', 'expense_type' => 'all', 'search' => '',
        ])->count());
    }
}
