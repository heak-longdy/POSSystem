<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Inventory\StockInController;
use App\Models\ModulePermission;
use App\Models\Purchase;
use App\Models\User;
use App\Support\AdminPermissions;
use App\Support\PermissionModuleSelection;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockInPermissionTest extends TestCase
{
    private User $manager;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->string('language_preference')->default('en');
            $table->string('data_access')->default('all');
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        (new PermissionSeeder())->run();

        $this->manager = User::create([
            'name' => 'Manager',
            'email' => 'manager@example.test',
            'role' => 'admin',
        ]);
        $this->manager->givePermissionTo(['user-view', 'user-update']);

        $this->staff = User::create([
            'name' => 'Staff',
            'email' => 'staff@example.test',
            'role' => 'staff',
        ]);
    }

    public function test_stock_in_extra_permissions_can_be_configured_on_user_permission_page(): void
    {
        $this->partialMock(StockInController::class, function ($mock) {
            foreach (['fullReceive', 'recordPayment', 'updatePaymentStatus', 'deletePayment'] as $method) {
                $mock->shouldReceive($method)->andReturn(response('Allowed'));
            }
        });

        $expectedPermissions = [
            'stock-in-view',
            'stock-in-create',
            'stock-in-update',
            'stock-in-delete',
            'stock-in-full-receive',
            'stock-in-add-payment',
            'stock-in-paid',
        ];

        $response = $this->actingAs($this->manager)
            ->get(route('admin-user-permission', $this->staff->id))
            ->assertOk()
            ->assertSee('Stock In');

        $modules = PermissionModuleSelection::flatten($response['permissionMenu']);
        $module = $modules->firstWhere('name', 'Stock In');
        $this->assertNotNull($module);
        $this->assertEqualsCanonicalizing($expectedPermissions, $module->permission->pluck('name')->all());

        foreach ($expectedPermissions as $perm) {
            $response->assertSee('value="' . $perm . '"', false);
        }

        // Having only stock-in-view + stock-in-create must NOT grant receive, payment, paid, or void payment.
        $this->actingAs($this->manager)->postJson(route('admin-user-save-permission', $this->staff->id), [
            'permission' => ['stock-in-view', 'stock-in-create'],
        ])->assertOk();

        $this->actingAs($this->staff->fresh());
        $this->postJson(route('admin-stock-in-full-receive', 1))->assertForbidden();
        $this->postJson(route('admin-stock-in-payment', 1))->assertForbidden();
        $this->postJson(route('admin-stock-in-update-payment-status', 1))->assertForbidden();
        $this->postJson(route('admin-stock-in-payment-delete', 1))->assertForbidden();

        // Grant only Add Payment through the User Permission page.
        $this->actingAs($this->manager)->postJson(route('admin-user-save-permission', $this->staff->id), [
            'permission' => ['stock-in-view', 'stock-in-add-payment'],
        ])->assertOk();

        $this->actingAs($this->staff->fresh());
        $this->postJson(route('admin-stock-in-payment', 1))->assertOk();
        $this->postJson(route('admin-stock-in-full-receive', 1))->assertForbidden();
        $this->postJson(route('admin-stock-in-update-payment-status', 1))->assertForbidden();
        $this->postJson(route('admin-stock-in-payment-delete', 1))->assertForbidden();

        // Grant Fully Received, Payment Status (Paid), and Delete via User Permission page.
        $this->actingAs($this->manager)->postJson(route('admin-user-save-permission', $this->staff->id), [
            'permission' => ['stock-in-view', 'stock-in-full-receive', 'stock-in-paid', 'stock-in-delete'],
        ])->assertOk();

        $this->actingAs($this->staff->fresh());
        $this->postJson(route('admin-stock-in-full-receive', 1))->assertOk();
        $this->postJson(route('admin-stock-in-update-payment-status', 1))->assertOk();
        $this->postJson(route('admin-stock-in-payment-delete', 1))->assertOk();
        $this->postJson(route('admin-stock-in-payment', 1))->assertForbidden();
    }

    public function test_stock_in_permissions_are_translated_in_english_and_khmer(): void
    {
        $this->assertSame('Fully Received', __('permission.permission.stock-in-full-receive', [], 'en'));
        $this->assertSame('Add Payment', __('permission.permission.stock-in-add-payment', [], 'en'));
        $this->assertSame('Payment Status (Paid)', __('permission.permission.stock-in-paid', [], 'en'));

        $this->manager->update(['language_preference' => 'km']);
        $response = $this->actingAs($this->manager)
            ->get(route('admin-user-permission', $this->staff->id))
            ->assertOk();

        $moduleId = ModulePermission::where('name', 'Stock In')->value('id');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>' . $response->getContent());
        $xpath = new \DOMXPath($document);
        $card = $xpath->query('//div[contains(@class,"permissionItem") and @data-module-id="' . $moduleId . '"]')->item(0);

        $this->assertNotNull($card);
        $this->assertStringContainsString('ទទួលទំនិញពេញលេញ', $card->textContent);
        $this->assertStringContainsString('បន្ថែមការទូទាត់', $card->textContent);
        $this->assertStringContainsString('ស្ថានភាពទូទាត់ (បានបង់)', $card->textContent);
    }

    public function test_stock_in_extra_permissions_migration_is_idempotent_and_preserves_grants(): void
    {
        $this->staff->givePermissionTo(['stock-in-view', 'stock-in-add-payment']);
        $role = Role::create(['name' => 'purchaser', 'guard_name' => 'web']);
        $role->givePermissionTo('stock-in-full-receive');

        $permissionIds = DB::table('permissions')->pluck('id', 'name')->all();
        $directGrants = DB::table('model_has_permissions')->get()->toJson();
        $roleGrants = DB::table('role_has_permissions')->get()->toJson();

        $migration = require database_path('migrations/2026_11_27_000001_add_stock_in_extra_permissions.php');
        $migration->up();
        $migration->up();
        (new PermissionSeeder())->run();
        $migration->down();

        $this->assertSame($permissionIds, DB::table('permissions')->pluck('id', 'name')->all());
        $this->assertSame($directGrants, DB::table('model_has_permissions')->get()->toJson());
        $this->assertSame($roleGrants, DB::table('role_has_permissions')->get()->toJson());
        $this->assertTrue($this->staff->fresh()->can('stock-in-add-payment'));
        $this->assertTrue($role->fresh()->hasPermissionTo('stock-in-full-receive'));
    }

    public function test_stock_in_detail_view_buttons_respect_configured_user_permissions(): void
    {
        $purchase = new Purchase([
            'purchase_number' => 'PO-202611-0001',
            'order_status' => 'ordered',
            'payment_status' => 'unpaid',
            'subtotal' => 50,
            'total_amount' => 50,
            'paid_amount' => 0,
        ]);
        $purchase->id = 10;
        $purchase->setRelation('items', collect());
        $purchase->setRelation('receipts', collect());
        $purchase->setRelation('payments', collect());

        // With only stock-in-view, action buttons for receive/payment/paid/edit are hidden.
        $this->staff->syncPermissions(['stock-in-view']);
        $this->actingAs($this->staff);

        $viewOnly = view('admin::pages.inventoryManagement.stockIn.detail', [
            'id' => $purchase->id,
            'purchase' => $purchase,
            'routeName' => 'stock-in',
        ])->render();

        $this->assertStringNotContainsString('@click="markAsFullyReceived', $viewOnly);
        $this->assertStringNotContainsString('@click="openPaymentModal()"', $viewOnly);
        $this->assertStringNotContainsString('@click="markAsPaid(', $viewOnly);
        $this->assertStringNotContainsString('class="btn-po-action btn-edit"', $viewOnly);
        $this->assertStringNotContainsString('class="btn-po-action btn-print"', $viewOnly);

        // With stock-in-add-payment granted, Add Payment button appears while Fully Received / Paid stay hidden.
        $this->staff->syncPermissions(['stock-in-view', 'stock-in-add-payment']);
        $this->actingAs($this->staff);

        $withPayment = view('admin::pages.inventoryManagement.stockIn.detail', [
            'id' => $purchase->id,
            'purchase' => $purchase,
            'routeName' => 'stock-in',
        ])->render();

        $this->assertStringContainsString('@click="openPaymentModal()"', $withPayment);
        $this->assertStringNotContainsString('@click="markAsFullyReceived', $withPayment);
        $this->assertStringNotContainsString('@click="markAsPaid(', $withPayment);
    }

    public function test_admin_permissions_resolves_extra_actions_dynamically_for_any_module(): void
    {
        // Modules without dedicated extra_actions fall back to standard CRUD abilities.
        $this->assertSame(['order-update'], AdminPermissions::forAction('order', 'add-payment'));
        $this->assertSame(['order-update'], AdminPermissions::forAction('order', 'update-payment-status'));

        // Modules configured dynamically with extra_actions resolve dedicated permissions.
        config(['admin_permissions.extra_actions.order' => ['add-payment', 'paid']]);
        $this->assertSame(['order-add-payment'], AdminPermissions::forAction('order', 'add-payment'));
        $this->assertSame(['order-paid'], AdminPermissions::forAction('order', 'update-payment-status'));
    }
}
