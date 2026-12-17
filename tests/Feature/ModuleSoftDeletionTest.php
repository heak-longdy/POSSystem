<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderBalanceTransfer;
use App\Models\OrderDetail;
use App\Models\OrderPayment;
use App\Models\OtherIncome;
use App\Models\OtherIncomeCategory;
use App\Models\OtherIncomePayment;
use App\Models\Position;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Shop;
use App\Models\ShopProduct;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\StockHistory;
use App\Models\StockOnHand;
use App\Models\StockOut;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\UOM;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ModuleSoftDeletionTest extends TestCase
{
    private User $admin;
    private Category $category;
    private UOM $uom;
    private Supplier $supplier;
    private Position $position;
    private Product $product;
    private Shop $shop;
    private Shop $shopTwo;
    private Customer $customer;
    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->createSchema();
        (new PermissionSeeder())->run();

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@example.test',
            'role' => 'super_admin',
            'language_preference' => 'en',
            'data_access' => 'all',
            'status' => 1,
        ]);
        $this->actingAs($this->admin);

        $this->category = Category::create(['name' => 'Beverages', 'status' => 1]);
        $this->uom = UOM::create(['name' => 'Bottle', 'status' => 1]);
        $this->supplier = Supplier::create(['name' => 'Main Supplier', 'status' => 1]);
        $this->position = Position::create(['title' => 'Manager', 'status' => 1]);

        $this->product = Product::create([
            'category_id' => $this->category->id,
            'uom_id' => $this->uom->id,
            'code' => 'PRD-001',
            'name' => 'Mineral Water',
            'cost' => 1.50,
            'price' => 3.00,
            'point' => 2,
            'status' => 1,
        ]);

        $this->shop = Shop::create([
            'name' => 'Main Branch',
            'phone' => '012000001',
            'address' => 'Phnom Penh',
            'status' => 1,
        ]);

        $this->shopTwo = Shop::create([
            'name' => 'Second Branch',
            'phone' => '012000002',
            'address' => 'Siem Reap',
            'status' => 1,
        ]);

        ShopProduct::create([
            'shop_id' => $this->shop->id,
            'product_id' => $this->product->id,
            'price' => 3.00,
            'point' => 2,
            'status' => 1,
        ]);

        $this->customer = Customer::create([
            'name' => 'Sok Dara',
            'phone' => '099111222',
            'user' => (string) $this->admin->id,
            'total_point' => 0,
            'payment_restriction' => 'N',
            'status' => 1,
        ]);

        $this->staff = Staff::create([
            'position_id' => $this->position->id,
            'name' => 'Chanthy',
            'phone_number' => '010222333',
            'email' => 'chanthy@example.test',
            'status' => 1,
        ]);

        DB::table('stock_types')->insert([
            'id' => 1,
            'key' => 100,
            'name' => 'Sell To Customer',
            'ordering' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        StockOnHand::create([
            'product_id' => $this->product->id,
            'shop_id' => $this->shop->id,
            'current_stock' => 50,
            'status' => 1,
        ]);

        StockOnHand::create([
            'product_id' => $this->product->id,
            'shop_id' => $this->shopTwo->id,
            'current_stock' => 10,
            'status' => 1,
        ]);
    }

    public function test_category_and_tools_crud_modules_support_full_soft_delete_restore_and_destroy(): void
    {
        $targetUser = User::create([
            'name' => 'Staff User',
            'email' => 'staff@example.test',
            'role' => 'staff',
            'language_preference' => 'en',
            'data_access' => 'all',
            'status' => 1,
        ]);
        $targetCategory = Category::create(['name' => 'Snacks', 'status' => 1]);
        $targetUom = UOM::create(['name' => 'Box', 'status' => 1]);
        $targetSupplier = Supplier::create(['name' => 'Disposable Supplier', 'status' => 1]);
        $targetPosition = Position::create(['title' => 'Cashier', 'status' => 1]);
        $targetProduct = Product::create([
            'category_id' => $this->category->id,
            'uom_id' => $this->uom->id,
            'code' => 'PRD-999',
            'name' => 'Iced Tea',
            'cost' => 1.00,
            'price' => 2.50,
            'status' => 1,
        ]);
        $targetShop = Shop::create([
            'name' => 'Temp Branch',
            'phone' => '012999999',
            'address' => 'Kandal',
            'status' => 1,
        ]);
        $targetCustomer = Customer::create([
            'name' => 'Temp Customer',
            'phone' => '077888999',
            'user' => (string) $this->admin->id,
            'status' => 1,
        ]);
        $targetStaff = Staff::create([
            'position_id' => $this->position->id,
            'name' => 'Temp Staff',
            'phone_number' => '011555666',
            'email' => 'tempstaff@example.test',
            'status' => 1,
        ]);
        $targetStaffExpense = StaffExpense::create([
            'staff_id' => $this->staff->id,
            'shop_id' => $this->shop->id,
            'type' => 'Deduction',
            'amount' => 25.00,
            'expense_date' => '2026-12-10',
            'description' => 'Test deduction',
            'status' => 1,
            'created_by' => $this->admin->id,
        ]);
        $targetIncomeCategory = OtherIncomeCategory::create([
            'name' => 'Temp Category',
            'code' => 'TEMP_CAT',
            'ordering' => 5,
            'status' => 1,
            'is_system' => false,
        ]);
        $targetIncome = OtherIncome::create([
            'category_id' => $targetIncomeCategory->id,
            'supplier_id' => $this->supplier->id,
            'shop_id' => $this->shop->id,
            'title' => 'Promo Rebate',
            'income_date' => '2026-12-10',
            'received_amount' => 50.00,
            'payment_status' => 'paid',
            'status' => 1,
            'created_by' => $this->admin->id,
        ]);
        $incomePayment = OtherIncomePayment::create([
            'other_income_id' => $targetIncome->id,
            'payment_number' => 'PAY-INC-202612-0001',
            'amount' => 50.00,
            'payment_date' => '2026-12-10',
            'payment_method' => 'Cash',
            'created_by' => $this->admin->id,
        ]);

        $cases = [
            ['category', 'categories', $targetCategory->id],
            ['uom', 'uoms', $targetUom->id],
            ['supplier', 'suppliers', $targetSupplier->id],
            ['position', 'positions', $targetPosition->id],
            ['product', 'products', $targetProduct->id],
            ['shop', 'shops', $targetShop->id],
            ['customer', 'customers', $targetCustomer->id],
            ['user', 'users', $targetUser->id],
            ['staff', 'staffs', $targetStaff->id],
            ['staff-expense', 'staff_expenses', $targetStaffExpense->id],
            ['other-income', 'other_incomes', $targetIncome->id],
            ['other-income-category', 'other_income_categories', $targetIncomeCategory->id],
        ];

        foreach ($cases as [$routePrefix, $table, $id]) {
            $this->postJson(route("admin-{$routePrefix}-delete", $id))
                ->assertOk()
                ->assertJsonPath('message', 'success');
            $this->assertSoftDeleted($table, ['id' => $id]);

            // Trash listing page renders without errors (critical for Category which previously lacked SoftDeletes)
            $this->get(route("admin-{$routePrefix}-list", 'trash'))->assertOk();

            // Restore from trash
            $this->postJson(route("admin-{$routePrefix}-restore", $id))
                ->assertOk()
                ->assertJsonPath('message', 'success');
            $this->assertNotSoftDeleted($table, ['id' => $id]);

            // Soft-delete again, then permanently destroy from trash
            $this->postJson(route("admin-{$routePrefix}-delete", $id))
                ->assertOk()
                ->assertJsonPath('message', 'success');
            $this->postJson(route("admin-{$routePrefix}-destroy", $id))
                ->assertOk()
                ->assertJsonPath('message', 'success');
            $this->assertDatabaseMissing($table, ['id' => $id]);
        }

        // Destroying OtherIncome must also clean up child OtherIncomePayment rows
        $this->assertDatabaseMissing('other_income_payments', ['id' => $incomePayment->id]);
    }

    public function test_other_income_system_category_returns_json_error_for_ajax_delete_and_destroy(): void
    {
        $systemCat = OtherIncomeCategory::create([
            'name' => 'Supplier Bonus',
            'code' => 'SUPPLIER_BONUS',
            'ordering' => 1,
            'status' => 1,
            'is_system' => true,
        ]);

        $this->postJson(route('admin-other-income-category-delete', $systemCat->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'unsuccess');
        $this->assertNotSoftDeleted('other_income_categories', ['id' => $systemCat->id]);

        $this->postJson(route('admin-other-income-category-destroy', $systemCat->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'unsuccess');
        $this->assertDatabaseHas('other_income_categories', ['id' => $systemCat->id]);
    }

    public function test_shop_product_soft_delete_restore_and_destroy(): void
    {
        $sp = ShopProduct::create([
            'shop_id' => $this->shopTwo->id,
            'product_id' => $this->product->id,
            'price' => 4.00,
            'status' => 1,
        ]);

        $this->postJson(route('admin-shop-product-delete', [$this->shopTwo->id, $sp->id]))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertSoftDeleted('shop_products', ['id' => $sp->id]);

        $this->get(route('admin-shop-product', [$this->shopTwo->id, 'trash']))->assertOk();

        $this->postJson(route('admin-shop-product-restore', [$this->shopTwo->id, $sp->id]))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertNotSoftDeleted('shop_products', ['id' => $sp->id]);

        $this->postJson(route('admin-shop-product-delete', [$this->shopTwo->id, $sp->id]))
            ->assertOk();
        $this->postJson(route('admin-shop-product-destroy', [$this->shopTwo->id, $sp->id]))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertDatabaseMissing('shop_products', ['id' => $sp->id]);
    }

    public function test_stock_out_ui_tabs_actions_and_soft_delete_lifecycle(): void
    {
        $this->post(route('admin-stock-out-save'), [
            'shop_id' => $this->shop->id,
            'product_id' => $this->product->id,
            'to_id' => 100,
            'qty' => 5,
            'status' => 1,
            'remark' => 'Damaged stock',
        ])->assertRedirect(route('admin-stock-out-list', 1));

        $stockOut = StockOut::sole();
        $this->assertEquals(45.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));

        // Index UI shows Active, Disable, Trash tabs and delete action
        $activeHtml = $this->get(route('admin-stock-out-list', 1))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin-stock-out-list', 2), $activeHtml);
        $this->assertStringContainsString(route('admin-stock-out-list', 'trash'), $activeHtml);
        $this->assertStringContainsString("'delete'", $activeHtml);

        // Disable tab also renders cleanly in Khmer locale
        $this->admin->language_preference = 'km';
        $this->withSession(['locale' => 'km'])
            ->get(route('admin-stock-out-list', 2))
            ->assertOk();
        $this->admin->language_preference = 'en';

        // Soft delete reverses stock on hand
        $this->postJson(route('admin-stock-out-delete', $stockOut->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertSoftDeleted('stock_outs', ['id' => $stockOut->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));

        // Trash UI renders restore & destroy actions
        $trashHtml = $this->get(route('admin-stock-out-list', 'trash'))->assertOk()->getContent();
        $this->assertStringContainsString("'restore'", $trashHtml);
        $this->assertStringContainsString("'destroy'", $trashHtml);
        $this->assertStringContainsString('Mineral Water', $trashHtml);

        // Restore re-applies stock out deduction
        $this->postJson(route('admin-stock-out-restore', $stockOut->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertNotSoftDeleted('stock_outs', ['id' => $stockOut->id]);
        $this->assertEquals(45.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));

        // Delete again, then permanent destroy keeps stock at 50 without double-reversing
        $this->postJson(route('admin-stock-out-delete', $stockOut->id))->assertOk();
        $this->postJson(route('admin-stock-out-destroy', $stockOut->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertDatabaseMissing('stock_outs', ['id' => $stockOut->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
    }

    public function test_stock_transfer_ui_tabs_actions_and_soft_delete_lifecycle(): void
    {
        $this->post(route('admin-stock-transfer-save'), [
            'shop_id' => $this->shop->id,
            'to_shop_id' => $this->shopTwo->id,
            'product_id' => $this->product->id,
            'qty' => 8,
            'status' => 1,
            'remark' => 'Branch restock',
        ])->assertRedirect(route('admin-stock-transfer-list', 1));

        $transfer = StockTransfer::sole();
        $this->assertEquals(42.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(18.0, (float) StockOnHand::where('shop_id', $this->shopTwo->id)->value('current_stock'));

        $activeHtml = $this->get(route('admin-stock-transfer-list', 1))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin-stock-transfer-list', 2), $activeHtml);
        $this->assertStringContainsString(route('admin-stock-transfer-list', 'trash'), $activeHtml);
        $this->assertStringContainsString("'delete'", $activeHtml);

        $this->admin->language_preference = 'km';
        $this->withSession(['locale' => 'km'])
            ->get(route('admin-stock-transfer-list', 2))
            ->assertOk();
        $this->admin->language_preference = 'en';

        // Soft delete reverses transfer balances
        $this->postJson(route('admin-stock-transfer-delete', $transfer->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertSoftDeleted('stock_transfers', ['id' => $transfer->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(10.0, (float) StockOnHand::where('shop_id', $this->shopTwo->id)->value('current_stock'));

        $trashHtml = $this->get(route('admin-stock-transfer-list', 'trash'))->assertOk()->getContent();
        $this->assertStringContainsString("'restore'", $trashHtml);
        $this->assertStringContainsString("'destroy'", $trashHtml);
        $this->assertStringContainsString('Mineral Water', $trashHtml);

        // Restore re-applies transfer balances
        $this->postJson(route('admin-stock-transfer-restore', $transfer->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertNotSoftDeleted('stock_transfers', ['id' => $transfer->id]);
        $this->assertEquals(42.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(18.0, (float) StockOnHand::where('shop_id', $this->shopTwo->id)->value('current_stock'));

        // Delete & permanent destroy
        $this->postJson(route('admin-stock-transfer-delete', $transfer->id))->assertOk();
        $this->postJson(route('admin-stock-transfer-destroy', $transfer->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertDatabaseMissing('stock_transfers', ['id' => $transfer->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(10.0, (float) StockOnHand::where('shop_id', $this->shopTwo->id)->value('current_stock'));
    }

    public function test_stock_in_verify_dialog_and_full_soft_delete_cleanup(): void
    {
        $purchase = Purchase::create([
            'purchase_number' => 'PO-202612-0001',
            'supplier_id' => $this->supplier->id,
            'shop_id' => $this->shop->id,
            'order_date' => '2026-12-15',
            'order_status' => 'ordered',
            'payment_status' => 'unpaid',
            'created_by' => $this->admin->id,
        ]);
        $item = PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $this->product->id,
            'unit_cost' => 2.00,
            'qty' => 10,
            'qty_received' => 0,
        ]);
        $purchase->recalculateTotals();

        $this->postJson(route('admin-stock-in-full-receive', $purchase->id))->assertOk();
        $this->assertEquals(60.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $receipt = PurchaseReceipt::where('purchase_id', $purchase->id)->firstOrFail();

        // Index UI includes verifyDialog handler for listingData delete/restore/destroy clicks
        $indexHtml = $this->get(route('admin-stock-in-list', 'all'))->assertOk()->getContent();
        $this->assertStringContainsString('verifyDialog(data, typeAction, btn)', $indexHtml);

        // Soft delete reverses received stock and soft-deletes Purchase + Items + Receipts
        $this->postJson(route('admin-stock-in-delete', $purchase->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertSoftDeleted('purchases', ['id' => $purchase->id]);
        $this->assertSoftDeleted('purchase_items', ['id' => $item->id]);
        $this->assertSoftDeleted('purchase_receipts', ['id' => $receipt->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));

        // Restore brings back Purchase + Items + Receipts and re-applies stock
        $this->postJson(route('admin-stock-in-restore', $purchase->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertNotSoftDeleted('purchases', ['id' => $purchase->id]);
        $this->assertNotSoftDeleted('purchase_items', ['id' => $item->id]);
        $this->assertNotSoftDeleted('purchase_receipts', ['id' => $receipt->id]);
        $this->assertEquals(60.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));

        // Delete again, then permanent destroy must purge trashed child items & receipt items as well
        $this->postJson(route('admin-stock-in-delete', $purchase->id))->assertOk();
        $this->postJson(route('admin-stock-in-destroy', $purchase->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');

        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
        $this->assertDatabaseMissing('purchase_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('purchase_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('purchase_receipt_items', ['purchase_receipt_id' => $receipt->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
    }

    public function test_order_ui_trash_tab_and_soft_delete_with_balance_transfer_reversal(): void
    {
        $sourceOrder = Order::create([
            'customer_id' => $this->customer->id,
            'shop_id' => $this->shop->id,
            'created_by' => $this->admin->id,
            'total_price' => 30.00,
            'previous_balance' => 0,
            'paid_amount' => 0,
            'payment_status' => 'Pending',
            'invoice_number' => 'INV-0001',
            'order_date' => '2026-12-10 10:00:00',
        ]);

        // Creating a second order consolidates sourceOrder's unpaid balance into it
        $payload = [
            'customer_id' => $this->customer->id,
            'shop_id' => $this->shop->id,
            'order_date' => '2026-12-15 11:00:00',
            'subTotal' => 6.00,
            'pay_way' => 'Cash',
            'dataCarts' => json_encode([
                [
                    'product_id' => $this->product->id,
                    'product_type' => 'product',
                    'product_qty' => 2,
                    'itemData' => [
                        'price' => 3.00,
                        'originalPrice' => 3.00,
                        'unitPrice' => 3.00,
                        'discount' => 0,
                        'discountType' => null,
                        'commission' => 0,
                        'commissionType' => null,
                    ],
                ],
            ]),
            'dataBonusCarts' => json_encode([]),
        ];

        $createResp = $this->postJson(route('admin-order-save'), $payload)->assertOk();
        $newOrderId = $createResp->json('id');
        $newOrder = Order::findOrFail($newOrderId);

        $this->assertEquals('Paid', $sourceOrder->fresh()->payment_status);
        $this->assertEquals(48.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(1, (int) DB::table('customer_points')->where('customer_id', $this->customer->id)->value('count_of_using_service'));

        // Order Pending tab displays Trash tab and Delete button; transferred source order cannot be deleted
        $pendingHtml = $this->get(route('admin-order-list', 'Pending'))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin-order-list', 'trash'), $pendingHtml);
        $this->assertStringContainsString("'delete'", $pendingHtml);

        $this->postJson(route('admin-order-delete', $sourceOrder->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'unsuccess');

        // Soft-deleting the consolidating order reverses stock, points, and incoming balance transfers
        $this->postJson(route('admin-order-delete', $newOrder->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');

        $this->assertSoftDeleted('orders', ['id' => $newOrder->id]);
        $this->assertSoftDeleted('order_details', ['order_id' => $newOrder->id]);
        $this->assertEquals(50.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(0, (int) DB::table('customer_points')->where('customer_id', $this->customer->id)->value('count_of_using_service'));
        $this->assertEquals('Pending', $sourceOrder->fresh()->payment_status);
        $this->assertDatabaseHas('order_balance_transfers', [
            'new_order_id' => $newOrder->id,
            'previous_order_id' => $sourceOrder->id,
            'transfer_status' => 'reversed',
        ]);

        // Trash tab displays deleted order and restore/destroy actions
        $trashHtml = $this->get(route('admin-order-list', 'trash'))->assertOk()->getContent();
        $this->assertStringContainsString($newOrder->invoice_number, $trashHtml);
        $this->assertStringContainsString("'restore'", $trashHtml);
        $this->assertStringContainsString("'destroy'", $trashHtml);

        // Restore re-applies stock & customer points
        $this->postJson(route('admin-order-restore', $newOrder->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');
        $this->assertNotSoftDeleted('orders', ['id' => $newOrder->id]);
        $this->assertNotSoftDeleted('order_details', ['order_id' => $newOrder->id]);
        $this->assertEquals(48.0, (float) StockOnHand::where('shop_id', $this->shop->id)->value('current_stock'));
        $this->assertEquals(1, (int) DB::table('customer_points')->where('customer_id', $this->customer->id)->value('count_of_using_service'));

        // Delete again, then permanent destroy cleans up order, details, and reversed transfer rows
        $this->postJson(route('admin-order-delete', $newOrder->id))->assertOk();
        $this->postJson(route('admin-order-destroy', $newOrder->id))
            ->assertOk()
            ->assertJsonPath('message', 'success');

        $this->assertDatabaseMissing('orders', ['id' => $newOrder->id]);
        $this->assertDatabaseMissing('order_details', ['order_id' => $newOrder->id]);
        $this->assertDatabaseMissing('order_balance_transfers', ['new_order_id' => $newOrder->id]);
    }

    public function test_file_manager_soft_delete_restore_and_permanent_delete(): void
    {
        $folderId = DB::table('folders')->insertGetId([
            'user_id' => $this->admin->id,
            'name' => 'Temp Folder',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fileId = DB::table('file_managers')->insertGetId([
            'user_id' => $this->admin->id,
            'folder_id' => $folderId,
            'name' => 'sample.png',
            'path' => 'nonexistent/sample.png',
            'extension' => 'png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Move to trash (soft delete)
        $this->deleteJson(route('admin-file-manager-delete-file'), [
            'file_id' => $fileId,
            'to_trash' => 'true',
        ])->assertOk()->assertJsonPath('message', 'file_deleted');

        $this->deleteJson(route('admin-file-manager-delete-folder'), [
            'folder_id' => $folderId,
            'to_trash' => 'true',
        ])->assertOk()->assertJsonPath('message', 'folder_deleted');

        $this->assertNotNull(DB::table('file_managers')->where('id', $fileId)->value('deleted_at'));
        $this->assertNotNull(DB::table('folders')->where('id', $folderId)->value('deleted_at'));

        // Restore all from trash
        $this->putJson(route('admin-file-manager-restore-all'), ['all' => true])
            ->assertOk()
            ->assertJsonPath('message', 'all_restored');

        $this->assertNull(DB::table('file_managers')->where('id', $fileId)->value('deleted_at'));
        $this->assertNull(DB::table('folders')->where('id', $folderId)->value('deleted_at'));

        // Move to trash again & permanently delete all
        $this->deleteJson(route('admin-file-manager-delete-file'), ['file_id' => $fileId, 'to_trash' => 'true'])->assertOk();
        $this->deleteJson(route('admin-file-manager-delete-folder'), ['folder_id' => $folderId, 'to_trash' => 'true'])->assertOk();

        $this->deleteJson(route('admin-file-manager-delete-all'), ['all' => true])
            ->assertOk()
            ->assertJsonPath('message', 'all_deleted');

        $this->assertDatabaseMissing('file_managers', ['id' => $fileId]);
        $this->assertDatabaseMissing('folders', ['id' => $folderId]);
    }

    private function createSchema(): void
    {
        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique()->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->string('language_preference')->default('en');
            $table->string('data_access')->default('all');
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['categories', 'uoms', 'suppliers'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->string('name');
                if ($tableName === 'suppliers') {
                    $table->integer('ordering')->nullable();
                    $table->text('image')->nullable();
                    $table->integer('user_id')->nullable();
                }
                $table->integer('status')->default(1);
                $table->unsignedBigInteger('user')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('uom_id')->nullable();
            $table->string('code')->nullable();
            $table->string('name')->unique();
            $table->double('cost')->default(0);
            $table->double('price')->default(0);
            $table->integer('point')->default(0);
            $table->integer('max_qty')->nullable();
            $table->double('commission')->default(0);
            $table->string('commission_type')->nullable();
            $table->double('discount')->default(0);
            $table->string('discount_type')->nullable();
            $table->text('image')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->integer('type_id')->nullable();
            $table->integer('brand_id')->nullable();
            $table->integer('barber_id')->nullable();
            $table->string('name')->nullable();
            $table->string('nick_name')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->text('image')->nullable();
            $table->string('password')->nullable();
            $table->double('total_wallet')->default(0);
            $table->integer('total_point')->default(0);
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('product_id');
            $table->integer('promotion_id')->nullable();
            $table->double('price')->nullable();
            $table->decimal('qty', 10, 2)->nullable();
            $table->integer('max_qty')->nullable();
            $table->double('point')->nullable();
            $table->double('commission')->nullable();
            $table->string('commission_type')->nullable();
            $table->double('discount')->nullable();
            $table->string('discount_type')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('code')->nullable();
            $table->text('address')->nullable();
            $table->text('image')->nullable();
            $table->text('image_1')->nullable();
            $table->text('image_2')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->double('total_wallet')->default(0);
            $table->integer('total_point')->default(0);
            $table->string('payment_restriction', 1)->default('N');
            $table->string('user')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('staff_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->string('type', 30);
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('expense_date');
            $table->string('description', 1000)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->tinyInteger('status')->default(1);
            $table->unsignedBigInteger('user')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('stock_types', function (Blueprint $table) {
            $table->id();
            $table->integer('key')->nullable();
            $table->string('name');
            $table->integer('ordering')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('stock_on_hands', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('shop_id');
            $table->decimal('current_stock', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'shop_id']);
        });

        Schema::create('stock_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transfer_id')->nullable();
            $table->unsignedBigInteger('stock_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->decimal('current_stock', 10, 2)->default(0);
            $table->decimal('stock_in', 10, 2)->default(0);
            $table->decimal('stock_out', 10, 2)->default(0);
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('to_id')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->string('status')->nullable();
            $table->string('type')->nullable();
            $table->string('transfer_type')->nullable();
            $table->unsignedBigInteger('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_ins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('purchase_receipt_id')->nullable();
            $table->string('supplier_type')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_outs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('to_id')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->string('type')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('from_shop_id');
            $table->unsignedBigInteger('to_shop_id');
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('upload_files', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('path')->nullable();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_points', function (Blueprint $table) {
            $table->id();
            foreach (['shop_id', 'customer_id', 'brand_id', 'total_point', 'total_receving_point', 'used_point', 'count_of_using_service'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('barbers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('barber_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->double('total_price')->default(0);
            $table->double('previous_balance')->default(0);
            $table->double('paid_amount')->default(0);
            $table->double('total_discount')->default(0);
            $table->double('total_commission')->default(0);
            $table->integer('total_point')->default(0);
            $table->string('payment_status')->default('Pending');
            $table->string('invoice_number')->nullable();
            $table->string('pay_way')->nullable();
            $table->dateTime('order_date')->nullable();
            $table->dateTime('delivery_date')->nullable();
            $table->dateTime('payment_date')->nullable();
            $table->string('creation_request_key')->nullable();
            $table->string('creation_payload_hash')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('service_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->double('price')->default(0);
            $table->decimal('qty', 10, 2)->default(1);
            $table->integer('point')->default(0);
            $table->string('type')->default('product');
            $table->boolean('is_bonus')->default(false);
            $table->double('product_discount')->default(0);
            $table->string('product_discount_type')->nullable();
            $table->double('original_price')->nullable();
            $table->double('unit_price')->nullable();
            $table->string('pricing_method')->nullable();
            $table->double('product_commission')->default(0);
            $table->string('product_commission_type')->nullable();
            $table->double('service_discount')->default(0);
            $table->string('service_discount_type')->nullable();
            $table->double('service_commission')->default(0);
            $table->string('service_commission_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->double('amount');
            $table->string('payment_method')->nullable();
            $table->dateTime('payment_date')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('creation_request_key')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191)->unique();
            $table->text('value')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach ([
            '2026_08_02_000001_create_positions_table.php',
            '2026_08_02_000002_create_staffs_table.php',
            '2026_08_03_000003_create_missing_core_tables.php',
            '2026_09_27_000001_create_invoice_settings_and_sequences_table.php',
            '2026_10_26_000001_create_other_income_categories_table.php',
            '2026_10_26_000002_create_other_incomes_table.php',
            '2026_10_26_000003_create_other_income_payments_table.php',
            '2026_11_08_000001_drop_income_number_from_other_incomes_table.php',
            '2026_10_28_000002_create_order_balance_transfers_table.php',
            '2026_11_17_000001_create_purchase_stock_in_tables.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }
}
