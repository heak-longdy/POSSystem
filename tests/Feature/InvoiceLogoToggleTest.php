<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InvoiceLogoToggleTest extends TestCase
{
    protected User $user;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        (new \Database\Seeders\PermissionSeeder())->run();

        foreach (['users', 'customers', 'shops', 'services', 'barbers', 'products'] as $name) {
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
                if ($name === 'users') {
                    $table->string('role')->nullable();
                    $table->string('data_access')->nullable();
                }
                $table->boolean('status')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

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
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_balance_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('new_order_id');
            $table->unsignedBigInteger('previous_order_id');
            $table->decimal('transferred_amount', 15, 2);
            $table->string('original_payment_status', 20)->default('Pending');
            $table->dateTime('transferred_at');
            $table->unsignedBigInteger('transferred_by')->nullable();
            $table->string('transfer_status', 20)->default('completed');
            $table->dateTime('reversed_at')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->string('reversal_reason', 500)->nullable();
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('service_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->double('price')->default(0);
            $table->double('unit_price')->nullable();
            $table->integer('qty')->default(1);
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

        $this->user = User::forceCreate([
            'name' => 'Admin Tester',
            'role' => 'super_admin',
            'data_access' => 'all',
            'status' => 1,
        ]);
        $this->user->givePermissionTo(['order-view', 'remaining-amount-view']);

        $this->customer = Customer::create([
            'name' => 'Test Customer',
            'phone' => '012345678',
            'status' => 1,
        ]);
    }

    public function test_invoice_template_supports_show_logo_flag(): void
    {
        $logoShop = Shop::create(['name' => 'Logo Shop', 'image' => '/shops/logo.png', 'status' => 1]);
        $order = Order::create([
            'customer_id' => $this->customer->id,
            'shop_id' => $logoShop->id,
            'invoice_number' => 'INV-TPL-01',
            'total_price' => 50,
            'payment_status' => 'Pending',
            'order_date' => now(),
            'created_by' => $this->user->id,
        ]);
        $order->load(['shop', 'customer', 'orderDetails', 'payments', 'createdBy', 'barber']);

        $htmlDefault = view('admin::pages.order.invoice-template', [
            'order' => $order,
            'printLocale' => 'en',
        ])->render();

        $this->assertStringContainsString('inv-shop-logo-img', $htmlDefault);
        $this->assertStringContainsString('class="pos-invoice-sheet"', $htmlDefault);
        $this->assertStringNotContainsString('class="pos-invoice-sheet inv-logo-hidden"', $htmlDefault);

        $htmlHidden = view('admin::pages.order.invoice-template', [
            'order' => $order,
            'printLocale' => 'en',
            'showLogo' => false,
        ])->render();

        $this->assertStringContainsString('class="pos-invoice-sheet inv-logo-hidden"', $htmlHidden);
    }

    public function test_order_and_remaining_amount_detail_render_logo_toggle_only_when_shop_has_logo(): void
    {
        $logoShop = Shop::create(['name' => 'Logo Shop', 'image' => '/shops/logo.png', 'status' => 1]);
        $plainShop = Shop::create(['name' => 'Plain Shop', 'image' => null, 'status' => 1]);

        $orderWithLogo = Order::create([
            'customer_id' => $this->customer->id,
            'shop_id' => $logoShop->id,
            'invoice_number' => 'INV-DET-LOGO',
            'total_price' => 100,
            'paid_amount' => 20,
            'payment_status' => 'Partial',
            'order_date' => now(),
            'created_by' => $this->user->id,
        ]);

        $orderWithoutLogo = Order::create([
            'customer_id' => $this->customer->id,
            'shop_id' => $plainShop->id,
            'invoice_number' => 'INV-DET-PLAIN',
            'total_price' => 100,
            'paid_amount' => 20,
            'payment_status' => 'Partial',
            'order_date' => now(),
            'created_by' => $this->user->id,
        ]);

        $this->actingAs($this->user);

        // Order Detail
        $orderResWithLogo = $this->get(route('admin-order-detail', $orderWithLogo->id))->assertOk();
        $orderResWithLogo->assertSee('class="print-logo-switch-box"', false);
        $orderResWithLogo->assertSee('class="print-logo-toggle-btn"', false);
        $orderResWithLogo->assertSee('window.$invoiceLogoPreference', false);
        $orderResWithLogo->assertSee('inv-shop-logo-img', false);

        $orderResWithoutLogo = $this->get(route('admin-order-detail', $orderWithoutLogo->id))->assertOk();
        $orderResWithoutLogo->assertDontSee('class="print-logo-switch-box"', false);
        $orderResWithoutLogo->assertDontSee('class="print-logo-toggle-btn"', false);

        // Remaining Amount Detail
        $remResWithLogo = $this->get(route('admin-remaining-amount-detail', $orderWithLogo->id))->assertOk();
        $remResWithLogo->assertSee('class="print-logo-switch-box"', false);
        $remResWithLogo->assertSee('class="print-logo-toggle-btn"', false);
        $remResWithLogo->assertSee('window.$invoiceLogoPreference', false);
        $remResWithLogo->assertSee('inv-shop-logo-img', false);

        $remResWithoutLogo = $this->get(route('admin-remaining-amount-detail', $orderWithoutLogo->id))->assertOk();
        $remResWithoutLogo->assertDontSee('class="print-logo-switch-box"', false);
        $remResWithoutLogo->assertDontSee('class="print-logo-toggle-btn"', false);
    }
}
