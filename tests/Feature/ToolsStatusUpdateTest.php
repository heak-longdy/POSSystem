<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\OtherIncome;
use App\Models\OtherIncomeCategory;
use App\Models\Position;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\Supplier;
use App\Models\UOM;
use App\Models\User;
use App\Services\Tools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ToolsStatusUpdateTest extends TestCase
{
    private User $superAdmin;
    private User $ownerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        require_once database_path('migrations/2014_10_12_000000_create_users_table.php');
        (new \CreateUsersTable())->up();
        require_once database_path('migrations/2026_07_10_000000_add_language_preference_to_users_table.php');
        (new \AddLanguagePreferenceToUsersTable())->up();
        require_once database_path('migrations/2026_10_25_000001_add_data_access_to_users_table.php');
        (new \AddDataAccessToUsersTable())->up();

        $migrations = [
            '2026_08_03_000002_add_soft_deletes_to_users_table.php',
            '2026_09_04_000000_add_image_to_users_table.php',
            '2026_07_05_000100_create_shops_table.php',
            '2026_07_05_000400_create_shop_products_table.php',
            '2026_07_12_000002_add_soft_deletes_to_shop_products_table.php',
            '2026_07_05_001500_create_categories_table.php',
            '2026_07_05_001600_create_uoms_table.php',
            '2026_07_05_000500_create_products_table.php',
            '2026_07_12_000000_add_cost_to_products_table.php',
            '2026_10_18_000000_add_code_to_products_table.php',
            '2026_07_05_002000_create_suppliers_table.php',
            '2026_08_02_000001_create_positions_table.php',
            '2026_08_02_000002_create_staffs_table.php',
            '2025_05_18_191733_create_customers_table.php',
            '2026_10_28_000003_add_payment_restriction_to_customers_table.php',
            '2026_10_29_000001_add_code_to_customers_table.php',
            '2026_11_18_000001_add_image_1_and_image_2_to_customers_table.php',
            '2026_11_20_000001_add_location_to_customers_table.php',
            '2026_08_03_000001_create_staff_expenses_table.php',
            '2026_08_03_000003_add_status_to_staff_expenses_table.php',
            '2026_10_26_000001_create_other_income_categories_table.php',
            '2026_10_26_000002_create_other_incomes_table.php',
            '2026_10_26_000004_drop_expected_and_remaining_from_other_incomes_table.php',
            '2026_11_08_000001_drop_income_number_from_other_incomes_table.php',
            '2026_11_08_000002_make_title_nullable_in_other_incomes_table.php',
            '2026_12_17_000005_add_user_column_to_module_tables.php',
        ];

        foreach ($migrations as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin-status@example.test',
            'role' => 'super_admin',
            'data_access' => 'all',
            'language_preference' => 'en',
            'status' => 1,
        ]);

        $this->ownerUser = User::create([
            'name' => 'Owner User',
            'email' => 'owner-status@example.test',
            'role' => 'staff',
            'data_access' => 'own',
            'language_preference' => 'en',
            'status' => 1,
        ]);
    }

    public function test_migration_adds_and_rolls_back_user_column_on_module_tables(): void
    {
        $tables = [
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

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'user'), "Expected column 'user' on {$table}");
        }

        $migration = require database_path('migrations/2026_12_17_000005_add_user_column_to_module_tables.php');
        $migration->down();

        foreach ($tables as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'user'), "Expected column 'user' dropped from {$table}");
        }

        $migration->up();

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'user'), "Expected column 'user' restored on {$table}");
        }
    }

    public function test_disable_and_enable_status_routes_succeed_and_record_user_across_all_module_tables(): void
    {
        $category = Category::create(['name' => 'Beverages', 'status' => 1]);
        $uom = UOM::create(['name' => 'Box', 'status' => 1]);
        $product = Product::create([
            'name' => 'Iced Coffee',
            'category_id' => $category->id,
            'uom_id' => $uom->id,
            'price' => 2.5,
            'status' => 1,
        ]);
        $shop = Shop::create([
            'name' => 'Main Branch',
            'phone' => '012345678',
            'status' => 1,
        ]);
        $supplier = Supplier::create([
            'name' => 'Phnom Penh Supply',
            'status' => 1,
        ]);
        $targetUser = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier-target@example.test',
            'role' => 'cashier',
            'status' => 1,
        ]);
        $position = Position::create(['title' => 'Barista', 'status' => 1]);
        $staff = Staff::create([
            'name' => 'Sokha',
            'position_id' => $position->id,
            'status' => 1,
        ]);
        $staffExpense = StaffExpense::create([
            'staff_id' => $staff->id,
            'shop_id' => $shop->id,
            'type' => 'Salary',
            'amount' => 250,
            'expense_date' => '2026-12-17',
            'created_by' => $this->ownerUser->id,
            'status' => 1,
        ]);
        $incomeCategory = OtherIncomeCategory::create([
            'name' => 'Rebate',
            'code' => 'REBATE_TEST',
            'status' => 1,
        ]);
        $otherIncome = OtherIncome::create([
            'category_id' => $incomeCategory->id,
            'supplier_id' => $supplier->id,
            'shop_id' => $shop->id,
            'title' => 'Monthly Rebate',
            'income_date' => '2026-12-17',
            'received_amount' => 100,
            'payment_status' => 'paid',
            'created_by' => $this->ownerUser->id,
            'status' => 1,
        ]);

        $this->actingAs($this->superAdmin);

        $targets = [
            ['route' => 'admin-product-status', 'table' => 'products', 'model' => Product::class, 'id' => $product->id],
            ['route' => 'admin-shop-status', 'table' => 'shops', 'model' => Shop::class, 'id' => $shop->id],
            ['route' => 'admin-category-status', 'table' => 'categories', 'model' => Category::class, 'id' => $category->id],
            ['route' => 'admin-uom-status', 'table' => 'uoms', 'model' => UOM::class, 'id' => $uom->id],
            ['route' => 'admin-supplier-status', 'table' => 'suppliers', 'model' => Supplier::class, 'id' => $supplier->id],
            ['route' => 'admin-user-status', 'table' => 'users', 'model' => User::class, 'id' => $targetUser->id],
            ['route' => 'admin-staff-expense-status', 'table' => 'staff_expenses', 'model' => StaffExpense::class, 'id' => $staffExpense->id],
            ['route' => 'admin-other-income-category-status', 'table' => 'other_income_categories', 'model' => OtherIncomeCategory::class, 'id' => $incomeCategory->id],
            ['route' => 'admin-other-income-status', 'table' => 'other_incomes', 'model' => OtherIncome::class, 'id' => $otherIncome->id],
            ['route' => 'admin-position-status', 'table' => 'positions', 'model' => Position::class, 'id' => $position->id],
            ['route' => 'admin-staff-status', 'table' => 'staffs', 'model' => Staff::class, 'id' => $staff->id],
        ];

        foreach ($targets as $target) {
            $disableResponse = $this->postJson(route($target['route'], ['id' => $target['id'], 'status' => 2]))
                ->assertStatus(200)
                ->assertJson(['message' => 'success', 'status' => 200]);
            $this->assertNotEmpty($disableResponse->json('successMessage'));
            $this->assertSame($disableResponse->json('successMessage'), session('success'));

            $this->assertDatabaseHas($target['table'], [
                'id' => $target['id'],
                'status' => 2,
                'user' => $this->superAdmin->id,
            ]);

            $enableResponse = $this->postJson(route($target['route'], ['id' => $target['id'], 'status' => 1]))
                ->assertStatus(200)
                ->assertJson(['message' => 'success', 'status' => 200]);
            $this->assertNotEmpty($enableResponse->json('successMessage'));
            $this->assertSame($enableResponse->json('successMessage'), session('success'));

            $this->assertDatabaseHas($target['table'], [
                'id' => $target['id'],
                'status' => 1,
                'user' => $this->superAdmin->id,
            ]);
        }

        // Disable/enable keeps created_by intact on tables that also track creator separately.
        $this->assertSame($this->ownerUser->id, (int) $staffExpense->fresh()->created_by);
        $this->assertSame($this->ownerUser->id, (int) $otherIncome->fresh()->created_by);
    }

    public function test_status_delete_restore_and_destroy_return_localized_flash_and_json_success_message(): void
    {
        $category = Category::create(['name' => 'Tea Leaves', 'status' => 1]);
        $shop = Shop::create(['name' => 'Flash Shop', 'phone' => '012999888', 'status' => 1]);

        $this->actingAs($this->superAdmin);

        // English disable / enable flash messages
        $this->postJson(route('admin-category-status', ['id' => $category->id, 'status' => 2]))
            ->assertOk()
            ->assertJson(['successMessage' => 'Disabled successfully!']);
        $this->assertSame('Disabled successfully!', session('success'));

        $this->postJson(route('admin-category-status', ['id' => $category->id, 'status' => 1]))
            ->assertOk()
            ->assertJson(['successMessage' => 'Enabled successfully!']);
        $this->assertSame('Enabled successfully!', session('success'));

        // Khmer locale disable / enable + delete / restore / destroy flash messages
        $this->superAdmin->update(['language_preference' => 'km']);
        $this->withSession(['locale' => 'km']);

        $this->postJson(route('admin-shop-status', ['id' => $shop->id, 'status' => 2]))
            ->assertOk()
            ->assertJson(['successMessage' => __('global.message.disable_success', [], 'km')]);

        $this->postJson(route('admin-shop-delete', $shop->id))
            ->assertOk()
            ->assertJson(['successMessage' => __('global.message.delete_success', [], 'km')]);

        $this->postJson(route('admin-shop-restore', $shop->id))
            ->assertOk()
            ->assertJson(['successMessage' => __('global.message.restore_success', [], 'km')]);

        $this->postJson(route('admin-shop-destroy', $shop->id))
            ->assertOk()
            ->assertJson(['successMessage' => __('global.message.delete_success', [], 'km')]);

        // Verify shared iziToast and verify dialog components render cleanly with standard setup.
        $iziToastHtml = view('admin::components.iziToast')->render();
        $this->assertStringContainsString('var property =', $iziToastHtml);
        $this->assertStringContainsString("position: 'topCenter'", $iziToastHtml);
        $this->assertStringContainsString('timeout: 2500', $iziToastHtml);

        $verifyHtml = view('admin::components.verify')->render();
        $this->assertStringContainsString('...(window.property || {})', $verifyHtml);
        $this->assertStringContainsString('res.data?.successMessage', $verifyHtml);
    }

    public function test_customer_status_route_succeeds_and_preserves_customer_owner(): void
    {
        $customer = Customer::create([
            'name' => 'Customer A',
            'phone' => '099888777',
            'user' => (string) $this->ownerUser->id,
            'status' => 1,
        ]);

        $this->actingAs($this->superAdmin);

        $this->postJson(route('admin-customer-status', ['id' => $customer->id, 'status' => 2]))
            ->assertStatus(200)
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSame(2, (int) $customer->fresh()->status);
        $this->assertSame((string) $this->ownerUser->id, (string) $customer->fresh()->user);

        $this->postJson(route('admin-customer-status', ['id' => $customer->id, 'status' => 1]))
            ->assertStatus(200)
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSame(1, (int) $customer->fresh()->status);
        $this->assertSame((string) $this->ownerUser->id, (string) $customer->fresh()->user);
    }

    public function test_tools_on_save_succeeds_across_modules(): void
    {
        $tools = app(Tools::class);
        $this->actingAs($this->superAdmin);

        $tools->onSave(Category::class, new Request(['name' => 'Snacks', 'status' => 1]), '', 'category');
        $this->assertDatabaseHas('categories', ['name' => 'Snacks', 'status' => 1]);

        $tools->onSave(UOM::class, new Request(['name' => 'Pack', 'status' => 1]), '', 'uom');
        $this->assertDatabaseHas('uoms', ['name' => 'Pack', 'status' => 1]);

        $tools->onSave(Product::class, new Request(['name' => 'Tea', 'price' => 1.5, 'status' => 1]), '', 'product');
        $this->assertDatabaseHas('products', ['name' => 'Tea', 'status' => 1]);

        $tools->onSave(Shop::class, new Request(['name' => 'Branch 2', 'phone' => '099111222', 'status' => 1]), '', 'shop');
        $this->assertDatabaseHas('shops', ['name' => 'Branch 2', 'phone' => '099111222', 'status' => 1]);

        $tools->onSave(Supplier::class, new Request(['name' => 'Kampu Supply', 'status' => 1]), '', 'supplier');
        $this->assertDatabaseHas('suppliers', ['name' => 'Kampu Supply', 'status' => 1]);

        $tools->onSave(OtherIncomeCategory::class, new Request(['name' => 'Promo', 'code' => 'PROMO', 'status' => 1]), '', 'other-income-category');
        $this->assertDatabaseHas('other_income_categories', ['code' => 'PROMO', 'status' => 1]);

        $tools->onSave(Position::class, new Request(['title' => 'Supervisor', 'status' => 1]), '', 'position');
        $this->assertDatabaseHas('positions', ['title' => 'Supervisor', 'user' => $this->superAdmin->id]);

        $staff = Staff::create(['name' => 'Vanna', 'status' => 1]);
        $tools->onSave(StaffExpense::class, new Request([
            'staff_id' => $staff->id,
            'type' => 'Bonus',
            'amount' => 50,
            'expense_date' => '2026-12-17',
            'status' => 1,
        ]), '', 'staff-expense');
        $this->assertDatabaseHas('staff_expenses', [
            'staff_id' => $staff->id,
            'type' => 'Bonus',
            'created_by' => $this->superAdmin->id,
        ]);
    }
}
