<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopProduct;
use App\Services\Tools;
use App\Http\Requests\Admin\ShopRequest;
use App\Http\Requests\Admin\ShopProductRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Throwable;

class ShopController extends Controller
{
    protected $layout = 'admin::pages.shop.';
    private $tools;
    private $table = Shop::class;
    private $routeName = "shop";
    public function __construct(Tools $serTool)
    {
        $this->tools = $serTool;
    }
    private function queryShops(Request $req)
    {
        $status = $req->status ?? 1;
        if ($status !== 'trash') {
            $query = Shop::where('status', $status);
        } else {
            $query = Shop::onlyTrashed();
        }

        if ($req->filled('search')) {
            $search = trim($req->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%' . $search . '%')
                  ->orWhere('nick_name', 'LIKE', '%' . $search . '%')
                  ->orWhere('phone', 'LIKE', '%' . $search . '%')
                  ->orWhere('address', 'LIKE', '%' . $search . '%');
            });
        }

        return $query->orderBy('id', 'desc');
    }

    public function index(Request $req)
    {
        $data['status'] = $req->status;
        $data['routeName'] = $this->routeName;
        if (!$req->status) {
            return redirect()->route('admin-'.$this->routeName.'-list', 1);
        }
        $query = $this->queryShops($req);
        $data['data'] = $query->paginate(50);
        $data['exportUrl'] = route('admin-shop-export', request()->query());
        return view($this->layout . 'index', $data);
    }

    public function report(Request $req)
    {
        $shops = $this->queryShops($req)->get();

        return response()->json([
            'status' => $req->status ?? 1,
            'rows'   => $shops,
        ]);
    }
    public function onCreate()
    {
        $data['id'] = "";
        $data['routeName'] = $this->routeName;
        return view($this->layout . 'store', $data);
    }
    public function onEdit(Request $req)
    {
        $data['id'] = $req->id;
        $data['data'] = Shop::find($req->id);
        $data['routeName'] = $this->routeName;
        return view($this->layout . 'store', $data);
    }
    public function onProduct($id = "")
    {
        $shop = Shop::findOrFail($id);
        $status = request('status');
        $shopProductQuery = $status == 'trash'
            ? ShopProduct::onlyTrashed()
            : ShopProduct::query();

        $shopProducts = $shopProductQuery->with(['product.category', 'product.uom'])
            ->where('shop_id', $shop->id)
            ->where(function ($query) {
                if (request('search')) {
                    $query->whereHas('product', function ($product) {
                        $product->where(function ($p) {
                            $p->where('name', 'LIKE', '%' . request('search') . '%')
                              ->orWhere('code', 'LIKE', '%' . request('search') . '%');
                        });
                    });
                }
            })
            ->where(function ($query) use ($status) {
                if ($status && $status != 'trash') {
                    $query->where('status', $status);
                }
            })
            ->orderBy('id', 'desc')
            ->paginate(50)
            ->withQueryString();

        $data['id'] = $shop->id;
        $data['shop'] = $shop;
        $data['routeName'] = $this->routeName;
        $data['products'] = $shopProducts;
        $data['status'] = $status;

        return view($this->layout . 'product', $data);
    }
    public function onCreateProduct($id = "")
    {
        $shop = Shop::findOrFail($id);
        $shopProducts = ShopProduct::withTrashed()->where('shop_id', $shop->id)->get();
        $attachedProductIds = $shopProducts->pluck('product_id')->filter()->values();

        $data['id'] = $shop->id;
        $data['shop'] = $shop;
        $data['routeName'] = $this->routeName;
        $data['products'] = collect();
        $data['availableProducts'] = Product::with(['category', 'uom'])
            ->where('status', 1)
            ->when($attachedProductIds->count() > 0, function ($query) use ($attachedProductIds) {
                $query->whereNotIn('id', $attachedProductIds);
            })
            ->orderBy('name', 'asc')
            ->take(100)
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'price' => $product->price,
                    'commission' => $product->commission,
                    'image' => $product->image,
                    'uom' => $product->uom?->name,
                    'category' => $product->category?->name,
                ];
            })
            ->values();

        return view($this->layout . 'product-create', $data);
    }
    public function onEditProduct($shopId = "", $shopProductId = "")
    {
        $shop = Shop::findOrFail($shopId);
        $shopProduct = ShopProduct::with(['product.category', 'product.uom'])
            ->where('shop_id', $shop->id)
            ->findOrFail($shopProductId);

        $data['id'] = $shop->id;
        $data['shop'] = $shop;
        $data['routeName'] = $this->routeName;
        $data['availableProducts'] = collect();
        if ($shopProduct->product) {
            $data['availableProducts'] = collect([
                [
                    'id' => $shopProduct->product->id,
                    'code' => $shopProduct->product->code,
                    'name' => $shopProduct->product->name,
                    'price' => $shopProduct->price,
                    'commission' => $shopProduct->commission,
                    'image' => $shopProduct->product->image,
                    'uom' => $shopProduct->product->uom?->name,
                    'category' => $shopProduct->product->category?->name,
                ]
            ]);
        }
        $data['products'] = collect([
            [
                'id' => $shopProduct->id,
                'product_id' => $shopProduct->product_id,
                'product_code' => $shopProduct->product?->code,
                'product_name' => $shopProduct->product?->name,
                'product_image' => $shopProduct->product?->image,
                'product_uom' => $shopProduct->product?->uom?->name,
                'product_category' => $shopProduct->product?->category?->name,
                'price' => $shopProduct->price,
                'point' => $shopProduct->point,
                'max_qty' => $shopProduct->max_qty,
                'commission' => $shopProduct->commission,
                'commission_type' => $shopProduct->commission_type,
                'status' => $shopProduct->status,
            ],
        ]);

        return view($this->layout . 'product-create', $data);
    }
    public function Save(ShopRequest $req, $id = "")
    {
        if ($req->input('save_opt') == 'save_new') {
            return $this->tools->onSave($this->table, $req, $id, $this->routeName, 'back');
        }
        return $this->tools->onSave($this->table, $req, $id, $this->routeName);
    }
    public function saveProduct(ShopProductRequest $req, $id = "")
    {
        $shop = Shop::findOrFail($id);
        $validated = $req->validated();

        DB::beginTransaction();
        try {
            foreach ($validated['products'] as $product) {
                $shopProductId = $product['id'] ?? null;
                if ($shopProductId) {
                    $shopProduct = ShopProduct::where('shop_id', $shop->id)->findOrFail($shopProductId);
                    $shopProduct->update([
                        'product_id' => $product['product_id'],
                        'price' => $product['price'],
                        'point' => $product['point'] ?? null,
                        'max_qty' => $product['max_qty'] ?? null,
                        'commission' => $product['commission'] ?? null,
                        'commission_type' => $product['commission_type'] ?? null,
                        'status' => $product['status'],
                    ]);
                } else {
                    ShopProduct::updateOrCreate(
                        [
                            'shop_id' => $shop->id,
                            'product_id' => $product['product_id'],
                        ],
                        [
                            'price' => $product['price'],
                            'point' => $product['point'] ?? null,
                            'max_qty' => $product['max_qty'] ?? null,
                            'commission' => $product['commission'] ?? null,
                            'commission_type' => $product['commission_type'] ?? null,
                            'status' => $product['status'],
                        ]
                    );
                }
            }

            DB::commit();
            Session::flash('success', __('shop.message.products_saved'));

            return redirect()->route('admin-shop-product', $shop->id);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('shop.message.products_save_failed'));

            return redirect()->back()->withInput();
        }
    }
    public function deleteProduct($shopId = "", $shopProductId = "")
    {
        DB::beginTransaction();
        try {
            ShopProduct::where('shop_id', $shopId)->where('id', $shopProductId)->firstOrFail()->delete();
            DB::commit();
            $message = __('shop.message.delete_success');
            Session::flash('success', $message);

            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('shop.message.delete_failed'));

            return response()->json([
                'message' => 'unsuccess',
                'status' => 404,
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function restoreProduct($shopId = "", $shopProductId = "")
    {
        DB::beginTransaction();
        try {
            ShopProduct::withTrashed()->where('shop_id', $shopId)->where('id', $shopProductId)->firstOrFail()->restore();
            DB::commit();
            $message = __('shop.message.restore_success');
            Session::flash('success', $message);

            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('shop.message.restore_failed'));

            return response()->json([
                'message' => 'unsuccess',
                'status' => 404,
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function destroyProduct($shopId = "", $shopProductId = "")
    {
        DB::beginTransaction();
        try {
            ShopProduct::withTrashed()->where('shop_id', $shopId)->where('id', $shopProductId)->firstOrFail()->forceDelete();
            DB::commit();
            $message = __('shop.message.destroy_success');
            Session::flash('success', $message);

            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('shop.message.destroy_failed'));

            return response()->json([
                'message' => 'unsuccess',
                'status' => 404,
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function updateStatus($id="", $status="")
    {
        return $this->tools->onUpdateStatus($this->table, $id, $status);
    }
    public function restore($id = "")
    {
        return $this->tools->onRestore($this->table, $id);
    }
    public function destroy($id = "")
    {
        $id = $id ?: request('id') ?: request()->input('item.id');

        if ($id && ShopProduct::where('shop_id', $id)->exists()) {
            $message = __('shop.message.cannot_delete_has_products');
            Session::flash('warning', $message);

            return response()->json([
                'message' => 'unsuccess',
                'status' => 200,
                'error' => $message,
            ]);
        }

        if ($id) {
            ShopProduct::withTrashed()->where('shop_id', $id)->forceDelete();
        }

        return $this->tools->onDestroy($this->table, $id);
    }

    public function delete($id = "")
    {
        $id = $id ?: request('id') ?: request()->input('item.id');

        if ($id && ShopProduct::where('shop_id', $id)->exists()) {
            $message = __('shop.message.cannot_delete_has_products');
            Session::flash('warning', $message);

            return response()->json([
                'message' => 'unsuccess',
                'status' => 200,
                'error' => $message,
            ]);
        }

        return $this->tools->onDelete($this->table, $id);
    }

    public function export(Request $req)
    {
        $fileName = 'shops_export_' . date('Y-m-d_H-i-s') . '.csv';
        $shops = $this->queryShops($req)->get();

        $headers = array(
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );

        $columns = array(
            __('global.table.no'),
            __('global.table.name'),
            __('global.table.phone'),
            __('global.table.address'),
            __('global.table.created_at'),
        );

        $callback = function() use($shops, $columns) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM
            fputcsv($file, $columns);

            foreach ($shops as $index => $shop) {
                fputcsv($file, array(
                    $index + 1,
                    $shop->name ?? '',
                    $shop->phone ?? '',
                    $shop->address ?? '',
                    $shop->created_at ? $shop->created_at->format('Y-m-d H:i:s') : '',
                ));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
