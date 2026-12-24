<?php

use App\Http\Controllers\AttributeController;
use App\Http\Controllers\AttributeValueController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\RekeningController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\SubscribedBillingController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\RewardItemController;
use App\Http\Controllers\DailyAuditController;
use App\Http\Controllers\FrontlinerDepositController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\JadwalController;
use App\Http\Controllers\MenuListController;
use App\Http\Controllers\NseDistribusiController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\SettingAppController;
use App\Http\Controllers\SSOController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockOpnamePeriodController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\MasterSeragamController;
use App\Http\Controllers\ManageUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SuperadminDashboardController;
use App\Http\Controllers\StoreSelectionController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\PointSettingController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\SalesPersonController;
use App\Http\Controllers\DiscountController;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/refresh-csrf', function () {
    return response()->json(['csrf_token' => csrf_token()]);
});

Route::get('/', function () {
    return view('landing');
});

// Redirect ke SSO
Route::get('/sso/login', [SSOController::class, 'redirectToSSO'])->name('sso.login');
// Callback dari SSO
Route::get('/sso/callback', [SSOController::class, 'handleSSOCallback']);
Route::get('/sso/bypass/{id}', [SSOController::class, 'bypassSSO']);

// Pilih toko setelah login (butuh auth, tapi sebelum store.selected)
Route::middleware(['auth'])->group(function () {
    Route::get('/select-store', [StoreSelectionController::class, 'index'])->name('select-store.index');
    Route::post('/select-store/choose', [StoreSelectionController::class, 'choose'])->name('select-store.choose');
});

Route::middleware(['auth', 'store.selected', 'injectUserData'])->group(function () {
    Route::get('/home', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/stock-out', [DashboardController::class, 'stockOut'])->name('dashboard.stockout');
    // Menu Management
    Route::resource('menu', MenuListController::class);
    // Manage Store
    Route::middleware('role.type:SUPERADMIN')->group(function () {
        Route::get('/stores/{store}/summary', [StoreController::class, 'summary'])->name('stores.summary');
        Route::post('/stores/{store}/quick-user', [StoreController::class, 'quickUser'])->name('stores.quick-user');
        Route::post('/stores/{store}/quick-role', [StoreController::class, 'quickRole'])->name('stores.quick-role');
        Route::post('/stores/{id}/restore', [StoreController::class, 'restore'])->name('stores.restore');
        Route::get('/stores/{store}/api-keys', [\App\Http\Controllers\StoreApiKeyController::class, 'index'])->name('stores.api-keys.index');
        Route::post('/stores/{store}/api-keys', [\App\Http\Controllers\StoreApiKeyController::class, 'store'])->name('stores.api-keys.store');
        Route::post('/stores/api-keys/{id}/toggle', [\App\Http\Controllers\StoreApiKeyController::class, 'toggle'])->name('stores.api-keys.toggle');
        Route::delete('/stores/api-keys/{id}', [\App\Http\Controllers\StoreApiKeyController::class, 'destroy'])->name('stores.api-keys.destroy');
        Route::resource('stores', StoreController::class)->except(['create', 'show']);
    });

    // SaaS Billing (SUPERADMIN only)
    Route::middleware('role.type:SUPERADMIN')->group(function () {
        Route::get('/subscribed-billing', [SubscribedBillingController::class, 'index'])->name('subscribed-billing.index');
        Route::get('/subscribed-billing/{store}', [SubscribedBillingController::class, 'show'])->name('subscribed-billing.show');
        Route::put('/subscribed-billing/{store}/subscription', [SubscribedBillingController::class, 'updateSubscription'])->name('subscribed-billing.update-subscription');
        Route::post('/subscribed-billing/invoice', [SubscribedBillingController::class, 'storeInvoice'])->name('subscribed-billing.store-invoice');
        Route::post('/subscribed-billing/payment', [SubscribedBillingController::class, 'storePayment'])->name('subscribed-billing.store-payment');

        // Superadmin Custom Pages
        Route::prefix('superadmin')->name('superadmin.')->group(function () {
            Route::get('/impersonate/{store}', [SuperadminDashboardController::class, 'impersonate'])->name('impersonate');
            Route::get('/stop-impersonate', [SuperadminDashboardController::class, 'stopImpersonate'])->name('stop-impersonate');
            Route::get('/activity-logs', [SuperadminDashboardController::class, 'activityLogs'])->name('activity-logs');
        });
    });

    // Consolidated Reports (Accessible by SUPERADMIN or Users with > 1 Store)
    Route::prefix('superadmin')->name('superadmin.')->group(function () {
        Route::get('/consolidated-reports', [SuperadminDashboardController::class, 'consolidatedReports'])->name('consolidated-reports');
        Route::post('/consolidated-reports/laba-rugi', [SuperadminDashboardController::class, 'getConsolidatedLabaRugi'])->name('consolidated-reports.laba-rugi');
        Route::post('/consolidated-reports/stok-kritis', [SuperadminDashboardController::class, 'getConsolidatedStokKritis'])->name('consolidated-reports.stok-kritis');
    });


    // Manage User
    Route::controller(ManageUserController::class)->prefix('manage-users')->name('manage-users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{user}/edit', 'edit')->name('edit');
        Route::put('/{user}', 'update')->name('update');
        Route::delete('/{user}', 'destroy')->name('destroy');
    });

    // Role Management
    Route::controller(SettingAppController::class)->group(function () {
        Route::get('/role', 'index')->name('role.index');
        Route::post('/roles', 'store')->name('role.store');
        Route::get('/roles/view/{id}', 'showrole')->name('role.show');

        Route::get('/pegawai/search', 'search')->name('pegawai.search');


        Route::delete('/roles/delete/{id}', 'destroyrole')->name('role.delete');
        Route::post('/role/set-session', 'setSessionRole')->name('role.setsession');
        // Route::post('/role/set-session-divisi', 'setSessionDivisi')->name('role.setsessiondivisi');

        Route::post('/roleuser/store', 'storeroleuser')->name('roleuser.store');
        Route::post('/menuuser/store', 'storemenuuser')->name('menuuser.store');
    });
    Route::prefix('settings')->group(function () {
        Route::resource('attributes', AttributeController::class)->except(['create', 'edit', 'show']);
        Route::resource('expense-categories', ExpenseCategoryController::class)->except(['create', 'show']);
        Route::resource('rekening', RekeningController::class)->except(['create', 'show']);
        Route::resource('vendors', VendorController::class)->except(['create', 'show']);
        Route::get('tenants/activity-logs', [TenantController::class, 'activityLogs'])->name('tenants.logs');
        Route::resource('tenants', TenantController::class)->except(['create', 'show']);
        Route::resource('sales-persons', SalesPersonController::class);
        Route::post('discounts/quick-presets', [DiscountController::class, 'updateQuickPresets'])->name('discounts.quick-presets');
        Route::resource('discounts', DiscountController::class);
        // Customer Custom Fields Management
        Route::get('/customers/custom-fields', [CustomerController::class, 'customFieldsIndex'])->name('customers.custom-fields.index');
        Route::post('/customers/custom-fields', [CustomerController::class, 'customFieldsStore'])->name('customers.custom-fields.store');
        Route::put('/customers/custom-fields/{field}', [CustomerController::class, 'customFieldsUpdate'])->name('customers.custom-fields.update');
        Route::delete('/customers/custom-fields/{field}', [CustomerController::class, 'customFieldsDestroy'])->name('customers.custom-fields.destroy');

        Route::resource('customers', CustomerController::class);
        Route::get('/debts', [CustomerController::class, 'debtsIndex'])->name('customers.debts.index');
        Route::post('/debts/pay-collective', [CustomerController::class, 'payCollective'])->name('customers.debts.pay-collective');
        
        // Loyalty Points Settings
        Route::get('/points', [PointSettingController::class, 'index'])->name('settings.points');
        Route::post('/points', [PointSettingController::class, 'update'])->name('settings.points.update');
        
        // APK Update Settings
        Route::get('/app-version', [\App\Http\Controllers\AppVersionController::class, 'index'])->name('settings.app-version');
        Route::post('/app-version', [\App\Http\Controllers\AppVersionController::class, 'update'])->name('settings.app-version.update');

        Route::resource('rewards', RewardItemController::class)->except(['create', 'edit', 'show']);
        
        // QR Code Generator
        Route::get('/qr-generator', [\App\Http\Controllers\CustomerSelfServiceController::class, 'generateQrCode'])->name('settings.qr-generator');
        Route::post('/qr-generator', [\App\Http\Controllers\CustomerSelfServiceController::class, 'storeQrCode'])->name('settings.qr-generator.store');
        Route::get('/qr-generator/image/{id}', [\App\Http\Controllers\CustomerSelfServiceController::class, 'showQrCodeImage'])->name('settings.qr-generator.image');
        Route::get('/qr-generator/download/{id}', [\App\Http\Controllers\CustomerSelfServiceController::class, 'downloadQrCode'])->name('settings.qr-generator.download');
        Route::delete('/qr-generator/{id}', [\App\Http\Controllers\CustomerSelfServiceController::class, 'deleteQrCode'])->name('settings.qr-generator.delete');
    });

    // Member Loyalty Management
    Route::get('/members/export', [MemberController::class, 'export'])->name('members.export');
    Route::resource('members', MemberController::class);
    Route::get('/members/{member}/history', [MemberController::class, 'history'])->name('members.history');
    Route::post('/members/{member}/adjust-points', [MemberController::class, 'adjustPoints'])->name('members.adjust-points');
    // routes/web.php
    Route::prefix('settings/attribute-nilai')->group(function () {
        Route::get('/', [AttributeValueController::class, 'index'])->name('attribute-nilai.index');
        Route::post('/', [AttributeValueController::class, 'store'])->name('attribute-nilai.store');
        Route::put('/{attributeValue}', [AttributeValueController::class, 'update'])->name('attribute-nilai.update');
        Route::delete('/{attributeValue}', [AttributeValueController::class, 'destroy'])->name('attribute-nilai.destroy');
    });
    Route::get('/produk/datatables', [ProdukController::class, 'datatables'])->name('produk.datatables');
    Route::get('/produk/import/template', [ProdukController::class, 'downloadTemplate'])->name('produk.import.template');
    Route::post('/produk/import/proses', [ProdukController::class, 'importProses'])->name('produk.import.proses');
    Route::get('/produk/import/template-stok', [ProdukController::class, 'downloadStockTemplate'])->name('produk.import.template-stok');
    Route::post('/produk/import/proses-stok', [ProdukController::class, 'importStockProses'])->name('produk.import.proses-stok');
    Route::post('/produk/bulk-destroy', [ProdukController::class, 'bulkDestroy'])->name('produk.bulk-destroy');
    Route::resource('produk', ProdukController::class);
    Route::resource('kategori-produk', ProductCategoryController::class);
    Route::get('/kategori-produk/{category}/products', [ProductCategoryController::class, 'getProducts'])->name('kategori-produk.products');
    Route::post('/kategori-produk/{category}/move-products', [ProductCategoryController::class, 'moveProducts'])->name('kategori-produk.move-products');
    Route::post('/kategori-produk/{category}/delete-products', [ProductCategoryController::class, 'deleteProducts'])->name('kategori-produk.delete-products');

    // Biaya Operasional
    Route::get('/expenses/datatables', [ExpenseController::class, 'datatables'])->name('expenses.datatables');
    Route::post('/expenses/{expense}/pay', [ExpenseController::class, 'pay'])->name('expenses.pay');
    Route::resource('expenses', ExpenseController::class)->except(['create']);

    Route::get('produk/{product}/variants/{variant}', [ProdukController::class, 'showVariantDetail'])->name('produk.variants.detail');
    Route::post('produk/{product}/variants/{variant}/adjust-stock', [ProdukController::class, 'adjustStock'])->name('produk.variants.adjust-stock');
    Route::delete('produk/variants/{variant}', [ProdukController::class, 'destroyVariant'])->name('produk.variants.destroy');
    Route::put('/produk/variant/update-harga', [ProdukController::class, 'updateHarga'])->name('produk.variants.updateHarga');
    Route::put('/produk/variant/update', [ProdukController::class, 'updateVariant'])->name('produk.variants.update');
    Route::post('/produk/variant/store', [ProdukController::class, 'storeVariant'])->name('produk.variants.store');
    Route::get('/barcode/image/{barcode}', [ProdukController::class, 'barcodeImage'])->name('barcode.image');
    Route::get('/barcode/download/{barcode}', [ProdukController::class, 'barcodeDownload'])->name('barcode.download');
    Route::get('/barcode/label/40x30/{variant}/{isShowPrice?}', [ProdukController::class, 'downloadLabel40x30'])->name('barcode.label.40x30');
    Route::get('/produk/variants/{variant}/generate-barcode', [ProdukController::class, 'generateBarcode'])->name('produk.variant.generate-barcode');
    Route::get('/product/search', [ProdukController::class, 'searchProduct'])->name('produk.search');
    Route::post('/produk/barcode/add/{variant}', [ProdukController::class, 'addBarcodeToVariant'])->name('produk.barcode.add');
    Route::post('/produk/barcode/toggle/{barcode}', [ProdukController::class, 'toggleBarcodeStatus'])->name('produk.barcode.toggle');
    Route::delete('/produk/barcode/{barcode}', [ProdukController::class, 'deleteBarcode'])->name('produk.barcode.delete');


    // purchase orders
    Route::middleware('role.type:ADMIN,WAREHOUSE')->prefix('purchase-orders')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('po.index');
        Route::get('/create', [PurchaseOrderController::class, 'create'])->name('po.create');
        Route::post('/', [PurchaseOrderController::class, 'store'])->name('po.store');

        Route::post('/{po}/submit', [PurchaseOrderController::class, 'submit'])->name('po.submit');
        Route::delete('/{po}', [PurchaseOrderController::class, 'destroy'])->name('po.destroy');
        // Route::post('/{po}/approve', [PurchaseOrderController::class, 'approve'])->name('po.approve');
        // Route::post('/{po}/reject', [PurchaseOrderController::class, 'reject'])->name('po.reject');
    });
    Route::middleware('role.type:ADMIN,WAREHOUSE')->prefix('goods-receipts')->group(function () {
        Route::get('/{po}', [GoodsReceiptController::class, 'create'])->name('gr.create');
        Route::post('/', [GoodsReceiptController::class, 'store'])->name('gr.store');
        Route::delete('/{gr}', [GoodsReceiptController::class, 'destroy'])->name('gr.destroy');
        Route::get('/{gr}/download-barcodes', [GoodsReceiptController::class, 'downloadBarcodes'])->name('gr.downloadBarcodes');
    });




    // F&B Ingredient & Recipe Management Module Routes
    Route::resource('ingredients', \App\Http\Controllers\IngredientController::class)->except(['show']);
    Route::post('ingredients/{ingredient}/conversions', [\App\Http\Controllers\IngredientController::class, 'storeConversion'])->name('ingredients.conversions.store');
    Route::delete('ingredients/conversions/{conversion}', [\App\Http\Controllers\IngredientController::class, 'destroyConversion'])->name('ingredients.conversions.destroy');

    Route::resource('recipes', \App\Http\Controllers\RecipeController::class)->only(['index']);
    Route::get('recipes/{product}/manage', [\App\Http\Controllers\RecipeController::class, 'manage'])->name('recipes.manage');
    Route::post('recipes/{product}/save', [\App\Http\Controllers\RecipeController::class, 'save'])->name('recipes.save');

    Route::prefix('ingredient-stocks')->name('ingredient-stocks.')->group(function () {
        Route::get('/', [\App\Http\Controllers\IngredientStockController::class, 'index'])->name('index');
        Route::get('/transfer', [\App\Http\Controllers\IngredientStockController::class, 'transferForm'])->name('transfer');
        Route::post('/transfer', [\App\Http\Controllers\IngredientStockController::class, 'transfer'])->name('transfer.store');
        Route::get('/adjust', [\App\Http\Controllers\IngredientStockController::class, 'adjustForm'])->name('adjust');
        Route::post('/adjust', [\App\Http\Controllers\IngredientStockController::class, 'adjust'])->name('adjust.store');
        Route::post('/stock-in', [\App\Http\Controllers\IngredientStockController::class, 'stockIn'])->name('stock-in');
        Route::get('/report', [\App\Http\Controllers\IngredientStockController::class, 'report'])->name('report');
    });

    // Stock Transfer Routes
    Route::prefix('stock-transfers')->group(function () {
        Route::get('/', [StockTransferController::class, 'index'])->name('stock-transfers.index');
        Route::get('/create', [StockTransferController::class, 'create'])->name('stock-transfers.create')->middleware('role.type:STORE,ADMIN');
        Route::post('/', [StockTransferController::class, 'store'])->name('stock-transfers.store');
        Route::get('/{stockTransfer}', [StockTransferController::class, 'show'])->name('stock-transfers.show');

        Route::put('{stockTransfer}/update', [StockTransferController::class, 'updateStatus'])->name('stock-transfers.update-status');

        Route::put('{stockTransfer}/approve', [StockTransferController::class, 'approve'])->name('stock-transfers.approve');
        Route::put('{stockTransfer}/reject', [StockTransferController::class, 'reject'])->name('stock-transfers.reject');
        Route::put('{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');

        Route::put('{stockTransfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive');
        Route::put('{stockTransfer}/rollback', [StockTransferController::class, 'rollback'])->name('stock-transfers.rollback');
    });

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/product', [PosController::class, 'findProduct'])->name('pos.find-product');
    Route::get('/pos/menu-availability', [PosController::class, 'apiGetMenuAvailability'])->name('pos.menu-availability');
    Route::post('/pos/menu-availability/update', [PosController::class, 'apiUpdateMenuAvailability'])->name('pos.menu-availability.update');
    Route::post('/pos/menu-availability/reset-all', [PosController::class, 'apiResetAllMenuAvailability'])->name('pos.menu-availability.reset-all');
    Route::post('/pos/menu-availability/tenant-toggle', [PosController::class, 'apiSetTenantMenuAvailability'])->name('pos.menu-availability.tenant-toggle');
    Route::get('/pos/service-orders', [PosController::class, 'apiServiceOrders'])->name('pos.service-orders');
    Route::get('/pos/staff', [PosController::class, 'apiStaff'])->name('pos.staff');
    Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
    Route::post('/pos/qris/generate', [\App\Http\Controllers\Api\MidtransApiController::class, 'generateQris'])->name('pos.qris.generate');
    Route::get('/pos/qris/status/{orderId}', [\App\Http\Controllers\Api\MidtransApiController::class, 'checkStatus'])->name('pos.qris.status');
    Route::get('/sales', [PosController::class, 'sales'])->name('pos.sales');
    Route::get('/sales/datatables', [PosController::class, 'datatable'])->name('sales.datatables');
    Route::get('/sales/{sale}', [PosController::class, 'show'])->name('sales.show');
    Route::post('/sales/{sale}/pay-debt', [PosController::class, 'payDebt'])->name('sales.pay-debt');
    Route::post('/sales/{sale}/void', [PosController::class, 'void'])->name('sales.void');
    Route::post('/sales/{sale}/void-item', [PosController::class, 'voidItem'])->name('sales.void-item');
    Route::post('/sales/{sale}/refund', [PosController::class, 'refund'])->name('sales.refund');
    Route::post('/sales/{sale}/exchange', [PosController::class, 'exchange'])->name('sales.exchange');
    Route::post('/sales/{sale}/print', [PosController::class, 'printThermal'])->name('sales.print-thermal');
    Route::get('/datasales/receiptdata/{id}', [PosController::class, 'printReceipt'])->name('sales.print-receipt');
    Route::get('/sales/{id}/receipt', [PosController::class, 'showReceipt'])->name('sales.receipt');
    // RawBT plain-text endpoint – mirip CI3 showticketprint (Android + PC)
    Route::post('/sales/{id}/showticketprint', [PosController::class, 'showticketprint'])->name('sales.showticketprint');
    // RawBT JSON API – untuk desktop WebPrint (backup)
    Route::get('/sales/{id}/rawbt/{paper?}', [PosController::class, 'printRawbt'])->name('sales.rawbt')
        ->where('paper', '58mm|80mm');
    // RawBT halaman redirect – untuk Android/mobile (backup)
    Route::get('/sales/{id}/rawbt-print/{paper?}', [PosController::class, 'printRawbtPage'])->name('sales.rawbt-print')
        ->where('paper', '58mm|80mm');

    // Sesi Kasir & Rekonsiliasi Kas (Cash Register / Shift)
    Route::prefix('cash-registers')->name('cash-registers.')->group(function () {
        Route::get('/status', [CashRegisterController::class, 'status'])->name('status');
        Route::post('/open', [CashRegisterController::class, 'open'])->name('open');
        Route::get('/summary', [CashRegisterController::class, 'summary'])->name('summary');
        Route::get('/receipt-report', [CashRegisterController::class, 'printReport'])->name('receipt-report');
        Route::post('/movement', [CashRegisterController::class, 'cashMovement'])->name('movement');
        Route::post('/close', [CashRegisterController::class, 'close'])->name('close');
        Route::get('/print/{id}', [CashRegisterController::class, 'printSummary'])->name('print');
        Route::get('/preview/{id}', [CashRegisterController::class, 'preview'])->name('preview');
        Route::get('/', [CashRegisterController::class, 'index'])->name('index');
        Route::get('/datatables', [CashRegisterController::class, 'datatables'])->name('datatables');
        Route::get('/{id}', [CashRegisterController::class, 'show'])->name('show');
    });

    // Kitchen Display System (KDS)
    Route::middleware('addon:kds')->group(function () {
        Route::get('/kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
        Route::get('/kitchen/orders', [KitchenController::class, 'orders'])->name('kitchen.orders');
        Route::post('/kitchen/orders/{id}/ready', [KitchenController::class, 'markItemReady'])->name('kitchen.orders.ready');
        Route::post('/kitchen/sales/{id}/ready', [KitchenController::class, 'markSaleReady'])->name('kitchen.sales.ready');
    });


    Route::prefix('nse/distribusi')->group(function () {
        Route::get('/', [NseDistribusiController::class, 'index'])->name('nse.distribusi.index');
        Route::get('/list', [NseDistribusiController::class, 'listSiswaBelumAmbilSeragam'])->name('nse.distribusi.list-siswa');
        Route::post('/load-siswa', [NseDistribusiController::class, 'loadSiswa']);
        Route::post('/search-siswa', [NseDistribusiController::class, 'searchSiswa']);
        Route::post('/scan-barang', [NseDistribusiController::class, 'scanBarang']);
        Route::post('/confirm-item', [NseDistribusiController::class, 'confirmItem']);
        Route::post('/keep-item', [NseDistribusiController::class, 'keepItem'])->name('nse.distribusi.keep-item');
        Route::delete('/delete-item/{id}', [NseDistribusiController::class, 'deleteItem']);
        Route::post('/checkout', [NseDistribusiController::class, 'checkoutDistribusi']);
        Route::get('/cetak/{id}/{method}', [NseDistribusiController::class, 'cetakpdf'])->name('nse.distribusi.cetak');
        Route::post('/finish', [NseDistribusiController::class, 'finishDistribusi'])->name('nse.distribusi.finish');

        Route::post('/jadwal/aktif', [NseDistribusiController::class, 'jadwalAktif'])->name('nse.distribusi.jadwal-aktif');
        Route::post('/jadwal/book', [NseDistribusiController::class, 'jadwalBook'])->name('nse.distribusi.jadwal-book');
        Route::get('/export_excel', [NseDistribusiController::class, 'exportSiswaBelumAmbilSeragam']);
    });
    Route::resource('nse/seragam', MasterSeragamController::class);


    Route::resource('stock-opname-periods', StockOpnamePeriodController::class);
    Route::post('stock-opname-periods/{stockOpnamePeriod}/close', [StockOpnamePeriodController::class, 'close'])->name('stock-opname-periods.close');
    Route::post('stock-opname-periods/{stockOpnamePeriod}/open', [StockOpnamePeriodController::class, 'open'])->name('stock-opname-periods.open');
    Route::get('stock-opnames/create/{period}', [StockOpnameController::class, 'create'])->name('stock-opnames.create');
    Route::post('stock-opnames/{period}', [StockOpnameController::class, 'store'])->name('stock-opnames.store');
    Route::get('stock-opnames/{stockOpname}/edit', [StockOpnameController::class, 'edit'])->name('stock-opnames.edit');
    Route::put('stock-opnames/{stockOpnameItem}', [StockOpnameController::class, 'update'])->name('stock-opnames.update');
    Route::get('stock-opnames/{stockOpname}', [StockOpnameController::class, 'show'])->name('stock-opnames.show');
    Route::post('stock-opnames/{stockOpname}/approve', [StockOpnameController::class, 'approve'])->name('stock-opnames.approve');
    Route::post('stock-opnames/{stockOpname}/cancel', [StockOpnameController::class, 'cancel'])->name('stock-opnames.cancel');

    Route::prefix('stock-adjustments')->group(function () {
        Route::get('/', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
        Route::get('/hist_posted', [StockAdjustmentController::class, 'historyPosted'])->name('stock-adjustments.history-posted');
        Route::get('{stockAdjustment}', [StockAdjustmentController::class, 'show'])->name('stock-adjustments.show');
        Route::post('{stockAdjustment}/post', [StockAdjustmentController::class, 'post'])->name('stock-adjustments.post');
        Route::put('{stockAdjustmentItem}/update-item-cost', [StockAdjustmentController::class, 'updateItemCost'])->name('stock-adjustments.update-item-cost');
    });

    Route::prefix('audits')->name('audits.')->group(function () {
        Route::get('/', [DailyAuditController::class, 'index'])->name('index');
        Route::get('/create', [DailyAuditController::class, 'create'])->name('create');
        Route::post('/', [DailyAuditController::class, 'store'])->name('store');
        Route::get('/{dailyAudit}', [DailyAuditController::class, 'show'])->name('show');
    });

    // Stock Batches (Monitor & Edit Harga Beli / Expired Date / No. Batch)
    Route::middleware('role.type:ADMIN,WAREHOUSE,SUPERADMIN')->prefix('stock-batches')->name('stock-batches.')->group(function () {
        Route::get('/', [\App\Http\Controllers\StockBatchController::class, 'index'])->name('index');
        Route::get('/variant/{variant}', [\App\Http\Controllers\StockBatchController::class, 'variantBatches'])->name('variant-batches');
        Route::get('/{batch}', [\App\Http\Controllers\StockBatchController::class, 'show'])->name('show');
        Route::put('/{batch}/update-harga', [\App\Http\Controllers\StockBatchController::class, 'updateHarga'])->name('update-harga');
        Route::put('/{batch}/update-info', [\App\Http\Controllers\StockBatchController::class, 'updateBatchInfo'])->name('update-info');
    });

    // Koran Toko Digital
    Route::middleware('role.type:ADMIN,SUPERADMIN')->prefix('koran-toko')->name('newspaper.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DigitalNewspaperController::class, 'index'])->name('index');
        Route::get('/{id}', [\App\Http\Controllers\DigitalNewspaperController::class, 'show'])->name('show');
    });

    #LAPORAN
    Route::get('/laporan/penjualan', [LaporanController::class, 'penjualan'])->name('laporan.penjualan');
    Route::post('/laporan/penjualan/data', [LaporanController::class, 'getpenjualan'])->name('laporanpenjualan.getpenjualan');
    Route::get('/laporan/penjualan/export', [LaporanController::class, 'exportPenjualan'])->name('laporanpenjualan.export');
    Route::get('/laporan/penjualan/cetak-bill', [LaporanController::class, 'cetakBillPenjualan'])->name('laporanpenjualan.cetak_bill');

    Route::get('/laporan/penukaran-poin', [LaporanController::class, 'penukaranPoin'])->name('laporan.penukaran-poin');
    Route::post('/laporan/penukaran-poin/data', [LaporanController::class, 'getPenukaranPoin'])->name('laporan.penukaran-poin.data');
    Route::get('/laporan/penukaran-poin/export', [LaporanController::class, 'exportPenukaranPoin'])->name('laporan.penukaran-poin.export');

    Route::get('/laporan/penjualanNSE', [LaporanController::class, 'penjualanNSE'])->name('laporan.penjualanNSE');
    Route::post('/laporan/penjualanNSE/data', [LaporanController::class, 'getpenjualanNSE'])->name('laporanpenjualanNSE.getpenjualanNSE');
    Route::get('/laporan/penjualanNSE/export', [LaporanController::class, 'exportPenjualanNSE'])->name('laporanpenjualanNSE.export');

    Route::get('/laporan/stok', [LaporanController::class, 'stok'])->name('laporan.stok');
    Route::post('/laporan/stok', [LaporanController::class, 'searchstock'])->name('laporan.stok.search');

    Route::get('/laporan/pembelian', [LaporanController::class, 'pembelian'])->name('laporan.pembelian');
    Route::get('/laporan/harian', [LaporanController::class, 'harian'])->name('laporan.harian');
    Route::post('/laporan/harian/data', [LaporanController::class, 'getharian'])->name('laporan.harian.data');
    Route::get('/laporan/harian/export', [LaporanController::class, 'exportHarian'])->name('laporan.harian.export');
    Route::get('/laporan/tenant', [LaporanController::class, 'tenantReport'])->name('laporan.tenant');
    Route::post('/laporan/tenant/data', [LaporanController::class, 'getTenantReport'])->name('laporan.tenant.data');
    Route::get('/laporan/tenant/export', [LaporanController::class, 'exportTenantReport'])->name('laporan.tenant.export');
    Route::get('/laporan/hutang', [LaporanController::class, 'laporanHutang'])->name('laporan.hutang');
    Route::post('/laporan/hutang/data', [LaporanController::class, 'getLaporanHutang'])->name('laporan.hutang.data');
    Route::get('/laporan/hutang/export', [LaporanController::class, 'exportLaporanHutang'])->name('laporan.hutang.export');
    Route::get('/laporan/penerimaan-kas', [LaporanController::class, 'penerimaanKasFrontliner'])->name('laporan.penerimaan_kas');
    Route::post('/laporan/penerimaan-kas/data', [LaporanController::class, 'getPenerimaanKas'])->name('laporan.penerimaan_kas.data');
    Route::get('/laporan/penerimaan-kas/export', [LaporanController::class, 'exportPenerimaanKas'])->name('laporan.penerimaan_kas.export');
    Route::get('/laporan/neraca_lajur', [LaporanController::class, 'neraca_lajur'])->name('laporan.neraca_lajur');
    Route::get('/laporan/laba_rugi', [LaporanController::class, 'laba_rugi'])->name('laporan.laba_rugi');
    Route::post('/laporan/laba-rugi/data', [LaporanController::class, 'getLabaRugi'])->name('laporan.laba_rugi.data');
    Route::get('/laporan/laba-rugi/export', [LaporanController::class, 'exportLabaRugi'])->name('laporan.laba_rugi.export');

    Route::get('/laporan/biaya-operasional', [LaporanController::class, 'biayaOperasional'])->name('laporan.biaya_operasional');
    Route::post('/laporan/biaya-operasional/data', [LaporanController::class, 'getBiayaOperasional'])->name('laporan.biaya_operasional.data');
    Route::get('/laporan/biaya-operasional/export', [LaporanController::class, 'exportBiayaOperasional'])->name('laporan.biaya_operasional.export');

    Route::get('/laporan/customer', [LaporanController::class, 'laporanCustomer'])->name('laporan.customer');
    Route::post('/laporan/customer/data', [LaporanController::class, 'getLaporanCustomer'])->name('laporan.customer.data');
    Route::get('/laporan/customer/export', [LaporanController::class, 'exportLaporanCustomer'])->name('laporan.customer.export');

    Route::get('/laporan/member', [LaporanController::class, 'laporanMember'])->name('laporan.member');
    Route::post('/laporan/member/data', [LaporanController::class, 'getLaporanMember'])->name('laporan.member.data');
    Route::get('/laporan/member/export', [LaporanController::class, 'exportLaporanMember'])->name('laporan.member.export');

    #export excel laporan stok
    Route::get('/laporan-stok/excel', [LaporanController::class, 'exportExcel'])
        ->name('laporan.stok.excel');
    Route::get('/laporan-stok/alert/excel', [LaporanController::class, 'exportAlertExcel'])
        ->name('laporan.stok.alert.excel');

    #export pdf penerimaan kas
    Route::get('/cetakkaspdf/{tanggal?}/{user_id?}', [LaporanController::class, 'cetakPenerimaanKas'])->name('laporan.cetak_penerimaan_kas');

    #LAPORAN KAS KELUAR (LIVE DB)
    Route::get('/laporan/kas-keluar', [LaporanController::class, 'kasKeluar'])->name('laporan.kas_keluar');
    Route::post('/laporan/kas-keluar/data', [LaporanController::class, 'getKasKeluarData'])->name('laporan.kas_keluar.data');
    Route::get('/laporan/kas-keluar/shifts', [LaporanController::class, 'getKasKeluarShifts'])->name('laporan.kas_keluar.shifts');
    Route::get('/laporan/kas-keluar/export', [LaporanController::class, 'exportKasKeluar'])->name('laporan.kas_keluar.export');
    Route::get('/laporan/kas-keluar/cetak', [LaporanController::class, 'cetakKasKeluar'])->name('laporan.kas_keluar.cetak');

    #JADWAL
    Route::get('/jadwal/index', [JadwalController::class, 'index']);
    Route::get('/jadwal/list', [JadwalController::class, 'list'])->name('jadwal.list');
    Route::post('/jadwal/store', [JadwalController::class, 'store'])->name('jadwal.store');


    Route::get('/frontliner', [FrontlinerDepositController::class, 'index'])->name('frontliner.index');
    Route::get('/frontliner/setoran/data', [FrontlinerDepositController::class, 'getDataSetoran'])->name('frontliner.setoran.data');
    Route::get('/frontliner/setoran/tambah', [FrontlinerDepositController::class, 'create'])->name('frontliner.create');
    Route::post('/frontliner/setoran', [FrontlinerDepositController::class, 'store'])->name('frontliner.store');
    Route::get('/frontliner/detail/{id}/index', [FrontlinerDepositController::class, 'detail'])->name('frontliner.detail');
    Route::post('/frontliner/setoran/hapus', [FrontlinerDepositController::class, 'destroy'])->name('frontliner.hapus');
    Route::post('/frontliner/setoran/batalpengajuan', [FrontlinerDepositController::class, 'batalPengajuan'])->name('frontliner.hapus.approval');
    Route::get('/frontliner/edit/{id}', [FrontlinerDepositController::class, 'edit'])->name('frontliner.edit');
    Route::post('/frontliner/update/{id}', [FrontlinerDepositController::class, 'update'])->name('frontliner.update');

    // ── Layanan Servis & Work Order ──────────────────────────────────────────
    Route::prefix('service-orders')->name('service-orders.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ServiceOrderController::class, 'index'])->name('index');
        Route::get('/datatables', [\App\Http\Controllers\ServiceOrderController::class, 'datatables'])->name('datatables');
        Route::get('/create', [\App\Http\Controllers\ServiceOrderController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\ServiceOrderController::class, 'store'])->name('store');
        Route::get('/{serviceOrder}', [\App\Http\Controllers\ServiceOrderController::class, 'show'])->name('show');
        Route::get('/{serviceOrder}/edit', [\App\Http\Controllers\ServiceOrderController::class, 'edit'])->name('edit');
        Route::put('/{serviceOrder}', [\App\Http\Controllers\ServiceOrderController::class, 'update'])->name('update');
        Route::post('/{serviceOrder}/status', [\App\Http\Controllers\ServiceOrderController::class, 'updateStatus'])->name('update-status');
        Route::post('/{serviceOrder}/items', [\App\Http\Controllers\ServiceOrderController::class, 'addItem'])->name('add-item');
        Route::delete('/{serviceOrder}/items/{item}', [\App\Http\Controllers\ServiceOrderController::class, 'destroyItem'])->name('destroy-item');
        Route::get('/{serviceOrder}/print-ticket', [\App\Http\Controllers\ServiceOrderController::class, 'printTicket'])->name('print-ticket');
    });

    // ── Rekap Komisi Staff & Sharing Fee ────────────────────────────────────
    Route::prefix('staff-commissions')->name('staff-commissions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\StaffCommissionController::class, 'index'])->name('index');
        Route::get('/datatables', [\App\Http\Controllers\StaffCommissionController::class, 'datatables'])->name('datatables');
        Route::post('/settle', [\App\Http\Controllers\StaffCommissionController::class, 'settle'])->name('settle');
    });

    // ── Konsinyasi & Barang Titipan Kantin ────────────────────────────────────
    Route::middleware('addon:consignment')->prefix('consignments')->name('consignments.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ConsignmentController::class, 'index'])->name('index');
        Route::post('/consignors', [\App\Http\Controllers\ConsignmentController::class, 'storeConsignor'])->name('consignors.store');
        Route::put('/consignors/{consignor}', [\App\Http\Controllers\ConsignmentController::class, 'updateConsignor'])->name('consignors.update');
        Route::delete('/consignors/{consignor}', [\App\Http\Controllers\ConsignmentController::class, 'destroyConsignor'])->name('consignors.destroy');

        Route::post('/consignors/{consignor}/items', [\App\Http\Controllers\ConsignmentController::class, 'storeConsignorItem'])->name('consignors.items.store');
        Route::put('/items/{item}', [\App\Http\Controllers\ConsignmentController::class, 'updateConsignorItem'])->name('items.update');
        Route::delete('/items/{item}', [\App\Http\Controllers\ConsignmentController::class, 'destroyConsignorItem'])->name('items.destroy');

        Route::get('/daily', [\App\Http\Controllers\ConsignmentController::class, 'daily'])->name('daily');
        Route::post('/daily', [\App\Http\Controllers\ConsignmentController::class, 'storeDaily'])->name('daily.store');
        Route::post('/daily/{daily}/settle', [\App\Http\Controllers\ConsignmentController::class, 'settleDaily'])->name('daily.settle');

        Route::get('/settlements', [\App\Http\Controllers\ConsignmentController::class, 'settlements'])->name('settlements');
        Route::get('/settlements/{settlement}/receipt', [\App\Http\Controllers\ConsignmentController::class, 'printReceipt'])->name('receipt');
    });
});

// pemilihan jadwal distribusi NSE untuk orang tua/wali siswa
Route::get('/jadwalnse/{id?}', function ($id = null) {
    $siswa = null;
    if ($id) {
        $siswa = \App\Models\NseCalonSiswa::with(['divisi:id,nama', 'jadwalDistribusi.jadwal.sesi'])
            ->whereHas('daftarUlang', fn($q) => $q->where('stts_byr', 'Y'))
            ->whereIn('voucher_seragam', ['Y', 'N'])
            ->whereIn('ambil_seragam', ['S', 'N'])
            ->where('id_biodatadiri', $id)
            ->first();
        if ($siswa) {
            $siswa = [
                'id_biodatadiri' => $siswa->id_biodatadiri,
                'nama_lengkap'   => $siswa->nama_lengkap,
                'nik'            => $siswa->nik,
                'divisi'         => $siswa->divisi->nama ?? '-',
                'jadwal'         => $siswa->jadwalDistribusi ? [
                    'tanggal' => $siswa->jadwalDistribusi->jadwal->tanggal ?? null,
                    'sesi'    => $siswa->jadwalDistribusi->sesi ? [
                        'jam_mulai'   => $siswa->jadwalDistribusi->sesi->jam_mulai,
                        'jam_selesai' => $siswa->jadwalDistribusi->sesi->jam_selesai,
                    ] : null
                ] : null
            ];
        }
    }
    return view('nse.otm.index', compact('siswa'));
})->name('nse.jadwal');
Route::post('/jadwalnse/search', [NseDistribusiController::class, 'searchSiswaPublic'])->name('nse.otm.search');
Route::post('/jadwalnse/aktif', [NseDistribusiController::class, 'jadwalAktif'])->name('nse.distribusi.jadwal.aktif');
Route::post('/jadwalnse/book', [NseDistribusiController::class, 'jadwalBook'])->name('nse.distribusi.jadwal.book');

// ── Customer Self-Service Portal (Public Web) ──────────────────────────────────
Route::middleware('addon:self_service')->group(function () {
    Route::get('/order', [\App\Http\Controllers\CustomerSelfServiceController::class, 'index'])->name('order.index');
    Route::post('/order/submit', [\App\Http\Controllers\CustomerSelfServiceController::class, 'submitOrder'])->name('order.submit');
});
Route::get('/order/status/{id}', [\App\Http\Controllers\CustomerSelfServiceController::class, 'status'])->name('order.status');

Route::middleware('auth')->get('/unauthorized', function () {
    return view('unauthorized');
})->name('unauthorized');

Route::get('/test-service', function () {
    $service = new JournalFromCashTransactionService();
    $service->createForExchange(101);

    return 'OK';
});

// ── Midtrans Payment Redirects (Finish / Unfinish / Error) ─────────────────────
Route::get('/payment/finish', [\App\Http\Controllers\PaymentRedirectController::class, 'finish'])->name('payment.finish');
Route::get('/payment/unfinish', [\App\Http\Controllers\PaymentRedirectController::class, 'unfinish'])->name('payment.unfinish');
Route::get('/payment/error', [\App\Http\Controllers\PaymentRedirectController::class, 'error'])->name('payment.error');

