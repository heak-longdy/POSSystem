<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReceipt;
use App\Models\Shop;
use App\Models\ShopProduct;
use App\Models\StockHistory;
use App\Models\StockIn;
use App\Models\StockOnHand;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockInPaymentAndReceiveTest extends TestCase
{
    private User $staff;
    private Shop $shop;
    private Supplier $supplier;
    private Product $product;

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

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->integer('type_id')->nullable();
            $table->integer('brand_id')->nullable();
            $table->integer('barber_id')->nullable();
            $table->string('name')->nullable();
            $table->string('nick_name')->nullable();
            $table->string('phone')->unique();
            $table->text('address')->nullable();
            $table->text('image')->nullable();
            $table->string('password')->nullable();
            $table->double('total_wallet')->default(0);
            $table->integer('total_point')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->integer('ordering')->nullable();
            $table->text('image')->nullable();
            $table->integer('user_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('uoms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->integer('category_id')->nullable();
            $table->integer('uom_id')->nullable();
            $table->string('name')->unique();
            $table->double('cost')->nullable();
            $table->double('price')->nullable();
            $table->double('commission')->nullable();
            $table->text('image')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('shop_id')->nullable();
            $table->date('order_date')->nullable();
            $table->double('total_price')->default(0);
            $table->double('total_commission')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->integer('shop_id');
            $table->integer('product_id');
            $table->integer('promotion_id')->nullable();
            $table->double('price')->nullable();
            $table->decimal('qty', 10, 2)->nullable();
            $table->integer('max_qty')->nullable();
            $table->double('point')->nullable();
            $table->double('commission')->nullable();
            $table->string('commission_type')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['shop_id', 'product_id']);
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
            $table->timestamps();
            $table->unique(['product_id', 'shop_id']);
        });

        Schema::create('stock_ins', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->integer('shop_id');
            $table->integer('supplier_id')->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('purchase_receipt_id')->nullable();
            $table->string('supplier_type')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->integer('status')->default(1);
            $table->integer('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_histories', function (Blueprint $table) {
            $table->id();
            $table->integer('transfer_id')->nullable();
            $table->integer('stock_id')->nullable();
            $table->integer('product_id');
            $table->decimal('current_stock', 10, 2)->default(0);
            $table->decimal('stock_in', 10, 2)->default(0);
            $table->decimal('stock_out', 10, 2)->default(0);
            $table->integer('shop_id');
            $table->integer('to_id')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->text('remark')->nullable();
            $table->string('status')->nullable();
            $table->string('type')->nullable();
            $table->string('transfer_type')->nullable();
            $table->integer('request_by')->nullable();
            $table->string('request_by_type')->nullable();
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_number', 50)->nullable()->unique();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('shop_id');
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->string('order_status', 30)->default('ordered');
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('shipping_cost', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('payment_method', 50)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('unit_cost', 15, 2)->default(0.00);
            $table->decimal('qty', 10, 2)->default(0.00);
            $table->decimal('qty_received', 10, 2)->default(0.00);
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->string('remark', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->string('receipt_number', 50)->unique();
            $table->date('received_date');
            $table->unsignedBigInteger('received_by')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_receipt_id');
            $table->unsignedBigInteger('purchase_item_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('qty_received', 10, 2)->default(0.00);
            $table->unsignedBigInteger('stock_history_id')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->string('payment_number', 50)->unique();
            $table->decimal('amount', 15, 2)->default(0.00);
            $table->date('payment_date');
            $table->string('payment_method', 50)->default('cash');
            $table->string('reference_no', 100)->nullable();
            $table->string('receipt_path', 500)->nullable();
            $table->string('receipt_name', 255)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        (new PermissionSeeder())->run();

        $this->staff = User::create([
            'name' => 'Stock Staff',
            'email' => 'stock-staff@example.test',
            'role' => 'staff',
        ]);
        $this->staff->givePermissionTo([
            'stock-in-view',
            'stock-in-create',
            'stock-in-update',
            'stock-in-full-receive',
            'stock-in-add-payment',
            'stock-in-paid',
        ]);

        $this->shop = Shop::create([
            'name' => 'Main Warehouse',
            'phone' => '012345678',
            'status' => 1,
        ]);

        $this->supplier = Supplier::create([
            'name' => 'Acme Supply Co.',
            'status' => 1,
        ]);

        $this->product = Product::create([
            'code' => 'PRD-001',
            'name' => 'Shampoo 500ml',
            'cost' => 10.00,
            'price' => 18.00,
            'status' => 1,
        ]);
    }

    private function createOrderedPurchase(float $qty = 5, float $unitCost = 10.00): Purchase
    {
        $total = round($qty * $unitCost, 2);

        $purchase = Purchase::create([
            'purchase_number' => Purchase::generatePurchaseNumber(now()),
            'supplier_id' => $this->supplier->id,
            'shop_id' => $this->shop->id,
            'order_date' => now()->toDateString(),
            'order_status' => 'ordered',
            'subtotal' => $total,
            'total_amount' => $total,
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'created_by' => $this->staff->id,
            'status' => 1,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $this->product->id,
            'unit_cost' => $unitCost,
            'qty' => $qty,
            'qty_received' => 0,
            'subtotal' => $total,
        ]);

        return $purchase->fresh('items');
    }

    public function test_marking_ordered_stock_in_as_paid_does_not_auto_receive_items_until_fully_received(): void
    {
        $purchase = $this->createOrderedPurchase(5, 10.00);

        $response = $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-update-payment-status', $purchase->id), [
                'payment_status' => 'paid',
                'payment_method' => 'cash',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('message', 'success');

        $purchase->refresh();
        $item = $purchase->items()->firstOrFail();

        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame(50.0, (float) $purchase->paid_amount);
        $this->assertSame('ordered', $purchase->order_status);
        $this->assertTrue($purchase->can_receive);
        $this->assertFalse($purchase->can_pay);
        $this->assertSame(0.0, (float) $item->qty_received);

        $this->assertDatabaseHas('purchase_payments', [
            'purchase_id' => $purchase->id,
            'amount' => 50.00,
        ]);
        $this->assertSame(0, PurchaseReceipt::where('purchase_id', $purchase->id)->count());
        $this->assertNull(
            StockOnHand::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->first()
        );
        $this->assertSame(0, StockIn::where('purchase_id', $purchase->id)->count());
        $this->assertSame(0, StockHistory::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->count());

        // User must explicitly click Fully Received to receive goods and update stock
        $detailHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-view', $purchase->id))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('@click="markAsFullyReceived(', $detailHtml);
        $this->assertStringNotContainsString('All remaining ordered items will also be marked as Received', $detailHtml);
        $this->assertStringNotContainsString('once marked as Fully Received or Paid', $detailHtml);

        $indexHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-list', 'all'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('All remaining ordered items will also be marked as Received', $indexHtml);

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-full-receive', $purchase->id), [
                'received_date' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 200);

        $purchase->refresh();
        $item->refresh();

        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame('received', $purchase->order_status);
        $this->assertFalse($purchase->can_receive);
        $this->assertSame(5.0, (float) $item->qty_received);
        $this->assertSame(1, PurchaseReceipt::where('purchase_id', $purchase->id)->count());

        $stockOnHand = StockOnHand::where('shop_id', $this->shop->id)
            ->where('product_id', $this->product->id)
            ->first();
        $this->assertNotNull($stockOnHand);
        $this->assertSame(5.0, (float) $stockOnHand->current_stock);

        $this->assertSame(1, StockIn::where('purchase_id', $purchase->id)->count());
        $this->assertSame(1, StockHistory::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->count());
        $this->assertTrue(
            ShopProduct::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->exists()
        );
    }

    public function test_marking_already_received_stock_in_as_paid_succeeds_without_duplicating_stock(): void
    {
        $purchase = $this->createOrderedPurchase(4, 15.00);

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-full-receive', $purchase->id), [
                'received_date' => now()->toDateString(),
            ])
            ->assertOk();

        $response = $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-update-payment-status', $purchase->id), [
                'payment_status' => 'paid',
                'payment_method' => 'cash',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 200);

        $purchase->refresh();
        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame('received', $purchase->order_status);
        $this->assertSame(1, PurchaseReceipt::where('purchase_id', $purchase->id)->count());
        $this->assertSame(
            4.0,
            (float) StockOnHand::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->value('current_stock')
        );
    }

    public function test_partial_payment_and_paid_action_keep_order_status_ordered_until_full_receive(): void
    {
        $purchase = $this->createOrderedPurchase(6, 10.00);

        // Partial payment via Add Payment must NOT auto-receive goods.
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-payment', $purchase->id), [
                'amount' => 20.00,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'note' => 'Deposit',
            ])
            ->assertOk()
            ->assertJsonPath('status', 200);

        $purchase->refresh();
        $this->assertSame('partial', $purchase->payment_status);
        $this->assertSame(20.0, (float) $purchase->paid_amount);
        $this->assertSame('ordered', $purchase->order_status);
        $this->assertSame(0.0, (float) $purchase->items()->firstOrFail()->qty_received);
        $this->assertSame(0, PurchaseReceipt::where('purchase_id', $purchase->id)->count());
        $this->assertNull(
            StockOnHand::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->first()
        );

        // Clicking Payment Status (Paid) pays remaining 40.00 but keeps order_status as ordered.
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-update-payment-status', $purchase->id), [
                'payment_status' => 'paid',
                'payment_method' => 'bank_transfer',
            ])
            ->assertOk()
            ->assertJsonPath('status', 200);

        $purchase->refresh();
        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame(60.0, (float) $purchase->paid_amount);
        $this->assertSame('ordered', $purchase->order_status);
        $this->assertSame(0.0, (float) $purchase->items()->firstOrFail()->qty_received);
        $this->assertSame(2, PurchasePayment::where('purchase_id', $purchase->id)->count());
        $this->assertSame(0, PurchaseReceipt::where('purchase_id', $purchase->id)->count());
        $this->assertNull(
            StockOnHand::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->first()
        );

        // User then clicks Fully Received to receive all 6 units into stock.
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-full-receive', $purchase->id), [
                'received_date' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 200);

        $purchase->refresh();
        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame('received', $purchase->order_status);
        $this->assertSame(6.0, (float) $purchase->items()->firstOrFail()->qty_received);
        $this->assertSame(1, PurchaseReceipt::where('purchase_id', $purchase->id)->count());
        $this->assertSame(
            6.0,
            (float) StockOnHand::where('shop_id', $this->shop->id)->where('product_id', $this->product->id)->value('current_stock')
        );
    }

    public function test_creating_stock_in_redirects_to_index_page_and_save_new_redirects_to_create(): void
    {
        $payload = [
            'supplier_id' => $this->supplier->id,
            'shop_id' => $this->shop->id,
            'order_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'qty' => 3,
                    'unit_cost' => 10.00,
                ],
            ],
        ];

        $createHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-create'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('class="th-remark"', $createHtml);
        $this->assertStringNotContainsString('[remark]`', $createHtml);
        $this->assertStringNotContainsString('name="discount_amount"', $createHtml);
        $this->assertStringNotContainsString('name="tax_amount"', $createHtml);
        $this->assertStringNotContainsString('name="shipping_cost"', $createHtml);
        $this->assertStringContainsString('name="remark"', $createHtml);
        $this->assertStringContainsString('step="1" min="1"', $createHtml);
        $this->assertStringNotContainsString('step="any" min="0.01"', $createHtml);

        $decimalPayload = $payload;
        $decimalPayload['items'][0]['qty'] = 2.5;
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-save'), $decimalPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.qty']);

        $zeroPayload = $payload;
        $zeroPayload['items'][0]['qty'] = 0;
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-save'), $zeroPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.qty']);

        $this->actingAs($this->staff)
            ->post(route('admin-stock-in-save'), $payload)
            ->assertRedirect(route('admin-stock-in-list', 'all'));

        $this->actingAs($this->staff)
            ->post(route('admin-stock-in-save'), array_merge($payload, ['save_opt' => 'save_new']))
            ->assertRedirect(route('admin-stock-in-create'));
    }

    public function test_delete_is_allowed_only_when_unpaid_and_blocked_when_partially_or_fully_paid(): void
    {
        $this->staff->givePermissionTo(['stock-in-delete']);

        $unpaid = $this->createOrderedPurchase(5, 10.00);
        $partial = $this->createOrderedPurchase(5, 10.00);
        $paid = $this->createOrderedPurchase(5, 10.00);

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-payment', $partial->id), [
                'amount' => 15.00,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
            ])
            ->assertOk();

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-update-payment-status', $paid->id), [
                'payment_status' => 'paid',
                'payment_method' => 'cash',
            ])
            ->assertOk();

        $unpaid->refresh();
        $partial->refresh();
        $paid->refresh();

        $this->assertTrue($unpaid->can_delete);
        $this->assertFalse($partial->can_delete);
        $this->assertFalse($paid->can_delete);

        // Verify UI hides Delete button for partial & paid rows in both index listingData and table partial
        auth()->login($this->staff);
        $unpaidOnly = new \Illuminate\Pagination\LengthAwarePaginator([$unpaid], 1, 25);
        $unpaidTableHtml = view('admin::pages.inventoryManagement.stockIn.table', [
            'data' => $unpaidOnly,
            'routeName' => 'stock-in',
        ])->render();
        $this->assertStringContainsString('verifyDelete(' . $unpaid->id . ',', $unpaidTableHtml);

        $lockedPaginator = new \Illuminate\Pagination\LengthAwarePaginator([$partial, $paid], 2, 25);
        $lockedTableHtml = view('admin::pages.inventoryManagement.stockIn.table', [
            'data' => $lockedPaginator,
            'routeName' => 'stock-in',
        ])->render();
        $this->assertStringNotContainsString('verifyDelete(' . $partial->id . ',', $lockedTableHtml);
        $this->assertStringNotContainsString('verifyDelete(' . $paid->id . ',', $lockedTableHtml);

        // Index listing route: Delete menu entry renders when unpaid exists, and disappears when only partial/paid exist
        $indexHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-list', 'all'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString(",'delete','", $indexHtml);
        $this->assertStringNotContainsString(route('admin-stock-in-list', 'draft'), $indexHtml);

        // Unpaid Stock In can be deleted cleanly
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-delete', $unpaid->id))
            ->assertOk()
            ->assertJsonPath('status', 200);
        $this->assertSoftDeleted('purchases', ['id' => $unpaid->id]);

        // After unpaid is deleted, only partial & paid remain active on index: Delete action must not appear
        $lockedIndexHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-list', 'all'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString(",'delete','", $lockedIndexHtml);

        // Backend also rejects delete & force-delete requests for partially paid and fully paid Stock Ins
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-delete', $partial->id))
            ->assertStatus(422);
        $this->assertNotNull(Purchase::find($partial->id));

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-destroy', $partial->id))
            ->assertStatus(422);
        $this->assertNotNull(Purchase::find($partial->id));

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-delete', $paid->id))
            ->assertStatus(422);
        $this->assertNotNull(Purchase::find($paid->id));

        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-destroy', $paid->id))
            ->assertStatus(422);
        $this->assertNotNull(Purchase::find($paid->id));
    }

    public function test_stock_in_view_page_exposes_tab_title_metadata_for_mdi_tab_bar(): void
    {
        $purchase = $this->createOrderedPurchase(2, 12.50);
        $this->actingAs($this->staff)
            ->postJson(route('admin-stock-in-payment', $purchase->id), [
                'amount' => 10.00,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
            ])
            ->assertOk();

        $expectedTitle = __('stock_in.form.title.view') . ' - ' . $purchase->purchase_number;

        $html = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-view', $purchase->id), ['X-MDI-Partial' => '1'])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-header-name="' . e($expectedTitle) . '"', $html);
        $this->assertStringContainsString(e($expectedTitle), $html);
        $this->assertStringContainsString('<span>' . e(__('stock_in.table.id')) . '</span>', $html);
        $this->assertStringContainsString('<strong>' . $purchase->id . '</strong>', $html);
        $this->assertStringNotContainsString('paymentForm.reference_no', $html);
        $this->assertStringNotContainsString('paymentForm.note', $html);
        $this->assertStringNotContainsString('id="modal_payment_receipt"', $html);
        $this->assertStringNotContainsString(__('stock_in.table.reference_no'), $html);
        $this->assertStringNotContainsString(__('stock_in.payment.ref_no'), $html);
        $this->assertStringNotContainsString(__('stock_in.payment.slip'), $html);
        $this->assertStringNotContainsString('<th>Payment #</th>', $html);

        $indexHtml = $this->actingAs($this->staff)
            ->get(route('admin-stock-in-list', 'all'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('<span>' . e(__('stock_in.table.id')) . '</span>', $indexHtml);
        $this->assertStringContainsString('<strong>' . $purchase->id . '</strong>', $indexHtml);
        $this->assertStringNotContainsString('paymentForm.reference_no', $indexHtml);
        $this->assertStringNotContainsString('paymentForm.note', $indexHtml);
        $this->assertStringNotContainsString('id="modal_index_payment_receipt"', $indexHtml);
    }

    public function test_legacy_stock_ins_migration_handles_orphaned_shop_supplier_user_and_product_ids(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');

        // Re-create purchases tables via the migration with strict FKs on a clean schema
        Schema::dropIfExists('purchase_payments');
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::table('stock_ins', function (Blueprint $table) {
            $table->dropColumn(['purchase_id', 'purchase_receipt_id']);
        });

        // Simulate production where 000001 previously created purchases with non-null shop_id
        $m1 = require database_path('migrations/2026_11_17_000001_create_purchase_stock_in_tables.php');
        $m1->up();

        // Insert a legacy stock_in whose shop_id, supplier_id, and request_by no longer exist
        $orphanId = DB::table('stock_ins')->insertGetId([
            'product_id' => $this->product->id,
            'shop_id' => 999,
            'supplier_id' => 999,
            'request_by' => 999,
            'qty' => 4,
            'status' => 1,
            'remark' => 'Orphaned shop record',
            'created_at' => '2026-11-10 11:58:36',
            'updated_at' => '2026-11-10 11:58:36',
        ]);

        // Also insert a legacy stock_in whose product_id no longer exists
        $orphanProductId = DB::table('stock_ins')->insertGetId([
            'product_id' => 999,
            'shop_id' => $this->shop->id,
            'supplier_id' => $this->supplier->id,
            'request_by' => $this->staff->id,
            'qty' => 2,
            'status' => 1,
            'remark' => 'Orphaned product record',
            'created_at' => '2026-11-10 12:00:00',
            'updated_at' => '2026-11-10 12:00:00',
        ]);

        $m2 = require database_path('migrations/2026_11_17_000002_migrate_legacy_stock_ins_to_purchases.php');
        $m2->up();

        $migrated = DB::table('purchases')->where('reference_no', 'LEGACY-STK-' . $orphanId)->first();
        $this->assertNotNull($migrated);
        $this->assertNull($migrated->shop_id);
        $this->assertNull($migrated->supplier_id);
        $this->assertNull($migrated->created_by);
        $this->assertSame(1, DB::table('purchase_items')->where('purchase_id', $migrated->id)->count());
        $this->assertSame($migrated->id, DB::table('stock_ins')->where('id', $orphanId)->value('purchase_id'));

        // Deleted product row is skipped rather than crashing the migration
        $this->assertNull(DB::table('purchases')->where('reference_no', 'LEGACY-STK-' . $orphanProductId)->first());
    }
}
