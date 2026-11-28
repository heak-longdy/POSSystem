<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow purchases.shop_id to be nullable when legacy stock_ins reference deleted shops.
     */
    protected function makePurchaseShopNullable(): void
    {
        if (!Schema::hasTable('purchases') || !Schema::hasColumn('purchases', 'shop_id')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            $dbName = DB::getDatabaseName();
            $fkNames = DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', 'purchases')
                ->where('COLUMN_NAME', 'shop_id')
                ->whereNotNull('REFERENCED_TABLE_NAME')
                ->pluck('CONSTRAINT_NAME');

            foreach ($fkNames as $fkName) {
                DB::statement("ALTER TABLE `purchases` DROP FOREIGN KEY `{$fkName}`");
            }

            DB::statement('ALTER TABLE `purchases` MODIFY `shop_id` BIGINT UNSIGNED NULL');

            if (Schema::hasTable('shops')) {
                DB::statement('ALTER TABLE `purchases` ADD CONSTRAINT `purchases_shop_id_foreign` FOREIGN KEY (`shop_id`) REFERENCES `shops` (`id`) ON DELETE SET NULL');
            }

            return;
        }

        Schema::table('purchases', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_id')->nullable()->change();
        });
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->makePurchaseShopNullable();

        DB::beginTransaction();

        try {
            $rows = DB::table('stock_ins')
                ->whereNull('deleted_at')
                ->whereNull('purchase_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            if ($rows->isEmpty()) {
                DB::commit();
                return;
            }

            $validShopIds = Schema::hasTable('shops')
                ? DB::table('shops')->pluck('id')->flip()->all()
                : [];
            $validSupplierIds = Schema::hasTable('suppliers')
                ? DB::table('suppliers')->pluck('id')->flip()->all()
                : [];
            $validUserIds = Schema::hasTable('users')
                ? DB::table('users')->pluck('id')->flip()->all()
                : [];
            $validProductIds = Schema::hasTable('products')
                ? DB::table('products')->pluck('id')->flip()->all()
                : [];

            // Group legacy stock ins by supplier, shop, requester, and minute of creation
            $batches = [];
            foreach ($rows as $r) {
                $minute = substr((string) ($r->created_at ?? ''), 0, 16);
                $key = "{$r->supplier_id}_{$r->shop_id}_{$r->request_by}_{$minute}";
                $batches[$key][] = $r;
            }

            $poCounter = 1;

            foreach ($batches as $items) {
                $validItems = array_values(array_filter(
                    $items,
                    fn ($item) => $item->product_id && isset($validProductIds[$item->product_id])
                ));

                if (empty($validItems)) {
                    continue;
                }

                $first = $validItems[0];
                $createdAt = $first->created_at ?: date('Y-m-d H:i:s');
                $updatedAt = $first->updated_at ?: $createdAt;
                $orderDate = substr((string) $createdAt, 0, 10);
                $dateCode = str_replace('-', '', $orderDate);

                do {
                    $seq = $poCounter++;
                    $poNumber = sprintf('PO-%s-%04d', $dateCode, $seq);
                } while (DB::table('purchases')->where('purchase_number', $poNumber)->exists());

                $recCounter = $seq;
                do {
                    $receiptNumber = sprintf('REC-%s-%04d', $dateCode, $recCounter++);
                } while (DB::table('purchase_receipts')->where('receipt_number', $receiptNumber)->exists());

                $subtotal = 0;

                foreach ($validItems as $item) {
                    $product = DB::table('products')->where('id', $item->product_id)->first();
                    $cost = (float) ($product->cost ?? 0);
                    $qty = (float) $item->qty;
                    $subtotal += ($qty * $cost);
                }

                $supplierId = ($first->supplier_id && isset($validSupplierIds[$first->supplier_id]))
                    ? $first->supplier_id
                    : null;
                $shopId = ($first->shop_id && isset($validShopIds[$first->shop_id]))
                    ? $first->shop_id
                    : null;
                $createdBy = ($first->request_by && isset($validUserIds[$first->request_by]))
                    ? $first->request_by
                    : null;

                $purchaseId = DB::table('purchases')->insertGetId([
                    'purchase_number'        => $poNumber,
                    'reference_no'           => 'LEGACY-STK-' . $first->id,
                    'supplier_id'            => $supplierId,
                    'shop_id'                => $shopId,
                    'order_date'             => $orderDate,
                    'expected_delivery_date' => $orderDate,
                    'order_status'           => 'received',
                    'payment_status'         => 'paid',
                    'payment_method'         => 'cash',
                    'subtotal'               => $subtotal,
                    'discount_amount'        => 0.00,
                    'tax_amount'             => 0.00,
                    'shipping_cost'          => 0.00,
                    'total_amount'           => $subtotal,
                    'paid_amount'            => $subtotal,
                    'remark'                 => $first->remark ?: 'Migrated from legacy stock in',
                    'created_by'             => $createdBy,
                    'status'                 => 1,
                    'created_at'             => $createdAt,
                    'updated_at'             => $updatedAt,
                ]);

                $receiptId = DB::table('purchase_receipts')->insertGetId([
                    'purchase_id'        => $purchaseId,
                    'receipt_number'     => $receiptNumber,
                    'reference_no'       => 'LEGACY-STK-' . $first->id,
                    'received_by'        => $createdBy,
                    'received_date'      => $orderDate,
                    'remark'             => 'Historical receipt auto-generated from legacy stock in',
                    'created_at'         => $createdAt,
                    'updated_at'         => $updatedAt,
                ]);

                foreach ($validItems as $item) {
                    $product = DB::table('products')->where('id', $item->product_id)->first();
                    $cost = (float) ($product->cost ?? 0);
                    $qty = (float) $item->qty;
                    $lineSubtotal = $qty * $cost;
                    $itemCreatedAt = $item->created_at ?: $createdAt;
                    $itemUpdatedAt = $item->updated_at ?: $updatedAt;

                    $itemId = DB::table('purchase_items')->insertGetId([
                        'purchase_id'  => $purchaseId,
                        'product_id'   => $item->product_id,
                        'qty'          => $qty,
                        'qty_received' => $qty,
                        'unit_cost'    => $cost,
                        'subtotal'     => $lineSubtotal,
                        'remark'       => $item->remark,
                        'created_at'   => $itemCreatedAt,
                        'updated_at'   => $itemUpdatedAt,
                    ]);

                    DB::table('purchase_receipt_items')->insert([
                        'purchase_receipt_id' => $receiptId,
                        'purchase_item_id'    => $itemId,
                        'product_id'          => $item->product_id,
                        'qty_received'        => $qty,
                        'created_at'          => $itemCreatedAt,
                        'updated_at'          => $itemUpdatedAt,
                    ]);

                    DB::table('stock_ins')
                        ->where('id', $item->id)
                        ->update([
                            'purchase_id'         => $purchaseId,
                            'purchase_receipt_id' => $receiptId,
                        ]);
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::beginTransaction();

        try {
            $legacyPurchases = DB::table('purchases')
                ->where('reference_no', 'like', 'LEGACY-STK-%')
                ->pluck('id');

            if ($legacyPurchases->isNotEmpty()) {
                DB::table('stock_ins')
                    ->whereIn('purchase_id', $legacyPurchases)
                    ->update([
                        'purchase_id'         => null,
                        'purchase_receipt_id' => null,
                    ]);

                DB::table('purchase_receipt_items')
                    ->whereIn('purchase_receipt_id', function ($query) use ($legacyPurchases) {
                        $query->select('id')->from('purchase_receipts')->whereIn('purchase_id', $legacyPurchases);
                    })->delete();

                DB::table('purchase_receipts')->whereIn('purchase_id', $legacyPurchases)->delete();
                DB::table('purchase_items')->whereIn('purchase_id', $legacyPurchases)->delete();
                DB::table('purchases')->whereIn('id', $legacyPurchases)->delete();
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
};
