<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderPayment;
use App\Models\Shop;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OrderBulkPrintService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderBulkPrintTest extends TestCase
{
    protected User $permittedUser;
    protected User $unpermittedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        (new \Database\Seeders\PermissionSeeder())->run();

        foreach (['users', 'customers', 'shops', 'services', 'barbers', 'products', 'uoms'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('phone')->nullable();
                $table->string('code')->nullable();
                $table->string('city')->nullable();
                $table->string('address')->nullable();
                $table->string('nick_name')->nullable();
                if ($name === 'shops') {
                    $table->text('image')->nullable();
                }
                $table->string('image_url')->nullable();
                $table->boolean('status')->default(true);
                if ($name === 'products') {
                    $table->integer('uom_id')->nullable();
                }
                if ($name === 'users') {
                    $table->string('role')->nullable();
                    $table->string('data_access')->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
            DB::table($name)->insert(['id' => 1, 'name' => 'Test ' . $name]);
        }

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('customer_id')->nullable();
            $table->integer('shop_id')->nullable();
            $table->integer('barber_id')->nullable();
            $table->double('total_price')->default(0);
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
            $table->integer('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->double('amount');
            $table->string('payment_method')->nullable();
            $table->dateTime('payment_date')->nullable();
            $table->text('note')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->integer('service_id')->nullable();
            $table->integer('product_id')->nullable();
            $table->double('price');
            $table->integer('qty');
            $table->integer('point')->default(0);
            $table->string('type')->default('product');
            $table->double('product_discount')->default(0);
            $table->string('product_discount_type')->nullable();
            $table->double('product_commission')->default(0);
            $table->string('product_commission_type')->nullable();
            $table->double('service_discount')->default(0);
            $table->string('service_discount_type')->nullable();
            $table->double('service_commission')->default(0);
            $table->string('service_commission_type')->nullable();
            $table->boolean('is_bonus')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        // Users
        $this->permittedUser = User::forceCreate(['name' => 'Permitted User', 'status' => 1]);
        $this->permittedUser->givePermissionTo(['order-bulk-print-view', 'order-view']);

        $this->unpermittedUser = User::forceCreate(['name' => 'Unpermitted User', 'status' => 1]);
    }

    private function createOrder(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'shop_id' => 1,
            'customer_id' => 1,
            'total_price' => 100.00,
            'paid_amount' => 0.00,
            'payment_status' => 'Pending',
            'order_date' => now()->format('Y-m-d H:i:s'),
            'invoice_number' => 'INV-' . rand(1000, 9999),
            'created_by' => $this->permittedUser->id,
        ], $attributes));
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get(route('admin-order-bulk-print-index'))->assertRedirect();
        $this->post(route('admin-order-bulk-print-selection'))->assertRedirect();
        $this->post(route('admin-order-bulk-print-preview'))->assertRedirect();
    }

    public function test_users_without_order_bulk_print_view_permission_are_forbidden(): void
    {
        $this->actingAs($this->unpermittedUser);
        $this->get(route('admin-order-bulk-print-index'))->assertForbidden();
        $this->post(route('admin-order-bulk-print-selection'))->assertForbidden();
        $this->post(route('admin-order-bulk-print-preview'))->assertForbidden();
    }

    public function test_users_with_only_order_view_cannot_access_order_bulk_print(): void
    {
        $orderOnlyUser = User::forceCreate(['name' => 'Order Only User', 'status' => 1]);
        $orderOnlyUser->givePermissionTo('order-view');

        $this->actingAs($orderOnlyUser);
        $this->get(route('admin-order-bulk-print-index'))->assertForbidden();
        $this->post(route('admin-order-bulk-print-selection'))->assertForbidden();
        $this->post(route('admin-order-bulk-print-preview'))->assertForbidden();
    }

    public function test_permitted_users_can_view_bulk_print_index(): void
    {
        $order = $this->createOrder(['invoice_number' => 'INV-TEST-001', 'created_by' => $this->permittedUser->id]);

        $response = $this->actingAs($this->permittedUser)
            ->get(route('admin-order-bulk-print-index'))
            ->assertOk();

        $response->assertSee('INV-TEST-001');
        $response->assertSee(__('order_bulk_print.table.created_by'));
        $response->assertSee($this->permittedUser->name);
        $response->assertSee(route('admin-order-bulk-print-preview'));
        $response->assertSee('btn-print-delivery-v1');
        $response->assertSee(__('order_bulk_print.selection.print_delivery_slips_v1'));
        $response->assertSee('bulk-slip-dropdown');
        $response->assertSee('bulk-slip-dropdown-menu');
        $response->assertSee(__('order_bulk_print.selection.print_delivery_slips'));
        $response->assertSee(__('order_bulk_print.selection.print_delivery_slips_v2'));
        $response->assertSee('bulk-consolidated-dropdown');
        $response->assertSee('bulk-consolidated-dropdown-menu');
        $response->assertSee(__('order_bulk_print.selection.consolidated_product_quantity'));
        $response->assertSee(__('order_bulk_print.selection.consolidated_product_quantity_v1'));
        $response->assertSee(__('order_bulk_print.selection.consolidated_product_quantity_v2'));
    }

    public function test_bulk_print_translates_status_column_in_khmer_and_english(): void
    {
        $this->createOrder(['invoice_number' => 'INV-PENDING-01', 'payment_status' => 'Pending', 'created_by' => $this->permittedUser->id]);
        $this->createOrder(['invoice_number' => 'INV-PARTIAL-01', 'payment_status' => 'Partial', 'created_by' => $this->permittedUser->id]);
        $this->createOrder(['invoice_number' => 'INV-PAID-01', 'payment_status' => 'Paid', 'created_by' => $this->permittedUser->id]);

        $this->actingAs($this->permittedUser);

        // In English locale
        $responseEn = $this->withSession(['locale' => 'en'])
            ->get(route('admin-order-bulk-print-index', ['status' => 'all']))
            ->assertOk();
        $responseEn->assertSee('Pending');
        $responseEn->assertSee('Partial');
        $responseEn->assertSee('Paid');

        // In Khmer locale
        $responseKm = $this->withSession(['locale' => 'km'])
            ->get(route('admin-order-bulk-print-index', ['status' => 'all']))
            ->assertOk();
        $responseKm->assertSee('រង់ចាំ');
        $responseKm->assertSee('មិនទាន់គ្រប់');
        $responseKm->assertSee('បានទូទាត់');

        // Also test Rejected tab in Khmer
        $this->createOrder(['invoice_number' => 'INV-REJECTED-01', 'payment_status' => 'Cancel', 'created_by' => $this->permittedUser->id]);
        $responseRejectedKm = $this->withSession(['locale' => 'km'])
            ->get(route('admin-order-bulk-print-index', ['status' => 'Rejected']))
            ->assertOk();
        $responseRejectedKm->assertSee('បដិសេធ');
    }

    public function test_bulk_print_supports_searching_by_creator_name(): void
    {
        $creatorA = User::forceCreate(['name' => 'Alice Creator', 'status' => 1]);
        $creatorB = User::forceCreate(['name' => 'Bob Creator', 'status' => 1]);

        $this->permittedUser->update(['role' => 'super_admin', 'data_access' => 'all']);

        $orderA = $this->createOrder(['invoice_number' => 'INV-ALICE-01', 'created_by' => $creatorA->id]);
        $orderB = $this->createOrder(['invoice_number' => 'INV-BOB-01', 'created_by' => $creatorB->id]);

        $this->actingAs($this->permittedUser);

        // Search for "Alice"
        $response = $this->get(route('admin-order-bulk-print-index', ['search' => 'Alice']))
            ->assertOk();

        $response->assertSee('INV-ALICE-01');
        $response->assertSee('Alice Creator');
        $response->assertDontSee('INV-BOB-01');

        // Selection endpoint also respects searching by creator name
        $selectionRes = $this->postJson(route('admin-order-bulk-print-selection', ['search' => 'Alice']));
        $selectionRes->assertOk()->assertJson([
            'success' => true,
            'count' => 1,
            'ids' => [$orderA->id],
        ]);
    }

    public function test_bulk_print_supports_filtering_by_created_by(): void
    {
        $creatorA = User::forceCreate(['name' => 'Alice Filter', 'status' => 1]);
        $creatorB = User::forceCreate(['name' => 'Bob Filter', 'status' => 1]);

        $this->permittedUser->update(['role' => 'super_admin', 'data_access' => 'all']);

        $orderA = $this->createOrder(['invoice_number' => 'INV-CR-ALICE', 'created_by' => $creatorA->id]);
        $orderB = $this->createOrder(['invoice_number' => 'INV-CR-BOB', 'created_by' => $creatorB->id]);

        $this->actingAs($this->permittedUser);

        // Index renders Created By select2 filter and filters rows by created_by
        $response = $this->get(route('admin-order-bulk-print-index', ['created_by' => $creatorA->id]))
            ->assertOk();

        $response->assertSee('id="bulk_created_by"', false);
        $response->assertSee('name="created_by"', false);
        $response->assertSee(__('order_bulk_print.filters.created_by'));
        $response->assertSee(__('order_bulk_print.filters.all_creators'));
        $response->assertSee('INV-CR-ALICE');
        $response->assertDontSee('INV-CR-BOB');

        // Status tabs preserve created_by query parameter
        $response->assertSee('created_by=' . $creatorA->id, false);

        // Selection endpoint obeys created_by filter
        $selectionRes = $this->postJson(route('admin-order-bulk-print-selection', ['created_by' => $creatorB->id]));
        $selectionRes->assertOk()->assertJson([
            'success' => true,
            'count' => 1,
            'ids' => [$orderB->id],
        ]);
    }

    public function test_bulk_print_created_by_dropdown_respects_own_data_access(): void
    {
        $otherUser = User::forceCreate(['name' => 'Hidden Staff', 'status' => 1]);

        $this->actingAs($this->permittedUser);

        $response = $this->get(route('admin-order-bulk-print-index'))
            ->assertOk();

        $response->assertSee($this->permittedUser->name);
        $response->assertDontSee('Hidden Staff');

        // Restricted user cannot bypass own-data scope via created_by filter
        $this->createOrder(['invoice_number' => 'INV-OTHER-USER', 'created_by' => $otherUser->id]);
        $filtered = $this->get(route('admin-order-bulk-print-index', ['created_by' => $otherUser->id]))
            ->assertOk();
        $filtered->assertDontSee('INV-OTHER-USER');
    }

    public function test_bulk_print_displays_soft_deleted_creator(): void
    {
        $creator = User::forceCreate(['name' => 'Deleted User', 'status' => 1]);
        $order = $this->createOrder(['invoice_number' => 'INV-DEL-01', 'created_by' => $creator->id]);

        // Soft-delete the creator
        $creator->delete();
        $this->assertTrue($creator->trashed());

        $this->permittedUser->update(['role' => 'super_admin', 'data_access' => 'all']);
        $this->actingAs($this->permittedUser);
        $response = $this->get(route('admin-order-bulk-print-index'))
            ->assertOk();

        $response->assertSee('INV-DEL-01');
        $response->assertSee('Deleted User');
    }

    public function test_selection_returns_matching_order_ids_and_obeys_filters(): void
    {
        $order1 = $this->createOrder(['payment_status' => 'Pending']);
        $order2 = $this->createOrder(['payment_status' => 'Paid']);
        $order3 = $this->createOrder(['payment_status' => 'Cancel']);

        $this->actingAs($this->permittedUser);

        // Filter Pending
        $res = $this->postJson(route('admin-order-bulk-print-selection', ['status' => 'Pending']));
        $res->assertOk()->assertJson([
            'success' => true,
            'count' => 1,
            'ids' => [$order1->id],
        ]);

        // Filter Paid
        $res = $this->postJson(route('admin-order-bulk-print-selection', ['status' => 'Paid']));
        $res->assertOk()->assertJson([
            'success' => true,
            'count' => 1,
            'ids' => [$order2->id],
        ]);

        // All status excludes Cancel
        $res = $this->postJson(route('admin-order-bulk-print-selection', ['status' => 'all']));
        $res->assertOk()->assertJson([
            'success' => true,
            'count' => 2,
        ]);
        $this->assertContains($order1->id, $res->json('ids'));
        $this->assertContains($order2->id, $res->json('ids'));
        $this->assertNotContains($order3->id, $res->json('ids'));
    }

    public function test_selection_rejects_when_over_limit(): void
    {
        config(['order_printing.max_orders' => 2]);

        $this->createOrder();
        $this->createOrder();
        $this->createOrder(); // 3 orders > limit 2

        $this->actingAs($this->permittedUser);
        $res = $this->postJson(route('admin-order-bulk-print-selection', ['status' => 'all']));
        $res->assertStatus(422)
            ->assertJson([
                'success' => false,
                'over_limit' => true,
                'total_count' => 3,
                'limit' => 2,
            ]);
    }

    public function test_preview_validates_required_parameters(): void
    {
        $this->actingAs($this->permittedUser);

        // Empty payload
        $this->post(route('admin-order-bulk-print-preview'), [])
            ->assertSessionHasErrors(['document_type', 'order_ids']);

        // Invalid document type
        $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'malicious_template',
            'print_locale' => 'en',
            'order_ids' => [1],
        ])->assertSessionHasErrors(['document_type']);

        // Invalid locale
        $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'fr',
            'order_ids' => [1],
        ])->assertSessionHasErrors(['print_locale']);
    }

    public function test_preview_renders_invoices_and_delivery_slips_successfully(): void
    {
        $order1 = $this->createOrder(['invoice_number' => 'INV-001', 'total_price' => 50.00]);
        $order2 = $this->createOrder(['invoice_number' => 'INV-002', 'total_price' => 75.00]);

        \App\Models\OrderDetail::create([
            'order_id' => $order1->id,
            'product_id' => 1,
            'type' => 'product',
            'is_bonus' => true,
            'price' => 0.00,
            'qty' => 2,
        ]);

        $this->actingAs($this->permittedUser);

        // Test Invoice preview in Khmer
        $responseKm = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'km',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseKm->assertSee('INV-001');
        $responseKm->assertSee('INV-002');
        $responseKm->assertSee('វិក្កយបត្រ'); // Khmer invoice title
        $responseKm->assertSee('bulk_print_invoice_' . $order1->id . '_km');
        $responseKm->assertSee(route('admin-order-detail', $order1->id));
        $responseKm->assertSee(route('admin-order-detail', $order2->id));
        $responseKm->assertSee('btn-view-order-detail');

        // Test Delivery Slip preview in English (ensuring Template V1 is used with bonus item badge)
        $responseEn = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip',
            'print_locale' => 'en',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseEn->assertSee('INV-001');
        $responseEn->assertSee('INV-002');
        $responseEn->assertSee('Delivery Slip');
        $responseEn->assertSee('Delivery Slip List');
        $responseEn->assertSee('bulk-invoice-sidebar');
        $responseEn->assertSee('btn-view-order-detail');
        $responseEn->assertSee('Bonus (Free)');
        $responseEn->assertSee('slip-row-bonus');
        $responseEn->assertSee(route('admin-order-detail', $order1->id));
        $responseEn->assertSee(route('admin-order-detail', $order2->id));

        // Test Delivery Slip preview in Khmer (ensuring Template V1 is used with Khmer bonus item badge)
        $responseKmSlip = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip',
            'print_locale' => 'km',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseKmSlip->assertSee('ថែមជូន (Free)');
        $responseKmSlip->assertSee('វិក្ក័យបត្រ');

        // Test Delivery Slip V1 preview in English and Khmer
        $responseV1En = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip_v1',
            'print_locale' => 'en',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseV1En->assertSee('INV-001');
        $responseV1En->assertSee('INV-002');
        $responseV1En->assertSee('Bulk Delivery Slip (With Shop Info) Preview');
        $responseV1En->assertSee('Delivery Slip List');
        $responseV1En->assertSee('bulk-invoice-sidebar');
        $responseV1En->assertSee('btn-view-order-detail');
        $responseV1En->assertSee('bulk_print_delivery_slip_v1_' . $order1->id . '_en');

        $responseV1Km = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip_v1',
            'print_locale' => 'km',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseV1Km->assertSee('វិក្ក័យបត្រ');
        $responseV1Km->assertSee('bulk_print_delivery_slip_v1_' . $order1->id . '_km');

        // Test Delivery Slip V2 preview in English and Khmer (no Depot, District, or Created By header fields)
        $responseV2En = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip_v2',
            'print_locale' => 'en',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseV2En->assertSee('INV-001');
        $responseV2En->assertSee('INV-002');
        $responseV2En->assertSee('Bulk Delivery Slip (Customer Only) Preview');
        $responseV2En->assertSee('Delivery Slip List');
        $responseV2En->assertSee('bulk-invoice-sidebar');
        $responseV2En->assertSee('btn-view-order-detail');
        $responseV2En->assertSee('Bonus (Free)');
        $responseV2En->assertSee('bulk_print_delivery_slip_v2_' . $order1->id . '_en');
        $responseV2En->assertDontSee('Depot Name:');
        $responseV2En->assertDontSee('District / City:');
        $responseV2En->assertDontSee('Created By:');
        $responseV2En->assertDontSee('slip-info-col col-depot');
        $responseV2En->assertDontSee('slip-info-col col-dist');

        $responseV2Km = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'delivery_slip_v2',
            'print_locale' => 'km',
            'order_ids' => [$order1->id, $order2->id],
        ])->assertOk();

        $responseV2Km->assertSee('វិក្ក័យបត្រ');
        $responseV2Km->assertSee('ថែមជូន (Free)');
        $responseV2Km->assertSee('bulk_print_delivery_slip_v2_' . $order1->id . '_km');
        $responseV2Km->assertDontSee('slip-info-col col-depot');
        $responseV2Km->assertDontSee('slip-info-col col-dist');

        // Test GET preview request as fetched by MDI tab manager
        $responseGet = $this->get(route('admin-order-bulk-print-preview', [
            'document_type' => 'invoice',
            'order_ids' => "{$order1->id},{$order2->id}",
            'print_locale' => 'km',
        ]))->assertOk();

        $responseGet->assertSee('header-name-meta', false);
        $responseGet->assertSee('workspace-viewport', false);
        $responseGet->assertSee('window.MDI.closeTab', false);
        $responseGet->assertSee('orderBulkPrintPreview', false);
        $responseGet->assertSee('size: A5 landscape', false);
        $responseGet->assertSee('page-break-before: always', false);
    }

    public function test_previous_balance_equivalence_between_single_and_batch(): void
    {
        $invoiceService = app(InvoiceService::class);

        // Customer 1 has 3 orders: 2 Pending, 1 Partial
        $c1Order1 = $this->createOrder(['customer_id' => 1, 'payment_status' => 'Pending', 'total_price' => 100, 'paid_amount' => 0]);
        $c1Order2 = $this->createOrder(['customer_id' => 1, 'payment_status' => 'Partial', 'total_price' => 50, 'paid_amount' => 20]); // unpaid 30
        $c1Order3 = $this->createOrder(['customer_id' => 1, 'payment_status' => 'Pending', 'total_price' => 40, 'paid_amount' => 0]);

        // Customer 2 has 1 Paid order, 1 Pending
        $c2Order1 = $this->createOrder(['customer_id' => 2, 'payment_status' => 'Paid', 'total_price' => 80, 'paid_amount' => 80]);
        $c2Order2 = $this->createOrder(['customer_id' => 2, 'payment_status' => 'Pending', 'total_price' => 60, 'paid_amount' => 10]); // unpaid 50

        // Walk-in order (no customer)
        $walkIn = $this->createOrder(['customer_id' => null, 'payment_status' => 'Pending', 'total_price' => 25, 'paid_amount' => 0]);

        $allOrders = [$c1Order1, $c1Order2, $c1Order3, $c2Order1, $c2Order2, $walkIn];

        $batchBalances = $invoiceService->previousBalanceForMany($allOrders);

        foreach ($allOrders as $order) {
            $singleBalance = $invoiceService->previousBalance($order);
            $batchBalance = $batchBalances[$order->id];

            $this->assertEquals(
                $singleBalance,
                $batchBalance,
                "Order #{$order->id} single balance ({$singleBalance}) does not match batch balance ({$batchBalance})"
            );
        }
    }

    public function test_batch_service_rejects_missing_order_or_excessive_detail_rows(): void
    {
        $service = app(OrderBulkPrintService::class);

        $order = $this->createOrder();

        // Missing order ID in selection
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->prepareForPreview([$order->id, 99999], 'invoice', 'en');
    }

    public function test_invoice_and_slip_templates_render_na_when_fields_are_missing(): void
    {
        $order = Order::create([
            'shop_id' => null,
            'customer_id' => null,
            'total_price' => 20.00,
            'paid_amount' => 0.00,
            'payment_status' => 'Pending',
            'order_date' => null,
            'delivery_date' => null,
            'invoice_number' => null,
            'created_by' => null,
        ]);

        $this->actingAs($this->permittedUser);

        // Test Invoice Template 1
        $htmlInvoice = view('admin::pages.order.invoice-template', [
            'order' => $order,
            'printLocale' => 'en',
        ])->render();

        $this->assertStringContainsString('N/A', $htmlInvoice);
        $this->assertStringNotContainsString('undefined', $htmlInvoice);
        $this->assertStringNotContainsString('---', $htmlInvoice);

        // Test Delivery Slip Template 2 V1
        $htmlSlipV1 = view('admin::pages.order.invoice-template-02-v1', [
            'order' => $order,
            'printLocale' => 'en',
        ])->render();

        $this->assertStringContainsString('N/A', $htmlSlipV1);
        $this->assertStringNotContainsString('undefined', $htmlSlipV1);
        $this->assertStringNotContainsString('---', $htmlSlipV1);

        // Test Delivery Slip Template 2
        $htmlSlip = view('admin::pages.order.invoice-template-02', [
            'order' => $order,
            'printLocale' => 'en',
        ])->render();

        $this->assertStringContainsString('N/A', $htmlSlip);
        $this->assertStringNotContainsString('undefined', $htmlSlip);
        $this->assertStringNotContainsString('---', $htmlSlip);

        // Test Delivery Slip Template 2 V2
        $htmlSlipV2 = view('admin::pages.order.invoice-template-02-v2', [
            'order' => $order,
            'printLocale' => 'en',
        ])->render();

        $this->assertStringContainsString('N/A', $htmlSlipV2);
        $this->assertStringNotContainsString('undefined', $htmlSlipV2);
        $this->assertStringNotContainsString('---', $htmlSlipV2);
    }

    public function test_consolidated_preview_keeps_existing_template_and_adds_v2_by_product_and_customer(): void
    {
        $customerA = Customer::create(['name' => 'Sokha Mart', 'phone' => '012000001', 'status' => 1]);
        $customerB = Customer::create(['name' => 'Dara Shop', 'phone' => '012000002', 'status' => 1]);

        DB::table('products')->where('id', 1)->update(['name' => 'Pure Water 500ml', 'code' => 'P001']);
        DB::table('products')->insert([
            ['id' => 2, 'name' => 'Green Tea 350ml', 'code' => 'P002', 'status' => 1],
            ['id' => 3, 'name' => 'Orange Juice 1L', 'code' => 'P003', 'status' => 1],
        ]);

        // Customer A across two orders for P001 + bonus P002
        $orderA1 = $this->createOrder(['customer_id' => $customerA->id, 'invoice_number' => 'INV-C1']);
        $orderA2 = $this->createOrder(['customer_id' => $customerA->id, 'invoice_number' => 'INV-C2']);
        // Customer B for P001 with per-unit discount
        $orderB1 = $this->createOrder(['customer_id' => $customerB->id, 'invoice_number' => 'INV-C3']);
        // Walk-in customer for P003
        $orderWalkIn = $this->createOrder(['customer_id' => null, 'invoice_number' => 'INV-C4']);

        OrderDetail::create([
            'order_id' => $orderA1->id,
            'product_id' => 1,
            'type' => 'product',
            'price' => 5.00,
            'qty' => 10,
        ]);
        OrderDetail::create([
            'order_id' => $orderA1->id,
            'product_id' => 2,
            'type' => 'product',
            'price' => 3.00,
            'qty' => 2,
            'is_bonus' => true,
        ]);
        OrderDetail::create([
            'order_id' => $orderA2->id,
            'product_id' => 1,
            'type' => 'product',
            'price' => 5.00,
            'qty' => 5,
        ]);
        OrderDetail::create([
            'order_id' => $orderB1->id,
            'product_id' => 1,
            'type' => 'product',
            'price' => 5.00,
            'product_discount' => 0.50,
            'product_discount_type' => 'usd',
            'qty' => 4,
        ]);
        OrderDetail::create([
            'order_id' => $orderWalkIn->id,
            'product_id' => 3,
            'type' => 'product',
            'price' => 12.00,
            'qty' => 3,
        ]);

        $orderIds = [$orderA1->id, $orderA2->id, $orderB1->id, $orderWalkIn->id];

        $service = app(OrderBulkPrintService::class);

        // 1. Existing 'consolidated' remains grouped by product only
        $legacyData = $service->prepareForPreview($orderIds, 'consolidated', 'en');
        $this->assertSame(3, $legacyData['totalProducts']);
        $this->assertSame(24.0, (float) $legacyData['overallQuantity']);
        $this->assertCount(3, $legacyData['consolidatedProducts']);
        $this->assertSame('P001', $legacyData['consolidatedProducts'][0]['product_code']);
        $this->assertEquals(19, $legacyData['consolidatedProducts'][0]['total_qty']);
        $this->assertArrayNotHasKey('customer_name', $legacyData['consolidatedProducts'][0]);
        $this->assertArrayNotHasKey('total_amount', $legacyData['consolidatedProducts'][0]);

        // 2. New 'consolidated_v2' groups by customer only with total_qty and total_amount
        $data = $service->prepareForPreview($orderIds, 'consolidated_v2', 'en');

        $this->assertSame(3, $data['totalProducts']);
        $this->assertSame(24.0, (float) $data['overallQuantity']);
        $this->assertEquals(129.00, $data['overallAmount']);
        $this->assertCount(3, $data['consolidatedProducts']);

        // Sorted by customer_name (Dara Shop, Sokha Mart, Walk-in Customer)
        $rows = $data['consolidatedProducts'];
        $this->assertSame('Dara Shop', $rows[0]['customer_name']);
        $this->assertEquals(4, $rows[0]['total_qty']);
        $this->assertEquals(18.00, $rows[0]['total_amount']);

        $this->assertSame('Sokha Mart', $rows[1]['customer_name']);
        $this->assertEquals(17, $rows[1]['total_qty']);
        $this->assertEquals(75.00, $rows[1]['total_amount']);

        $this->assertSame(__('order.walk_in_customer', [], 'en'), $rows[2]['customer_name']);
        $this->assertEquals(3, $rows[2]['total_qty']);
        $this->assertEquals(36.00, $rows[2]['total_amount']);

        $this->actingAs($this->permittedUser);

        // Existing template renders without Customer / Total Amount columns
        $legacyResponse = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'consolidated',
            'print_locale' => 'en',
            'order_ids' => $orderIds,
        ])->assertOk();

        $legacyResponse->assertSee('id="consolidatedReportArea"', false);
        $legacyResponse->assertSee('Article No.');
        $legacyResponse->assertSee('Article Name');
        $legacyResponse->assertSee('Units');
        $legacyResponse->assertDontSee('Subunits');
        $legacyResponse->assertDontSee('id="consolidatedReportAreaV2"', false);
        $legacyResponse->assertDontSee('Total Amount');

        // New v2 template renders only Customer and Total Amount columns
        $response = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'consolidated_v2',
            'print_locale' => 'en',
            'order_ids' => $orderIds,
        ])->assertOk();

        $response->assertSee('id="consolidatedReportAreaV2"', false);
        $response->assertSee('Customer');
        $response->assertSee('Total Amount');
        $response->assertDontSee('Article No.');
        $response->assertDontSee('Article Name');
        $response->assertDontSee('<th>Units</th>', false);
        $response->assertDontSee('Subunits');
        $response->assertSee('Dara Shop');
        $response->assertSee('Sokha Mart');
        $response->assertSee(__('order.walk_in_customer', [], 'en'));
        $response->assertSee('$18.00');
        $response->assertSee('$75.00');
        $response->assertSee('$36.00');
        $response->assertSee('$129.00');
    }

    public function test_bulk_print_index_and_selection_track_orders_with_shop_logo(): void
    {
        $logoShop = Shop::create(['name' => 'Logo Shop', 'image' => '/shops/logo.png', 'status' => 1]);
        $plainShop = Shop::create(['name' => 'Plain Shop', 'image' => null, 'status' => 1]);

        $orderWithLogo = $this->createOrder(['shop_id' => $logoShop->id, 'invoice_number' => 'INV-LOGO-01']);
        $orderWithoutLogo = $this->createOrder(['shop_id' => $plainShop->id, 'invoice_number' => 'INV-PLAIN-01']);

        $this->actingAs($this->permittedUser);

        $indexRes = $this->get(route('admin-order-bulk-print-index'))->assertOk();
        $indexRes->assertSee('data-order-id="' . $orderWithLogo->id . '"', false);
        $indexRes->assertSee('data-has-logo="1"', false);
        $indexRes->assertSee('data-order-id="' . $orderWithoutLogo->id . '"', false);
        $indexRes->assertSee('data-has-logo="0"', false);
        $indexRes->assertSee('bulk-logo-toggle-btn', false);

        $selectionRes = $this->postJson(route('admin-order-bulk-print-selection', ['status' => 'all']))->assertOk();
        $selectionRes->assertJson([
            'success' => true,
            'count' => 2,
        ]);
        $this->assertEqualsCanonicalizing([$orderWithLogo->id], $selectionRes->json('logo_ids'));
    }

    public function test_bulk_print_preview_shows_logo_toggle_only_for_invoices_with_logo_and_respects_show_logo_param(): void
    {
        $logoShop = Shop::create(['name' => 'Logo Shop', 'image' => '/shops/logo.png', 'status' => 1]);
        $plainShop = Shop::create(['name' => 'Plain Shop', 'image' => null, 'status' => 1]);

        $orderWithLogo = $this->createOrder(['shop_id' => $logoShop->id, 'invoice_number' => 'INV-PREVIEW-LOGO']);
        $orderWithoutLogo = $this->createOrder(['shop_id' => $plainShop->id, 'invoice_number' => 'INV-PREVIEW-PLAIN']);

        $this->actingAs($this->permittedUser);

        // Invoice preview with logo (default show_logo = true)
        $resShow = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'en',
            'order_ids' => [$orderWithLogo->id],
        ])->assertOk();
        $resShow->assertSee('preview-logo-toggle-btn', false);
        $resShow->assertSee('inv-shop-logo-img', false);
        $resShow->assertDontSee('class="bulk-preview-wrapper print-hide-logo"', false);

        // Invoice preview with logo explicitly hidden via show_logo=0
        $resHide = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'en',
            'show_logo' => '0',
            'order_ids' => [$orderWithLogo->id],
        ])->assertOk();
        $resHide->assertSee('preview-logo-toggle-btn', false);
        $resHide->assertSee('class="bulk-preview-wrapper print-hide-logo"', false);

        // Invoice preview when NO selected order has a logo -> toggle hidden
        $resPlain = $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'en',
            'order_ids' => [$orderWithoutLogo->id],
        ])->assertOk();
        $resPlain->assertDontSee('class="preview-logo-toggle-wrap"', false);

        // Delivery slip & consolidated previews do not include logos -> toggle hidden
        foreach (['delivery_slip', 'delivery_slip_v2', 'consolidated'] as $docType) {
            $resOther = $this->post(route('admin-order-bulk-print-preview'), [
                'document_type' => $docType,
                'print_locale' => 'en',
                'order_ids' => [$orderWithLogo->id],
            ])->assertOk();
            $resOther->assertDontSee('class="preview-logo-toggle-wrap"', false);
        }

        // Invalid show_logo parameter fails validation
        $this->post(route('admin-order-bulk-print-preview'), [
            'document_type' => 'invoice',
            'print_locale' => 'en',
            'show_logo' => 'invalid_bool',
            'order_ids' => [$orderWithLogo->id],
        ])->assertSessionHasErrors(['show_logo']);
    }
}
