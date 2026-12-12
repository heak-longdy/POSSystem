<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Report\OtherIncomeReportController;
use App\Models\ConsolidatedProductIncomePayment;
use App\Models\ConsolidatedProductIncomeSettlement;
use App\Models\OtherIncome;
use App\Models\OtherIncomeCategory;
use App\Models\OtherIncomePayment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ConsolidatedProductQuantityPermissionSeeder;
use Database\Seeders\OtherIncomeCategorySeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsolidatedProductIncomePaymentTest extends TestCase
{
    private const BASE_URL = '/admin/report/consolidated-product-quantity';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role')->default('admin');
            $table->string('language_preference')->default('en');
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('users')->insert(['id' => 1, 'name' => 'Super Admin', 'role' => 'super_admin', 'language_preference' => 'en']);

        foreach (['shops', 'categories', 'uoms', 'suppliers'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->integer('ordering')->default(0);
                $t->integer('status')->default(1);
                $t->timestamps();
                $t->softDeletes();
            });
        }
        DB::table('shops')->insert([
            ['id' => 1, 'name' => 'Main Shop', 'status' => 1],
            ['id' => 2, 'name' => 'Branch Shop', 'status' => 1],
        ]);
        DB::table('categories')->insert(['id' => 1, 'name' => 'Beverages', 'status' => 1]);
        DB::table('uoms')->insert(['id' => 1, 'name' => 'Box', 'status' => 1]);
        DB::table('suppliers')->insert([
            ['id' => 1, 'name' => 'Supplier Alpha', 'status' => 1],
            ['id' => 2, 'name' => 'Supplier Beta', 'status' => 1],
        ]);

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->integer('category_id')->nullable();
            $table->integer('uom_id')->nullable();
            $table->string('name');
            $table->double('price')->nullable();
            $table->double('cost')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('products')->insert([
            ['id' => 1, 'code' => 'P001', 'category_id' => 1, 'uom_id' => 1, 'name' => 'Green Tea', 'price' => 15.00, 'cost' => 10.00],
            ['id' => 2, 'code' => 'P002', 'category_id' => 1, 'uom_id' => 1, 'name' => 'Loss Item', 'price' => 5.00, 'cost' => 8.00],
        ]);

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('shop_id');
            $table->integer('created_by');
            $table->string('invoice_number');
            $table->string('payment_status')->nullable();
            $table->dateTime('order_date');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->integer('product_id')->nullable();
            $table->integer('service_id')->nullable();
            $table->string('type')->nullable();
            $table->decimal('qty', 10, 2)->nullable();
            $table->double('price')->nullable();
            $table->decimal('original_price', 15, 2)->nullable();
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->string('pricing_method')->nullable();
            $table->double('product_discount')->nullable();
            $table->string('product_discount_type')->nullable();
            $table->boolean('is_bonus')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        // Product 1: 20 units * (15 - 10) = $100.00 income in Dec 2026
        DB::table('orders')->insert([
            ['id' => 1, 'shop_id' => 1, 'created_by' => 1, 'invoice_number' => 'INV-001', 'payment_status' => 'Paid', 'order_date' => '2026-12-05 09:00:00'],
            ['id' => 2, 'shop_id' => 2, 'created_by' => 1, 'invoice_number' => 'INV-002', 'payment_status' => 'Paid', 'order_date' => '2026-12-08 14:00:00'],
        ]);
        DB::table('order_details')->insert([
            ['order_id' => 1, 'product_id' => 1, 'type' => 'product', 'qty' => 12, 'price' => 15.00],
            ['order_id' => 2, 'product_id' => 1, 'type' => 'product', 'qty' => 8, 'price' => 15.00],
            ['order_id' => 1, 'product_id' => 2, 'type' => 'product', 'qty' => 4, 'price' => 5.00],
        ]);

        foreach ([
            '2026_10_26_000001_create_other_income_categories_table.php',
            '2026_10_26_000002_create_other_incomes_table.php',
            '2026_10_26_000003_create_other_income_payments_table.php',
            '2026_10_26_000004_drop_expected_and_remaining_from_other_incomes_table.php',
            '2026_11_08_000001_drop_income_number_from_other_incomes_table.php',
            '2026_11_08_000002_make_title_nullable_in_other_incomes_table.php',
            '2026_12_11_000001_create_consolidated_product_income_payment_tables.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        (new OtherIncomeCategorySeeder())->run();
        (new ConsolidatedProductQuantityPermissionSeeder())->run();

        $admin = User::find(1);
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paymentPayload(array $overrides = []): array
    {
        return array_merge([
            'product_id'          => 1,
            'supplier_id'         => 1,
            'from_date'           => '2026-12-01',
            'to_date'             => '2026-12-31',
            'payment_mode'        => 'partial',
            'amount'              => 40.00,
            'payment_date'        => '2026-12-11',
            'payment_method'      => 'ABA Pay',
            'reference_no'        => 'ABA-1001',
            'note'                => 'First installment',
            'payment_request_key' => (string) Str::uuid(),
        ], $overrides);
    }

    public function test_supplier_is_required_before_partial_or_full_payment(): void
    {
        foreach (['partial', 'full'] as $mode) {
            $payload = $this->paymentPayload(['supplier_id' => '', 'payment_mode' => $mode]);
            $this->postJson(self::BASE_URL . '/payments', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('supplier_id');
        }

        $this->assertDatabaseCount('consolidated_product_income_payments', 0);
        $this->assertDatabaseCount('other_incomes', 0);
    }

    public function test_full_payment_settles_balance_and_creates_single_other_income_record(): void
    {
        $response = $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'supplier_id'  => 2,
            'payment_mode' => null,
            'amount'       => 100.00,
            'payment_date' => '2026-12-11',
        ]))->assertOk()->assertJsonPath('status', 'success');

        $this->assertEquals(100.00, $response->json('settlement.paid_amount'));
        $this->assertEquals(0.00, $response->json('settlement.remaining_amount'));
        $this->assertSame('paid', $response->json('settlement.payment_status'));

        $payment = ConsolidatedProductIncomePayment::sole();
        $this->assertSame(2, $payment->supplier_id);
        $this->assertNotNull($payment->other_income_id);
        $this->assertNotNull($payment->other_income_payment_id);

        $otherIncome = OtherIncome::sole();
        $this->assertSame(2, $otherIncome->supplier_id);
        $this->assertSame('100.00', $otherIncome->received_amount);
        $this->assertSame('paid', $otherIncome->payment_status);
        $this->assertSame('2026-12-11', $otherIncome->income_date->format('Y-m-d'));
        $this->assertSame(OtherIncome::SOURCE_CONSOLIDATED_PRODUCT_INCOME, $otherIncome->source_type);
        $this->assertSame($payment->id, (int) $otherIncome->source_id);

        $otherIncomePayment = OtherIncomePayment::sole();
        $this->assertSame($otherIncome->id, $otherIncomePayment->other_income_id);
        $this->assertSame('100.00', $otherIncomePayment->amount);

        $report = $this->getJson(self::BASE_URL . '/report?from_date=2026-12-01&to_date=2026-12-31')
            ->assertOk()
            ->json();
        $row = collect($report['rows'])->firstWhere('product_id', 1);
        $this->assertEquals(100.00, $row['total_income_amount']);
        $this->assertEquals(100.00, $row['total_paid_amount']);
        $this->assertEquals(0.00, $row['outstanding_balance']);
        $this->assertSame('paid', $row['payment_status']);
    }

    public function test_sequential_partial_payments_track_history_balances_and_other_income_report(): void
    {
        // First partial payment: $40 on 2026-12-11
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'payment_mode' => 'partial',
            'amount'       => 40.00,
            'payment_date' => '2026-12-11',
            'reference_no' => 'REF-1',
        ]))->assertOk()->assertJsonPath('settlement.payment_status', 'partial');

        $reportAfterFirst = $this->getJson(self::BASE_URL . '/report?from_date=2026-12-01&to_date=2026-12-31&payment_status=partial')
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->json();
        $this->assertEquals(40.00, $reportAfterFirst['rows'][0]['total_paid_amount']);
        $this->assertEquals(60.00, $reportAfterFirst['rows'][0]['outstanding_balance']);
        $this->assertEquals(40.00, $reportAfterFirst['summary']['total_paid_amount']);
        $this->assertEquals(60.00, $reportAfterFirst['summary']['outstanding_balance']);

        // Second partial payment (completing remaining $60) on 2026-12-12
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'payment_mode' => 'full',
            'amount'       => 60.00,
            'payment_date' => '2026-12-12',
            'reference_no' => 'REF-2',
        ]))->assertOk()->assertJsonPath('settlement.payment_status', 'paid');

        $this->assertDatabaseCount('consolidated_product_income_payments', 2);
        $this->assertDatabaseCount('other_incomes', 2);
        $this->assertDatabaseCount('other_income_payments', 2);

        $history = $this->getJson(self::BASE_URL . '/payments?product_id=1&from_date=2026-12-01&to_date=2026-12-31')
            ->assertOk()
            ->assertJsonCount(2, 'payments')
            ->json();
        $this->assertEquals(100.00, $history['settlement']['total_paid_amount']);
        $this->assertEquals(0.00, $history['settlement']['outstanding_balance']);
        $this->assertSame('paid', $history['settlement']['payment_status']);

        // Other Income Report reflects $40 on Dec 11 and $60 on Dec 12
        $oiReport = app(OtherIncomeReportController::class)->report(Request::create('/admin/report/other-income/report', 'GET', [
            'view_mode' => 'daily',
            'grouping'  => 'ungrouped',
            'from_date' => '2026-12-01',
            'to_date'   => '2026-12-31',
        ]))->getData(true);
        $this->assertEquals(100.00, $oiReport['summary']['total_amount']);
        $this->assertCount(2, $oiReport['rows']);
    }

    public function test_overpayment_and_zero_or_negative_income_are_rejected(): void
    {
        // Attempt overpayment on Product 1 ($100 max)
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'amount' => 100.01,
        ]))->assertUnprocessable()->assertJsonValidationErrors('amount');

        // Attempt payment on Product 2 (negative margin: (5 - 8) * 4 = -12)
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'product_id' => 2,
            'amount'     => 1.00,
        ]))->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('consolidated_product_income_payments', 0);
        $this->assertDatabaseCount('other_incomes', 0);
    }

    public function test_idempotent_retry_prevents_duplicate_payment_and_conflict_rejects_tampered_payload(): void
    {
        $requestKey = (string) Str::uuid();
        $payload = $this->paymentPayload([
            'amount'              => 35.00,
            'payment_request_key' => $requestKey,
        ]);

        $first = $this->postJson(self::BASE_URL . '/payments', $payload)
            ->assertOk()
            ->assertJsonPath('idempotent', false);

        // Exact retry with same key & payload returns existing payment without duplicating
        $second = $this->postJson(self::BASE_URL . '/payments', $payload)
            ->assertOk()
            ->assertJsonPath('idempotent', true);

        $this->assertSame($first->json('payment.id'), $second->json('payment.id'));
        $this->assertDatabaseCount('consolidated_product_income_payments', 1);
        $this->assertDatabaseCount('other_incomes', 1);

        // Same key with different amount returns 409 Conflict
        $this->postJson(self::BASE_URL . '/payments', array_merge($payload, ['amount' => 50.00]))
            ->assertStatus(409);

        $this->assertDatabaseCount('consolidated_product_income_payments', 1);
        $this->assertDatabaseCount('other_incomes', 1);
    }

    public function test_overlapping_period_is_blocked_to_prevent_double_payment(): void
    {
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'from_date' => '2026-12-01',
            'to_date'   => '2026-12-31',
            'amount'    => 25.00,
        ]))->assertOk();

        // Attempt to pay under an overlapping sub-range
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'from_date' => '2026-12-05',
            'to_date'   => '2026-12-20',
            'amount'    => 25.00,
        ]))->assertUnprocessable()->assertJsonValidationErrors('period');

        // Also blocked if filtering a specific shop when All Shops (0) already has active payments
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'shop_id'   => 1,
            'from_date' => '2026-12-01',
            'to_date'   => '2026-12-31',
            'amount'    => 10.00,
        ]))->assertUnprocessable()->assertJsonValidationErrors('period');
    }

    public function test_void_payment_reverses_other_income_and_restores_balance(): void
    {
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'amount'       => 100.00,
            'payment_mode' => 'full',
        ]))->assertOk();

        $payment = ConsolidatedProductIncomePayment::sole();
        $otherIncomeId = $payment->other_income_id;

        $this->deleteJson(self::BASE_URL . '/payments/' . $payment->id)
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('settlement.payment_status', 'unpaid');

        $this->assertSoftDeleted('consolidated_product_income_payments', ['id' => $payment->id]);
        $this->assertSoftDeleted('other_incomes', ['id' => $otherIncomeId]);
        $this->assertSoftDeleted('other_income_payments', ['other_income_id' => $otherIncomeId]);

        $settlement = ConsolidatedProductIncomeSettlement::sole();
        $this->assertSame('0.00', $settlement->paid_amount);
        $this->assertSame('100.00', $settlement->remaining_amount);
        $this->assertSame('unpaid', $settlement->payment_status);
    }

    public function test_system_linked_other_income_cannot_be_modified_or_deleted_directly(): void
    {
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'amount' => 45.00,
        ]))->assertOk();

        $otherIncome = OtherIncome::sole();
        $otherPayment = OtherIncomePayment::sole();

        $this->postJson(route('admin-other-income-save', $otherIncome->id), [
            'category_id'     => $otherIncome->category_id,
            'supplier_id'     => $otherIncome->supplier_id,
            'income_date'     => '2026-12-11',
            'received_amount' => 999.00,
            'status'          => 1,
        ])->assertUnprocessable();

        $this->postJson(route('admin-other-income-store-payment', $otherIncome->id), [
            'amount'         => 10.00,
            'payment_date'   => '2026-12-11',
            'payment_method' => 'Cash',
        ])->assertUnprocessable();

        $this->deleteJson(route('admin-other-income-delete-payment', $otherPayment->id))
            ->assertUnprocessable();

        $this->assertSame('45.00', $otherIncome->fresh()->received_amount);
    }

    public function test_new_order_after_full_payment_reverts_status_to_partial_with_new_balance(): void
    {
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload([
            'amount'       => 100.00,
            'payment_mode' => 'full',
        ]))->assertOk()->assertJsonPath('settlement.payment_status', 'paid');

        // Add Order 3 with 5 units of Product 1 => +$25.00 income
        DB::table('orders')->insert([
            'id'             => 3,
            'shop_id'        => 1,
            'created_by'     => 1,
            'invoice_number' => 'INV-003',
            'payment_status' => 'Paid',
            'order_date'     => '2026-12-15 10:00:00',
        ]);
        DB::table('order_details')->insert([
            'order_id'   => 3,
            'product_id' => 1,
            'type'       => 'product',
            'qty'        => 5,
            'price'      => 15.00,
        ]);

        $report = $this->getJson(self::BASE_URL . '/report?from_date=2026-12-01&to_date=2026-12-31')
            ->assertOk()
            ->json();
        $row = collect($report['rows'])->firstWhere('product_id', 1);
        $this->assertEquals(125.00, $row['total_income_amount']);
        $this->assertEquals(100.00, $row['total_paid_amount']);
        $this->assertEquals(25.00, $row['outstanding_balance']);
        $this->assertSame('partial', $row['payment_status']);
    }

    public function test_payment_permission_enforcement(): void
    {
        $staff = User::create(['name' => 'Viewer', 'role' => 'staff', 'language_preference' => 'en']);
        $permissions = DB::table('permissions')->pluck('id', 'name');
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permissions['report-consolidated-product-quantity-view'],
            'model_id'      => $staff->id,
            'model_type'    => User::class,
        ]);
        $this->actingAs($staff);

        // View & payment history allowed
        $this->getJson(self::BASE_URL . '/payments?product_id=1&from_date=2026-12-01&to_date=2026-12-31')->assertOk();

        // Recording payment forbidden without report-consolidated-product-quantity-payment
        $this->postJson(self::BASE_URL . '/payments', $this->paymentPayload())->assertForbidden();
    }
}
