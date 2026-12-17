<?php

namespace Tests\Feature;

use App\Models\ModulePermission;
use App\Models\Permission;
use App\Models\User;
use App\Support\PermissionModuleSelection;
use Carbon\Carbon;
use Database\Seeders\StockOnHandReportPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockOnHandReportTest extends TestCase
{
    private const BASE_URL = '/admin/report/stock-on-hand';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 12:00:00');

        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        if (!Schema::hasTable('module_permissions')) {
            Schema::create('module_permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->integer('parent_id')->nullable();
                $table->string('parent_name')->nullable();
                $table->integer('sort_no')->default(0);
                $table->timestamps();
            });
        }

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->integer('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('uoms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('category_id')->nullable();
            $table->integer('uom_id')->nullable();
            $table->double('cost')->nullable();
            $table->double('price')->nullable();
            $table->string('image')->nullable();
            $table->integer('status')->default(1);
            $table->double('commission')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->integer('shop_id');
            $table->integer('product_id');
            $table->double('price')->nullable();
            $table->integer('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('stock_on_hands', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->integer('shop_id');
            $table->decimal('current_stock', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->integer('status')->default(1);
            $table->integer('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('stock_histories', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->integer('shop_id');
            $table->integer('to_id')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->decimal('current_stock', 10, 2)->default(0);
            $table->decimal('stock_in', 10, 2)->default(0);
            $table->decimal('stock_out', 10, 2)->default(0);
            $table->string('status')->nullable();
            $table->string('type')->nullable();
            $table->string('transfer_type')->nullable();
            $table->integer('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->integer('status')->default(1);
            $table->string('image')->nullable();
            $table->string('language_preference')->default('en');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('barbers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        (new StockOnHandReportPermissionSeeder())->run();

        DB::table('shops')->insert([
            ['id' => 1, 'name' => 'Branch A'],
            ['id' => 2, 'name' => 'Branch B'],
        ]);

        DB::table('categories')->insert([
            ['id' => 1, 'name' => 'Drinks'],
            ['id' => 2, 'name' => 'Hair Care'],
        ]);

        DB::table('uoms')->insert([
            ['id' => 1, 'name' => 'Bottle'],
            ['id' => 2, 'name' => 'Box'],
        ]);

        DB::table('products')->insert([
            ['id' => 1, 'code' => 'P-001', 'name' => 'Green Tea ទឹកតែ', 'category_id' => 1, 'uom_id' => 1, 'cost' => 5.00, 'price' => 12.00],
            ['id' => 2, 'code' => 'P-002', 'name' => 'Hair Wax', 'category_id' => 2, 'uom_id' => 2, 'cost' => 8.00, 'price' => 18.00],
            ['id' => 3, 'code' => 'P-003', 'name' => 'Shampoo', 'category_id' => 2, 'uom_id' => 1, 'cost' => 4.00, 'price' => 10.00],
        ]);

        // Branch B override for Product 1 ($15.00 instead of $12.00) + soft-deleted old override ($99.00)
        DB::table('shop_products')->insert([
            ['id' => 1, 'shop_id' => 2, 'product_id' => 1, 'price' => 99.00, 'deleted_at' => '2026-11-01 00:00:00'],
            ['id' => 2, 'shop_id' => 2, 'product_id' => 1, 'price' => 15.00, 'deleted_at' => null],
        ]);

        DB::table('stock_on_hands')->insert([
            ['id' => 1, 'product_id' => 1, 'shop_id' => 1, 'current_stock' => 20.00, 'updated_at' => '2026-11-29 10:00:00'], // In stock
            ['id' => 2, 'product_id' => 1, 'shop_id' => 2, 'current_stock' => 5.50, 'updated_at' => '2026-11-30 09:00:00'],  // Low stock
            ['id' => 3, 'product_id' => 2, 'shop_id' => 1, 'current_stock' => 0.00, 'updated_at' => '2026-11-28 08:00:00'],  // Out of stock
            ['id' => 4, 'product_id' => 3, 'shop_id' => 1, 'current_stock' => -2.00, 'updated_at' => '2026-11-27 08:00:00'], // Negative stock
        ]);

        $admin = User::create([
            'id' => 1,
            'name' => 'Super Admin',
            'username' => 'superadmin',
            'email' => 'admin@example.com',
            'role' => 'super_admin',
            'language_preference' => 'en',
        ]);

        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_routes_enforce_authentication_and_view_permission(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get(self::BASE_URL)->assertRedirect();
        $this->getJson(self::BASE_URL . '/report')->assertRedirect();

        $staff = User::create([
            'id' => 2,
            'name' => 'Staff User',
            'username' => 'staff',
            'email' => 'staff@example.com',
            'role' => 'staff',
            'language_preference' => 'en',
        ]);
        $this->actingAs($staff);

        $this->get(self::BASE_URL)->assertForbidden();
        $this->getJson(self::BASE_URL . '/report')->assertForbidden();

        $staff->givePermissionTo('report-stock-on-hand-view');

        $this->get(self::BASE_URL)
            ->assertOk()
            ->assertDontSee('@click="excel()"', false);
        $this->getJson(self::BASE_URL . '/report')->assertForbidden();

        $staff->givePermissionTo('report-stock-on-hand-excel');

        $this->get(self::BASE_URL)
            ->assertOk()
            ->assertSee('@click="excel()"', false)
            ->assertSee('<th scope="col" class="text-center">Stock Status</th>', false)
            ->assertDontSee('<th scope="col" class="text-center d-print-none">Actions</th>', false);
        $this->getJson(self::BASE_URL . '/report')->assertOk();
    }

    public function test_stock_on_hand_report_is_registered_in_user_permission_catalog_and_ui(): void
    {
        $module = ModulePermission::where('name', 'Stock On Hand Report')->first();
        $this->assertNotNull($module);
        $this->assertSame('Report Management', $module->parent_name);

        $permNames = Permission::where('module_id', $module->id)->pluck('name')->sort()->values()->all();
        $this->assertSame(['report-stock-on-hand-excel', 'report-stock-on-hand-view'], $permNames);

        $modules = ModulePermission::with(['permission' => fn ($q) => $q->where('guard_name', 'web')->orderBy('id')])->get();
        $tree = PermissionModuleSelection::treeFromMenu($modules);
        $flattened = PermissionModuleSelection::flatten($tree);
        $this->assertTrue($flattened->contains('id', $module->id));

        $staff = User::create([
            'id' => 2,
            'name' => 'Staff User',
            'username' => 'staff',
            'email' => 'staff@example.com',
            'role' => 'staff',
            'language_preference' => 'en',
        ]);

        $this->get('/admin/user/permission/' . $staff->id)
            ->assertOk()
            ->assertSee('Stock On Hand Report')
            ->assertSee('report-stock-on-hand-view')
            ->assertSee('report-stock-on-hand-excel');

        $this->post('/admin/user/save-permission/' . $staff->id, [
            '_permissions_form' => '1',
            'permission' => ['report-stock-on-hand-view', 'report-stock-on-hand-excel'],
        ])->assertRedirect('/admin/user/list/1');

        $staff->refresh();
        $this->assertTrue($staff->hasPermissionTo('report-stock-on-hand-view'));
        $this->assertTrue($staff->hasPermissionTo('report-stock-on-hand-excel'));
    }

    public function test_by_shop_valuation_uses_shop_price_overrides_and_calculates_summary(): void
    {
        $response = $this->getJson(self::BASE_URL . '/report?grouping=by_shop')->assertOk();

        // Product 1 Branch A: 20 * $5 cost = $100 cost, 20 * $12 price = $240 amount
        // Product 1 Branch B: 5.5 * $5 cost = $27.50 cost, 5.5 * $15 override = $82.50 amount
        // Product 2 Branch A: 0 * $8 cost = $0, 0 * $18 = $0
        // Product 3 Branch A: -2 * $4 cost = -$8, -2 * $10 = -$20
        // Totals: stock = 23.5, cost = 119.50, amount = 302.50, margin = 183.00
        $response->assertJsonPath('grouping', 'by_shop')
            ->assertJsonCount(4, 'rows')
            ->assertJsonPath('summary.product_count', 3)
            ->assertJsonPath('summary.shop_count', 2)
            ->assertJsonPath('summary.total_stock', 23.5)
            ->assertJsonPath('summary.total_cost', 119.5)
            ->assertJsonPath('summary.total_amount', 302.5)
            ->assertJsonPath('summary.estimated_margin', 183)
            ->assertJsonPath('summary.low_stock_count', 1)
            ->assertJsonPath('summary.out_of_stock_count', 2);

        $rows = collect($response->json('rows'));
        $branchB = $rows->first(fn ($r) => $r['product_id'] === 1 && $r['shop_id'] === 2);
        $this->assertNotNull($branchB);
        $this->assertEquals(15.0, $branchB['unit_price']);
        $this->assertEquals(82.5, $branchB['total_amount']);
        $this->assertEquals('5.5', $branchB['formatted_current_stock']);
        $this->assertEquals('low_stock', $branchB['stock_status']);
    }

    public function test_by_product_grouping_aggregates_per_shop_prices_and_stock_status_filters(): void
    {
        $response = $this->getJson(self::BASE_URL . '/report?grouping=by_product')->assertOk();

        $response->assertJsonPath('grouping', 'by_product')
            ->assertJsonCount(3, 'rows')
            ->assertJsonPath('summary.product_count', 3)
            ->assertJsonPath('summary.shop_count', 2)
            ->assertJsonPath('summary.total_stock', 23.5)
            ->assertJsonPath('summary.total_cost', 119.5)
            ->assertJsonPath('summary.total_amount', 302.5);

        $product1 = collect($response->json('rows'))->firstWhere('product_id', 1);
        $this->assertNotNull($product1);
        $this->assertEquals(2, $product1['shop_count']);
        $this->assertEquals(25.5, $product1['current_stock']);
        $this->assertEquals(127.5, $product1['total_cost']);
        $this->assertEquals(322.5, $product1['total_amount']); // 240 + 82.50

        // Filter by stock_status=out_of_stock in consolidated mode (matches Product 2 & Product 3)
        $this->getJson(self::BASE_URL . '/report?grouping=by_product&stock_status=out_of_stock')
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('summary.product_count', 2)
            ->assertJsonPath('summary.shop_count', 1)
            ->assertJsonPath('summary.total_stock', -2);
    }

    public function test_filters_and_unpaginated_export_consistency(): void
    {
        $this->getJson(self::BASE_URL . '/report?shop_id=2')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson(self::BASE_URL . '/report?category_id=2')->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson(self::BASE_URL . '/report?product_id=1')->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson(self::BASE_URL . '/report?stock_status=negative')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson(self::BASE_URL . '/report?search=' . urlencode('ទឹកតែ'))->assertOk()->assertJsonCount(2, 'rows');

        // Insert 55 extra rows to verify index() paginates at 50 while report() ignores page and exports all rows.
        for ($i = 10; $i < 65; $i++) {
            DB::table('products')->insert([
                'id' => $i,
                'code' => 'BULK-' . $i,
                'name' => 'Bulk Product ' . $i,
                'category_id' => 1,
                'uom_id' => 1,
                'cost' => 1.00,
                'price' => 2.00,
            ]);
            DB::table('stock_on_hands')->insert([
                'id' => $i,
                'product_id' => $i,
                'shop_id' => 1,
                'current_stock' => 12,
            ]);
        }

        $indexView = $this->get(self::BASE_URL . '?grouping=by_shop&page=2')->assertOk();
        $this->assertCount(9, $indexView->viewData('rows')->items()); // 59 total - 50 on page 1 = 9 on page 2

        $this->getJson(self::BASE_URL . '/report?grouping=by_shop&page=2')
            ->assertOk()
            ->assertJsonCount(59, 'rows');
    }
}
