<?php
// Render real Blade views for order detail, remaining amount detail, and bulk print with in-memory models.
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);

$request = Illuminate\Http\Request::create($argv[1]);
$app->instance('request', $request);
$locale = $request->query('locale', 'en');
$app->setLocale($locale);

$path = $request->getPathInfo();

$user = new App\Models\User();
$user->id = 1;
$user->name = 'Fixture Admin';
if (!str_starts_with($path, '/admin/order-bulk-print/preview')) {
    auth()->setUser($user);
}

$makeOrder = function (int $id, bool $withLogo) {
    $order = new App\Models\Order();
    $order->forceFill([
        'id' => $id,
        'invoice_number' => sprintf('NO-%04d', $id),
        'order_date' => '2026-10-30 10:00:00',
        'delivery_date' => '2026-10-30',
        'total_price' => 20,
        'paid_amount' => 5,
        'previous_balance' => 0,
        'payment_status' => 'Partial',
    ]);
    $shop = new App\Models\Shop([
        'name' => $withLogo ? 'Logo Shop' : 'Plain Shop',
        'phone' => '012345678',
        'address' => 'Test Address',
        'image' => $withLogo ? '/pos.png' : null,
    ]);
    $order->setRelation('shop', $shop);
    $order->setRelation('customer', new App\Models\Customer(['name' => 'Customer ' . $id, 'phone' => '012345678', 'address' => 'Test Address']));
    $order->setRelation('barber', null);
    $order->setRelation('createdBy', $user = new App\Models\User(['name' => 'Cashier']));
    $order->setRelation('payments', collect());
    $order->setRelation('incomingBalanceTransfers', collect());
    $order->setRelation('completedOutgoingBalanceTransfer', null);

    $detail = new App\Models\OrderDetail(['type' => 'product', 'qty' => 2, 'price' => 10, 'product_discount' => 0]);
    $product = new App\Models\Product(['name' => 'Test Product ' . $id]);
    $product->setRelation('uom', null);
    $detail->setRelation('product', $product);
    $order->setRelation('orderDetails', collect([$detail]));

    return $order;
};

$renderViewFile = function (string $viewPath, array $data) {
    $source = file_get_contents($viewPath);
    $source = preg_replace('/@section\([\'"]title[\'"]\).*?@stop/s', '', $source);
    $source = preg_replace('/^@(extends|section|stop|endsection).*$/m', '', $source);
    $source = preg_replace("/^\s*@include\('admin::shared\.header'.*$/m", '', $source);
    return Illuminate\Support\Facades\Blade::render($source, $data);
};

if (preg_match('#^/admin/order/detail/(\d+)$#', $path, $m)) {
    $withLogo = ((int) $m[1]) === 1;
    $order = $makeOrder((int) $m[1], $withLogo);
    echo $renderViewFile('resources/admin/views/pages/order/detail.blade.php', [
        'order' => $order,
        'routeName' => 'order',
        'paymentRemainingAmount' => 15,
        'invoicePreviousBalance' => 0,
        'canEdit' => false,
        'canAddPayment' => false,
        'canCancel' => false,
        'canReject' => false,
        'latestPaymentRecord' => null,
        'latestPaymentNote' => '',
    ]);
    exit;
}

if (preg_match('#^/admin/remaining-amount/detail/(\d+)$#', $path, $m)) {
    $withLogo = ((int) $m[1]) === 1;
    $order = $makeOrder((int) $m[1], $withLogo);
    echo $renderViewFile('resources/admin/views/pages/remaining_amount/detail.blade.php', [
        'order' => $order,
        'routeName' => 'remaining-amount',
        'invoicePreviousBalance' => 0,
        'canEdit' => false,
        'canAddPayment' => false,
        'canCancel' => false,
        'canReject' => false,
    ]);
    exit;
}

if ($path === '/admin/order-bulk-print') {
    $logoShop = new App\Models\Shop(['name' => 'Logo Shop', 'image' => '/pos.png']);
    $plainShop = new App\Models\Shop(['name' => 'Plain Shop', 'image' => null]);

    $orders = collect([
        (object) [
            'id' => 105,
            'shop' => $logoShop,
            'display_invoice_number' => 'INV-105',
            'display_date' => '2026-10-30',
            'display_shop_name' => 'Logo Shop',
            'display_customer_name' => 'Customer 105',
            'display_created_by' => 'Fixture Admin',
            'display_total_price' => '$100.00',
            'display_payment_status' => 'Pending',
            'display_payment_status_label' => __('order_bulk_print.status.pending'),
        ],
        (object) [
            'id' => 104,
            'shop' => $plainShop,
            'display_invoice_number' => 'INV-104',
            'display_date' => '2026-10-30',
            'display_shop_name' => 'Plain Shop',
            'display_customer_name' => 'Customer 104',
            'display_created_by' => 'Fixture Admin',
            'display_total_price' => '$80.00',
            'display_payment_status' => 'Pending',
            'display_payment_status_label' => __('order_bulk_print.status.pending'),
        ],
    ]);

    echo $renderViewFile('resources/admin/views/pages/order-bulk-print/index.blade.php', [
        'orders' => new Illuminate\Pagination\LengthAwarePaginator($orders, 2, 50, 1, ['path' => $request->url()]),
        'shops' => collect([$logoShop, $plainShop]),
        'creators' => collect([$user]),
        'status' => 'all',
        'paymentStatus' => null,
        'fromDate' => '',
        'toDate' => '',
        'search' => '',
        'maxOrders' => 100,
        'maxDetailRows' => 2000,
    ]);
    exit;
}

if (str_starts_with($path, '/admin/order-bulk-print/preview')) {
    $documentType = $request->query('type', $request->query('document_type', 'invoice'));
    $noLogo = $request->boolean('no_logo', false);
    $orders = collect([44, 43])->map(fn ($id) => $makeOrder($id, !$noLogo));
    $items = $orders->map(fn ($order) => [
        'order' => $order,
        'printLocale' => $locale,
        'invoicePreviousBalance' => 0.0,
        'customerName' => $order->customer->name,
        'customerPhone' => $order->customer->phone,
        'customerAddress' => $order->customer->address,
        'printAreaId' => 'fixture_invoice_' . $order->id,
    ])->all();

    echo $renderViewFile('resources/admin/views/pages/order-bulk-print/preview.blade.php', [
        'items' => $items,
        'orders' => $orders,
        'locale' => $locale,
        'documentType' => $documentType,
        'totalCount' => count($items),
        'consolidatedProducts' => collect(),
        'hasExplicitShowLogo' => $request->has('show_logo'),
        'initialShowLogo' => $request->has('show_logo') ? $request->boolean('show_logo') : true,
    ]);
    exit;
}

http_response_code(404);
echo 'Unknown fixture path: ' . $path;
