<?php

use App\Services\FileManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Admin as Admin;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\DashboardController;

use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ShopController;

use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\RemainingAmountController;
use App\Http\Controllers\Admin\OrderBulkPrintController;

use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\InvoiceSettingController;
use App\Http\Controllers\Admin\AppSettingController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerPaidController;
use App\Http\Controllers\Admin\JobController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\PlacementTypeController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SectorController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\SupplierController;

use App\Http\Controllers\Admin\UomController;

use App\Http\Controllers\Admin\Inventory\StockInController;
use App\Http\Controllers\Admin\Inventory\StockOutController;
use App\Http\Controllers\Admin\Inventory\StockTransferController;
use App\Http\Controllers\Admin\Inventory\StockOnHandController;
use App\Http\Controllers\Admin\Inventory\StockMovementController;
use App\Http\Controllers\Admin\Report\SalesReportController;
use App\Http\Controllers\Admin\Report\OrderTransactionReportController;
use App\Http\Controllers\Admin\Report\InventoryMovementReportController;
use App\Http\Controllers\Admin\Report\StaffExpenseReportController;
use App\Http\Controllers\Admin\Report\OtherIncomeReportController;
use App\Http\Controllers\Admin\Report\CustomerRemainingAmountReportController;
use App\Http\Controllers\Admin\Report\ConsolidatedProductQuantityReportController;
use App\Http\Controllers\Admin\Report\StockOnHandReportController;
use App\Http\Controllers\Admin\Report\IncomeExpenseReportController;
use App\Http\Controllers\Admin\OtherIncomeController;
use App\Http\Controllers\Admin\OtherIncomeCategoryController;
use App\Http\Controllers\Admin\GeneralTransactionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
// Auth

Route::prefix('auth')->group(function () {
    Route::get('/', function () {
        return redirect()->route('admin-login');
    });
    Route::get('/', [UserController::class, 'login'])->name('login');
    Route::get('/forgot', [UserController::class, 'forgotPassword'])->name('forgot-password');
    Route::post('/login/post', [AuthController::class, 'login'])->name('login-post');
    Route::get('/sign-out', [AuthController::class, 'signOut'])->name('sign-out');
});

Route::middleware(['AdminGuard', \App\Http\Middleware\CheckAdminPermission::class])
    ->group(function () {
        Route::get('/', function () {
            return redirect()->route('admin-dashboard');
        })->name('home');

        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        //Service
        // Route::group([
        //     'prefix' => 'service',
        //     'as'     => 'service-'
        // ], function () {
        //     Route::get('list/{status?}', [ServiceController::class, 'index'])->name('list');
        //     Route::get('create/{id?}', [ServiceController::class, 'onCreate'])->name('create');
        //     Route::post('save/{id?}', [ServiceController::class, 'onSave'])->name('save');
        //     Route::match(['get', 'post'], 'status/{id}/{status}', [ServiceController::class, 'onUpdateStatus'])->name('status');
        // });


        CRUD(ProductController::class, 'product');
        Route::get('product/report', [ProductController::class, 'report'])->name('product-report');
        Route::get('report/product/report', [ProductController::class, 'report'])->name('report-product-report');
        CRUD(ShopController::class, 'shop');
        Route::get('shop/report', [ShopController::class, 'report'])->name('shop-report');
        Route::get('report/shop/report', [ShopController::class, 'report'])->name('report-shop-report');
        Route::group([
            'prefix' => 'shop',
            'as'     => 'shop-'
        ], function () {
            Route::get('product/{id}/create', [ShopController::class, 'onCreateProduct'])->name('product-create');
            Route::get('product/{shopId}/edit/{shopProductId}', [ShopController::class, 'onEditProduct'])->name('product-edit');
            Route::post('product/{shopId}/delete/{shopProductId}', [ShopController::class, 'deleteProduct'])->name('product-delete');
            Route::post('product/{shopId}/restore/{shopProductId}', [ShopController::class, 'restoreProduct'])->name('product-restore');
            Route::post('product/{shopId}/destroy/{shopProductId}', [ShopController::class, 'destroyProduct'])->name('product-destroy');
            Route::get('product/{id}', [ShopController::class, 'onProduct'])->name('product');
            Route::post('product/save/{id}', [ShopController::class, 'saveProduct'])->name('product-save');
        });

        // setting
        CRUD(CategoryController::class, 'category');

        CRUD(SupplierController::class, 'supplier');
        Route::get('supplier/report', [SupplierController::class, 'report'])->name('supplier-report');
        Route::get('report/supplier/report', [SupplierController::class, 'report'])->name('report-supplier-report');

        // Obsolete non-POS modules disabled
        // CRUD(PartnerController::class, 'partner');
        // CRUD(SectorController::class, 'sector');
        CRUD(PositionController::class, 'position');
        Route::get('position/report', [PositionController::class, 'report'])->name('position-report');
        Route::get('report/position/report', [PositionController::class, 'report'])->name('report-position-report');
        CRUD(StaffController::class, 'staff');
        Route::get('staff/report', [StaffController::class, 'report'])->name('staff-report');
        Route::get('report/staff/report', [StaffController::class, 'report'])->name('report-staff-report');
        CRUD(UserController::class, 'user');
        Route::post('user/permission/sync', [UserController::class, 'syncPermissionsCatalog'])->name('user-permission-sync');
        Route::get('user/report', [UserController::class, 'report'])->name('user-report');
        Route::get('report/user/report', [UserController::class, 'report'])->name('report-user-report');

        // CRUD(JobController::class, 'internships');
        // CRUD(BlogController::class, 'blog');
        // CRUD(PlacementTypeController::class, 'placement-type');
        // CRUD(TestimonialController::class, 'testimonial');

        CRUD(CustomerController::class, 'customer');
        Route::get('customer/detail/{id}', [CustomerController::class, 'detail'])->name('customer-detail');
        Route::get('customer/report', [CustomerController::class, 'report'])->name('customer-report');
        Route::get('report/customer/report', [CustomerController::class, 'report'])->name('report-customer-report');

        // General Transaction Recording
        Route::group([
            'prefix' => 'general-transaction',
            'as' => 'general-transaction-',
        ], function () {
            Route::get('list/{status?}', [GeneralTransactionController::class, 'index'])->name('list');
            Route::get('create', [GeneralTransactionController::class, 'onCreate'])->name('create');
            Route::get('edit/{id}', [GeneralTransactionController::class, 'onEdit'])->name('edit');
            Route::get('view/{id}', [GeneralTransactionController::class, 'onView'])->name('view');
            Route::post('save/{id?}', [GeneralTransactionController::class, 'Save'])->name('save');
            Route::match(['get', 'post'], 'status/{id}/{status}', [GeneralTransactionController::class, 'updateStatus'])->name('status');
            Route::post('delete/{id}', [GeneralTransactionController::class, 'delete'])->name('delete');
            Route::post('restore/{id}', [GeneralTransactionController::class, 'restore'])->name('restore');
            Route::post('destroy/{id}', [GeneralTransactionController::class, 'destroy'])->name('destroy');
            Route::get('report', [GeneralTransactionController::class, 'report'])->name('report');
        });

        // CRUD(CustomerPaidController::class, 'customer-paid');
        // Route::get('customer-paid/export', [CustomerPaidController::class, 'export'])->name('customer-paid-export');

        // Route::get('/OurService', [SettingController::class, 'indexOurService'])->name('our-service-index');
        // Route::post('/OurService/Save', [SettingController::class, 'onStoreOurService'])->name('our-service-store');

        // Route::get('/aboutUs', [SettingController::class, 'indexAboutUs'])->name('about-us-index');
        // Route::post('/aboutUs/Save', [SettingController::class, 'onStoreAboutUs'])->name('about-us-store');



         //InventoryManagement
        //stockIn
        Route::group([
            'prefix' => 'stock-in',
            'as'     => 'stock-in-'
        ], function () {
            Route::get('list/{status?}', [StockInController::class, 'index'])->name('list');
            Route::get('create', [StockInController::class, 'onCreate'])->name('create');
            Route::get('edit/{id?}', [StockInController::class, 'onEdit'])->name('edit');
            Route::get('view/{id?}', [StockInController::class, 'onView'])->name('view');
            Route::post('save/{id?}', [StockInController::class, 'onSave'])->name('save');
            Route::post('receive/{id}', [StockInController::class, 'receiveGoods'])->name('receive');
            Route::post('full-receive/{id}', [StockInController::class, 'fullReceive'])->name('full-receive');
            Route::post('payment/{id}', [StockInController::class, 'recordPayment'])->name('payment');
            Route::post('update-payment-status/{id}', [StockInController::class, 'updatePaymentStatus'])->name('update-payment-status');
            Route::post('payment/delete/{payment_id}', [StockInController::class, 'deletePayment'])->name('payment-delete');
            Route::get('items/{id}', [StockInController::class, 'getPurchaseItems'])->name('items');
            Route::get('print/{id}', [StockInController::class, 'printInvoice'])->name('print');
            Route::get('products/{shop_id}', [StockInController::class, 'getShopProducts'])->name('products');
            Route::match(['get', 'post'], 'status/{id}/{status}', [StockInController::class, 'updateStatus'])->name('status');
            Route::post('delete/{id?}', [StockInController::class, 'delete'])->name('delete');
            Route::post('restore/{id?}', [StockInController::class, 'restore'])->name('restore');
            Route::post('destroy/{id?}', [StockInController::class, 'destroy'])->name('destroy');
            Route::get('report', [StockInController::class, 'report'])->name('report');
            Route::get('export', [StockInController::class, 'export'])->name('export');
        });
        //stockOut
        Route::group([
            'prefix' => 'stock-out',
            'as'     => 'stock-out-'
        ], function () {
            Route::get('list/{status?}', [StockOutController::class, 'index'])->name('list');
            Route::get('create', [StockOutController::class, 'onCreate'])->name('create');
            Route::get('edit/{id?}', [StockOutController::class, 'onEdit'])->name('edit');
            Route::get('view/{id?}', [StockOutController::class, 'onView'])->name('view');
            Route::post('save/{id?}', [StockOutController::class, 'onSave'])->name('save');
            Route::match(['get', 'post'], 'status/{id}/{status}', [StockOutController::class, 'updateStatus'])->name('status');
            Route::post('delete/{id?}', [StockOutController::class, 'delete'])->name('delete');
            Route::post('restore/{id?}', [StockOutController::class, 'restore'])->name('restore');
            Route::post('destroy/{id?}', [StockOutController::class, 'destroy'])->name('destroy');
            Route::get('report', [StockOutController::class, 'report'])->name('report');
            Route::get('export', [StockOutController::class, 'export'])->name('export');
        });
        //stockTransfer
        Route::group([
            'prefix' => 'stock-transfer',
            'as'     => 'stock-transfer-'
        ], function () {
            Route::get('list/{status?}', [StockTransferController::class, 'index'])->name('list');
            Route::get('create', [StockTransferController::class, 'onCreate'])->name('create');
            Route::get('edit/{id?}', [StockTransferController::class, 'onEdit'])->name('edit');
            Route::get('view/{id?}', [StockTransferController::class, 'onView'])->name('view');
            Route::post('save/{id?}', [StockTransferController::class, 'onSave'])->name('save');
            Route::post('update/{id?}', [StockTransferController::class, 'onUpdate'])->name('update');
            Route::match(['get', 'post'], 'status/{id}/{status}', [StockTransferController::class, 'updateStatus'])->name('status');
            Route::post('delete/{id?}', [StockTransferController::class, 'delete'])->name('delete');
            Route::post('restore/{id?}', [StockTransferController::class, 'restore'])->name('restore');
            Route::post('destroy/{id?}', [StockTransferController::class, 'destroy'])->name('destroy');
            Route::get('report', [StockTransferController::class, 'report'])->name('report');
            Route::get('export', [StockTransferController::class, 'export'])->name('export');
        });
        //stockOnHand
        Route::group([
            'prefix' => 'stock-on-hand',
            'as'     => 'stock-on-hand-'
        ], function () {
            Route::get('list/{status?}', [StockOnHandController::class, 'index'])->name('list');
            Route::get('view/{id?}', [StockOnHandController::class, 'onView'])->name('view');
            Route::get('find/{product_id?}/{shop_id?}', [StockOnHandController::class, 'onFind'])->name('onFind');
            Route::get('report', [StockOnHandController::class, 'report'])->name('report');
            Route::get('export', [StockOnHandController::class, 'export'])->name('export');
        });
        //stockMovement
        Route::group([
            'prefix' => 'stock-movement',
            'as'     => 'stock-movement-'
        ], function () {
            Route::get('list/{status?}', [StockMovementController::class, 'index'])->name('list');
            Route::get('view/{id?}', [StockMovementController::class, 'onView'])->name('view');
            Route::get('report', [StockMovementController::class, 'report'])->name('report');
            Route::get('export', [StockMovementController::class, 'export'])->name('export');
        });

        //Setting
        CRUD(UomController::class, 'uom');
        Route::get('uom/report', [UomController::class, 'report'])->name('uom-report');
        Route::get('report/uom/report', [UomController::class, 'report'])->name('report-uom-report');

        // App Setting
        Route::group([
            'prefix' => 'app-setting',
            'as'     => 'app-setting-',
        ], function () {
            Route::get('list/{status?}', [AppSettingController::class, 'index'])->name('list');
            Route::get('create', [AppSettingController::class, 'onCreate'])->name('create');
            Route::get('edit/{id}', [AppSettingController::class, 'onEdit'])->name('edit');
            Route::get('view/{id}', [AppSettingController::class, 'onView'])->name('view');
            Route::post('save/{id?}', [AppSettingController::class, 'Save'])->name('save');
            Route::match(['get', 'post'], 'status/{id}/{status}', [AppSettingController::class, 'updateStatus'])->name('status');
            Route::post('delete/{id}', [AppSettingController::class, 'delete'])->name('delete');
            Route::post('restore/{id}', [AppSettingController::class, 'restore'])->name('restore');
            Route::post('destroy/{id}', [AppSettingController::class, 'destroy'])->name('destroy');
        });

        //Select
        Route::group([
            'prefix' => 'select',
            'as'     => 'select-'
        ], function () {

            Route::get('product', [Admin\SelectController::class, 'selectProduct'])->name('product-by-shop');
            Route::get('customer', [Admin\SelectController::class, 'selectCustomer'])->name('customer');
            Route::get('supplier', [Admin\SelectController::class, 'selectSupplier'])->name('supplier');

            Route::get('stock-product', [Admin\SelectController::class, 'stockSelectProduct'])->name('stock-product');
            Route::get('stock-shop', [Admin\SelectController::class, 'stockSelectShop'])->name('stock-shop');
            Route::get('shopNotIn', [Admin\SelectController::class, 'stockSelectShopNotInID'])->name('shopNotIn');

            //shopProduct
            Route::get('shop-product', [Admin\SelectController::class, 'selectShopProduct'])->name('shop-product');

            //findProductStock
            Route::get('find-shop-product', [Admin\SelectController::class, 'findShopProduct'])->name('find-shop-product');

            //selectBarber
            Route::get('barber', [Admin\SelectController::class, 'SelectBarber'])->name('barber');

            //selectShop
            Route::get('shop', [Admin\SelectController::class, 'SelectShop'])->name('shop');

            //product
            Route::get('type-product', [Admin\SelectController::class, 'SelectProductSearch'])->name('product');
            //service
            Route::get('type-service', [Admin\SelectController::class, 'SelectServiceSearch'])->name('service');

            //In
            Route::get('shop-in-product', [Admin\SelectController::class, 'productInShop'])->name('shop-in-product');

            //Available Shop Products
            Route::get('available-shop-products', [Admin\SelectController::class, 'selectAvailableShopProducts'])->name('available-shop-products');

            //Position
            Route::get('position', [Admin\SelectController::class, 'SelectPositionSearch'])->name('position');
            //Sector
            // Route::get('sector', [Admin\SelectController::class, 'SelectSectorSearch'])->name('sector');

            //Category
            Route::get('category', [Admin\SelectController::class, 'SelectCategorySearch'])->name('category');

            //UOM
            Route::get('uom', [Admin\SelectController::class, 'SelectUOMSearch'])->name('uom');

            //placement type
            // Route::get('placement-type', [Admin\SelectController::class, 'SelectPlacementTypeSearch'])->name('placement-type');
        });


        // Orders
        Route::group([
            'prefix' => 'order',
            'as'     => 'order-'
        ], function () {
            Route::get('list/{status?}', [OrderController::class, 'index'])->name('list');
            Route::get('create', [OrderController::class, 'onCreate'])->name('create');
            Route::get('preview-previous-balance', [OrderController::class, 'previewPreviousBalance'])->name('preview-previous-balance');
            Route::match(['get', 'post'], 'status/{id}/{status}', [OrderController::class, 'updateStatus'])->name('status');
            Route::get('list-product/{status?}', [OrderController::class, 'product'])->name('list-product');
            Route::get('edit/{id?}', [OrderController::class, 'onEdit'])->name('edit');
            Route::get('detail/{id}', [OrderController::class, 'show'])->name('detail');
            Route::post('save/{id?}', [OrderController::class, 'Save'])->name('save');
            Route::post('delete/{id}', [OrderController::class, 'delete'])->name('delete');
            Route::post('restore/{id}', [OrderController::class, 'restore'])->name('restore');
            Route::post('destroy/{id}', [OrderController::class, 'destroy'])->name('destroy');

            Route::get('report', [OrderController::class, 'report'])->name('report');
            Route::get('payment-details/{id}', [OrderController::class, 'getPaymentDetails'])->name('payment-details');
            Route::post('add-payment/{id}', [OrderController::class, 'addPayment'])->name('add-payment');
            Route::put('update-payment/{paymentId}', [OrderController::class, 'updatePayment'])->name('update-payment');
            Route::delete('delete-payment/{paymentId}', [OrderController::class, 'deletePayment'])->name('delete-payment');
            Route::post('send-payment-reminder/{id}', [OrderController::class, 'sendPaymentReminder'])->name('send-payment-reminder');
            Route::post('cancel/{id}', [OrderController::class, 'cancelOrder'])->name('cancel');
            Route::post('update-payment-status/{id}', [OrderController::class, 'updatePaymentStatus'])->name('update-payment-status');
        });

        // Order Bulk Printing
        Route::group([
            'prefix' => 'order-bulk-print',
            'as'     => 'order-bulk-print-'
        ], function () {
            Route::get('/', [OrderBulkPrintController::class, 'index'])->name('index');
            Route::post('selection', [OrderBulkPrintController::class, 'selection'])->name('selection');
            Route::match(['get', 'post'], 'preview/{document_type?}', [OrderBulkPrintController::class, 'preview'])->name('preview');
        });

        // Remaining Amount Management
        Route::group([
            'prefix' => 'remaining-amount',
            'as'     => 'remaining-amount-'
        ], function () {
            Route::get('list/{status?}', [RemainingAmountController::class, 'index'])->name('list');
            Route::get('create', [RemainingAmountController::class, 'index'])->name('create');
            Route::get('detail/{id}', [RemainingAmountController::class, 'show'])->name('detail');
            Route::get('payment-details/{id}', [RemainingAmountController::class, 'getPaymentDetails'])->name('payment-details');
            Route::post('add-payment/{id}', [RemainingAmountController::class, 'addPayment'])->name('add-payment');
            Route::put('update-payment/{paymentId}', [RemainingAmountController::class, 'updatePayment'])->name('update-payment');
            Route::delete('delete-payment/{paymentId}', [RemainingAmountController::class, 'deletePayment'])->name('delete-payment');
            Route::post('send-reminder/{id}', [RemainingAmountController::class, 'sendPaymentReminder'])->name('send-reminder');
            Route::get('report', [RemainingAmountController::class, 'report'])->name('report');
        });

        //Setting
        Route::group([
            'prefix' => 'setting',
            'as' => 'setting-',
        ], function () {
            Route::get('/data', [SettingController::class, 'index'])->name('setting');
            Route::post('save/{id?}', [SettingController::class, 'store'])->name('save');

            Route::get('/invoice', [InvoiceSettingController::class, 'index'])->name('invoice-index');
            Route::post('/invoice/save', [InvoiceSettingController::class, 'save'])->name('invoice-save');
            Route::post('/invoice/preview', [InvoiceSettingController::class, 'preview'])->name('invoice-preview');
        });

        // Backup & Restore
        Route::prefix('backup')
            ->name('backup-')
            ->group(function () {
                Route::get('/', [BackupController::class, 'index'])->name('index');
                Route::post('/create', [BackupController::class, 'create'])->name('create');
                Route::get('/download/{id}', [BackupController::class, 'download'])->name('download');
                Route::get('/download-cloud', [BackupController::class, 'downloadCloud'])->name('download-cloud');
                Route::post('/upload-cloud/{id}', [BackupController::class, 'uploadToCloud'])->name('upload-cloud');
                Route::post('/restore-upload', [BackupController::class, 'restoreFromUpload'])->name('restore-upload');
                Route::post('/restore-local/{id}', [BackupController::class, 'restoreFromLocal'])->name('restore-local');
                Route::post('/restore-cloud', [BackupController::class, 'restoreFromCloud'])->name('restore-cloud');
                Route::delete('/delete/{id}', [BackupController::class, 'delete'])->name('delete');
                Route::delete('/delete-cloud', [BackupController::class, 'deleteCloud'])->name('delete-cloud');
                Route::post('/settings', [BackupController::class, 'saveSettings'])->name('save-settings');
                Route::post('/test-cloud', [BackupController::class, 'testCloudConnection'])->name('test-cloud');
            });

        //File Manager
        Route::prefix('file-manager')
            ->name('file-manager-')
            ->group(function () {
                Route::get('/index', [FileManager::class, 'index'])->name('index');
                Route::get('/first', [FileManager::class, 'first'])->name('first');
                Route::get('/files', [FileManager::class, 'getFiles'])->name('files');
                Route::get('/folders', [FileManager::class, 'getFolders'])->name('folders');
                Route::post('/upload', [FileManager::class, 'uploadFile'])->name('upload');
                Route::post('/rename-file', [FileManager::class, 'renameFile'])->name('rename-file');
                Route::delete('/delete-file', [FileManager::class, 'deleteFile'])->name('delete-file');

                //folder
                Route::post('/create-folder', [FileManager::class, 'createFolder'])->name('create-folder');
                Route::post('/rename-folder', [FileManager::class, 'renameFolder'])->name('rename-folder');
                Route::delete('/delete-folder', [FileManager::class, 'deleteFolder'])->name('delete-folder');

                //trash bin
                Route::delete('/delete-all', [FileManager::class, 'deleteAll'])->name('delete-all');
                Route::put('/restore-all', [FileManager::class, 'restoreAll'])->name('restore-all');
            });

        // Page
        // Route::group([
        //     'prefix' => 'page',
        //     'as' => 'page-',
        // ], function () {
        //     Route::get('/{type?}', [Admin\PageController::class, 'page'])->name('page');
        //     Route::post('save/{id?}', [Admin\PageController::class, 'onSave'])->name('save');
        // });

        // Contact
        // Route::group([
        //     'prefix' => 'contact',
        //     'as' => 'contact-',
        // ], function () {
        //     Route::get('/{type?}', [Admin\ContactController::class, 'index'])->name('contact');
        //     Route::post('save/{id?}', [Admin\ContactController::class, 'store'])->name('save');
        // });

        // Staff Expense Management
        CRUD(Admin\StaffExpenseController::class, 'staff-expense');
        Route::get('staff-expense/report', [Admin\StaffExpenseController::class, 'report'])->name('staff-expense-report');
        Route::group([
            'prefix' => 'staff-expense',
            'as'     => 'staff-expense-',
        ], function () {
            Route::get('/staff/{staffId}',  [Admin\StaffExpenseController::class, 'staffHistory'])->name('staff-history');
        });

        // Other Income Category Management
        CRUD(OtherIncomeCategoryController::class, 'other-income-category');

        // Other Income Management
        CRUD(OtherIncomeController::class, 'other-income');
        Route::get('other-income/report', [OtherIncomeController::class, 'report'])->name('other-income-report');
        Route::group([
            'prefix' => 'other-income',
            'as'     => 'other-income-',
        ], function () {
            Route::post('{id}/payment', [OtherIncomeController::class, 'storePayment'])->name('store-payment');
            Route::delete('payment/{paymentId}', [OtherIncomeController::class, 'deletePayment'])->name('delete-payment');
            Route::get('details/{id}', [OtherIncomeController::class, 'details'])->name('details');
            Route::get('supplier-history/{supplierId}', [OtherIncomeController::class, 'supplierHistory'])->name('supplier-history');
        });

        // Report Management - Consolidated Product Quantity
        Route::group([
            'prefix' => 'report/consolidated-product-quantity',
            'as' => 'report-consolidated-product-quantity-',
        ], function () {
            Route::get('/', [ConsolidatedProductQuantityReportController::class, 'index'])->name('index');
            Route::get('report', [ConsolidatedProductQuantityReportController::class, 'report'])->name('report');
            Route::get('details', [ConsolidatedProductQuantityReportController::class, 'details'])->name('details');
        });

        // Report Management - Sales Report
        Route::group([
            'prefix' => 'report/sales',
            'as'     => 'report-sales-',
        ], function () {
            Route::get('/', [SalesReportController::class, 'index'])->name('index');
            Route::get('daily', [SalesReportController::class, 'daily'])->name('daily');
            Route::get('monthly', [SalesReportController::class, 'monthly'])->name('monthly');
            Route::get('report', [SalesReportController::class, 'report'])->name('report');
            Route::get('details/{period}', [SalesReportController::class, 'details'])->name('details');
        });

        // Report Management - Order Transaction Report
        // Route::group([
        //     'prefix' => 'report/order-transaction',
        //     'as'     => 'report-order-transaction-',
        // ], function () {
        //     Route::get('/', [OrderTransactionReportController::class, 'index'])->name('index');
        //     Route::get('daily', [OrderTransactionReportController::class, 'daily'])->name('daily');
        //     Route::get('monthly', [OrderTransactionReportController::class, 'monthly'])->name('monthly');
        //     Route::get('report', [OrderTransactionReportController::class, 'report'])->name('report');
        //     Route::get('details/{period}', [OrderTransactionReportController::class, 'details'])->name('details');
        // });

        // Report Management - Inventory Movement Report
        Route::group([
            'prefix' => 'report/inventory-movement',
            'as'     => 'report-inventory-movement-',
        ], function () {
            Route::get('/', [InventoryMovementReportController::class, 'index'])->name('index');
            Route::get('daily', [InventoryMovementReportController::class, 'daily'])->name('daily');
            Route::get('monthly', [InventoryMovementReportController::class, 'monthly'])->name('monthly');
            Route::get('report', [InventoryMovementReportController::class, 'report'])->name('report');
            Route::get('details/{period}', [InventoryMovementReportController::class, 'details'])->name('details');
        });

        // Report Management - Stock On Hand Report
        Route::group([
            'prefix' => 'report/stock-on-hand',
            'as'     => 'report-stock-on-hand-',
        ], function () {
            Route::get('/', [StockOnHandReportController::class, 'index'])->name('index');
            Route::get('report', [StockOnHandReportController::class, 'report'])->name('report');
        });

        // Report Management - Customer Remaining Amount Report
        Route::group([
            'prefix' => 'report/customer-remaining-amount',
            'as' => 'report-customer-remaining-amount-',
        ], function () {
            Route::get('/', [CustomerRemainingAmountReportController::class, 'index'])->name('index');
            Route::get('report', [CustomerRemainingAmountReportController::class, 'report'])->name('report');
            Route::get('details/{customer}', [CustomerRemainingAmountReportController::class, 'show'])
                ->whereNumber('customer')->name('details');
        });

        // Report Management - Staff Expense Report
        Route::group([
            'prefix' => 'report/staff-expense',
            'as'     => 'report-staff-expense-',
        ], function () {
            Route::get('/', [StaffExpenseReportController::class, 'index'])->name('index');
            Route::get('daily', [StaffExpenseReportController::class, 'daily'])->name('daily');
            Route::get('monthly', [StaffExpenseReportController::class, 'monthly'])->name('monthly');
            Route::get('report', [StaffExpenseReportController::class, 'report'])->name('report');
            Route::get('details/{period}', [StaffExpenseReportController::class, 'details'])->name('details');
        });

        // Report Management - Other Income Report
        Route::group([
            'prefix' => 'report/other-income',
            'as'     => 'report-other-income-',
        ], function () {
            Route::get('/', [OtherIncomeReportController::class, 'index'])->name('index');
            Route::get('daily', [OtherIncomeReportController::class, 'daily'])->name('daily');
            Route::get('monthly', [OtherIncomeReportController::class, 'monthly'])->name('monthly');
            Route::get('report', [OtherIncomeReportController::class, 'report'])->name('report');
            Route::get('details/{period}', [OtherIncomeReportController::class, 'details'])->name('details');
        });

        // Report Management - Income and Expense Report
        Route::group([
            'prefix' => 'report/income-expense',
            'as'     => 'report-income-expense-',
        ], function () {
            Route::get('/', [IncomeExpenseReportController::class, 'index'])->name('index');
            Route::get('daily', [IncomeExpenseReportController::class, 'daily'])->name('daily');
            Route::get('monthly', [IncomeExpenseReportController::class, 'monthly'])->name('monthly');
            Route::get('report', [IncomeExpenseReportController::class, 'report'])->name('report');
            Route::get('details/{period}', [IncomeExpenseReportController::class, 'details'])->name('details');
        });
    });


Route::get('clear-cache-s', function () {
    Artisan::call('cache:clear');
    Artisan::call('config:clear');
    return "Cache is cleared";
})->name('clear-cache-s');
Route::get('clear-cache', function () {
    Artisan::call('optimize:clear');
    return "Cache is cleared";
})->name('clear-cache');
