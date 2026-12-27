<?php

use App\Http\Controllers\Api\Auth\MobileOtpController;
use App\Http\Controllers\Api\Auth\TokenController;
use App\Http\Controllers\Api\Users\ShopUserLifecycleController;
use App\Http\Controllers\Api\Users\UserAuditHistoryController;
use App\Http\Resources\UserResource;
use App\Modules\Customers\Presentation\Controllers\Api\CustomerController;
use App\Modules\Customers\Presentation\Controllers\CustomerLifecycleController;
use App\Modules\Financial\Presentation\Controllers\Api\CustomerLedgerController;
use App\Modules\Financial\Presentation\Controllers\Api\CustomerBalancePreviewController;
use App\Modules\Financial\Presentation\Controllers\Api\CustomerReconciliationController;
use App\Modules\Financial\Presentation\Controllers\Api\FinancialAdministrationController;
use App\Modules\Financial\Presentation\Controllers\Api\FinancialRegisterController;
use App\Modules\Financial\Presentation\Controllers\Api\InterestCalculationHistoryController;
use App\Modules\Financial\Presentation\Controllers\Api\PaymentController;
use App\Modules\Financial\Presentation\Controllers\Api\PaymentCorrectionController;
use App\Modules\Financial\Presentation\Controllers\Api\SaleController;
use App\Modules\Inventory\Presentation\Controllers\Api\BarcodeController;
use App\Modules\Inventory\Presentation\Controllers\Api\CategoryController;
use App\Modules\Inventory\Presentation\Controllers\Api\CustomerReturnController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventoryAdjustmentController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventoryDocumentController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventoryReportController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventoryStockController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventorySupplierReturnController;
use App\Modules\Inventory\Presentation\Controllers\Api\InventoryWriteOffController;
use App\Modules\Inventory\Presentation\Controllers\Api\ProductController;
use App\Modules\Inventory\Presentation\Controllers\Api\SupplierController;
use App\Modules\Inventory\Presentation\Controllers\Api\UnitController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('auth/mobile')->group(function (): void {
    Route::post('/request-otp', [MobileOtpController::class, 'request'])->middleware('throttle:20,1');
    Route::post('/verify-otp', [MobileOtpController::class, 'verify'])->middleware('throttle:20,1');
});

Route::middleware(['auth:sanctum'])->group(function (): void {
    Route::post('/logout', [TokenController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'abilities:first-login'])->group(function (): void {
    Route::post('/auth/mobile/complete-first-login', [MobileOtpController::class, 'completeFirstLogin'])
        ->middleware('throttle:5,1');
});

Route::middleware(['auth:sanctum', 'verified', 'abilities:app'])->group(function (): void {
    Route::middleware(['tenant', 'subscription.access'])->group(function (): void {
        Route::get('/user', function (Request $request) {
            $user = $request->user()->load('shop:id,name');

            return response()->json(UserResource::make($user)->resolve($request));
        });

        Route::get('/shop/users/audit-logs', UserAuditHistoryController::class);

        Route::prefix('shop/users')->group(function (): void {
            Route::post('/{user}/deactivate', [ShopUserLifecycleController::class, 'deactivate']);
            Route::post('/{user}/reactivate', [ShopUserLifecycleController::class, 'reactivate']);
            Route::patch('/{user}/role', [ShopUserLifecycleController::class, 'changeRole']);
        });

        Route::prefix('v1')->group(function (): void {
            Route::get('/units', [UnitController::class, 'index']);
            Route::post('/units', [UnitController::class, 'store']);
            Route::patch('/units/{unit}', [UnitController::class, 'update']);
            Route::post('/units/{unit}/activate', [UnitController::class, 'activate']);
            Route::post('/units/{unit}/deactivate', [UnitController::class, 'deactivate']);
            Route::get('/product-categories', [CategoryController::class, 'index']);
            Route::post('/product-categories', [CategoryController::class, 'store']);
            Route::patch('/product-categories/{category}', [CategoryController::class, 'update']);
            Route::post('/product-categories/{category}/activate', [CategoryController::class, 'activate']);
            Route::post('/product-categories/{category}/deactivate', [CategoryController::class, 'deactivate']);
            Route::get('/products/lookup', [BarcodeController::class, 'lookup']);
            Route::get('/products', [ProductController::class, 'index']);
            Route::post('/products', [ProductController::class, 'store']);
            Route::get('/products/{product}', [ProductController::class, 'show']);
            Route::patch('/products/{product}', [ProductController::class, 'update']);
            Route::post('/products/{product}/activate', [ProductController::class, 'activate']);
            Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate']);
            Route::post('/products/{product}/barcodes', [BarcodeController::class, 'store']);
            Route::delete('/products/{product}/barcodes/{barcode}', [BarcodeController::class, 'destroy']);
            Route::get('/inventory/suppliers', [SupplierController::class, 'index']);
            Route::post('/inventory/suppliers', [SupplierController::class, 'store']);
            Route::patch('/inventory/suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::post('/inventory/suppliers/{supplier}/activate', [SupplierController::class, 'activate']);
            Route::post('/inventory/suppliers/{supplier}/deactivate', [SupplierController::class, 'deactivate']);
            Route::get('/inventory/purchases', [InventoryDocumentController::class, 'purchases']);
            Route::post('/inventory/purchases', [InventoryDocumentController::class, 'createPurchase']);
            Route::get('/inventory/purchases/{purchase}', [InventoryDocumentController::class, 'showPurchase']);
            Route::put('/inventory/purchases/{purchase}', [InventoryDocumentController::class, 'updatePurchase']);
            Route::post('/inventory/purchases/{purchase}/post', [InventoryDocumentController::class, 'postPurchase']);
            Route::get('/inventory/adjustments', [InventoryAdjustmentController::class, 'index']);
            Route::post('/inventory/adjustments', [InventoryAdjustmentController::class, 'store']);
            Route::get('/inventory/adjustments/{adjustment}', [InventoryAdjustmentController::class, 'show']);
            Route::put('/inventory/adjustments/{adjustment}', [InventoryAdjustmentController::class, 'update']);
            Route::post('/inventory/adjustments/{adjustment}/post', [InventoryAdjustmentController::class, 'post']);
            Route::get('/inventory/write-offs', [InventoryWriteOffController::class, 'index']);
            Route::post('/inventory/write-offs', [InventoryWriteOffController::class, 'store']);
            Route::get('/inventory/write-offs/{writeOff}', [InventoryWriteOffController::class, 'show']);
            Route::put('/inventory/write-offs/{writeOff}', [InventoryWriteOffController::class, 'update']);
            Route::post('/inventory/write-offs/{writeOff}/post', [InventoryWriteOffController::class, 'post']);
            Route::get('/inventory/supplier-returns', [InventorySupplierReturnController::class, 'index']);
            Route::post('/inventory/supplier-returns', [InventorySupplierReturnController::class, 'store']);
            Route::get('/inventory/supplier-returns/{supplierReturn}', [InventorySupplierReturnController::class, 'show']);
            Route::put('/inventory/supplier-returns/{supplierReturn}', [InventorySupplierReturnController::class, 'update']);
            Route::post('/inventory/supplier-returns/{supplierReturn}/post', [InventorySupplierReturnController::class, 'post']);
            Route::get('/inventory/opening-stocks', [InventoryDocumentController::class, 'openingStocks']);
            Route::post('/inventory/opening-stocks', [InventoryDocumentController::class, 'createOpeningStock']);
            Route::get('/inventory/opening-stocks/{openingStock}', [InventoryDocumentController::class, 'showOpeningStock']);
            Route::put('/inventory/opening-stocks/{openingStock}', [InventoryDocumentController::class, 'updateOpeningStock']);
            Route::post('/inventory/opening-stocks/{openingStock}/post', [InventoryDocumentController::class, 'postOpeningStock']);
            Route::get('/inventory/reports/product-stock', [InventoryReportController::class, 'productStock']);
            Route::get('/inventory/reports/batches', [InventoryReportController::class, 'batches']);
            Route::get('/inventory/reports/stock-movements', [InventoryReportController::class, 'movements']);
            Route::get('/inventory/reports/purchases', [InventoryReportController::class, 'purchases']);
            Route::get('/inventory/reports/customer-returns', [InventoryReportController::class, 'customerReturns']);
            Route::get('/inventory/reports/supplier-returns', [InventoryReportController::class, 'supplierReturns']);
            Route::get('/inventory/reports/adjustments', [InventoryReportController::class, 'adjustments']);
            Route::get('/inventory/reports/write-offs', [InventoryReportController::class, 'writeOffs']);
            Route::get('/inventory/reports/low-stock', [InventoryReportController::class, 'lowStock']);
            Route::get('/inventory/reports/expiry', [InventoryReportController::class, 'expiry']);
            Route::get('/inventory/product-stock-summary', [InventoryStockController::class, 'productStockSummary']);
            Route::get('/inventory/batches', [InventoryStockController::class, 'batches']);
            Route::get('/inventory/stock-movements', [InventoryStockController::class, 'movements']);
            Route::get('/inventory/reconciliation', [InventoryStockController::class, 'reconciliation']);
            Route::get('/inventory/alerts/low-stock', [InventoryStockController::class, 'lowStockAlerts']);
            Route::get('/inventory/alerts/expiry', [InventoryStockController::class, 'expiryAlerts']);
            Route::get('/inventory/settings', [InventoryStockController::class, 'settings']);
            Route::put('/inventory/settings', [InventoryStockController::class, 'updateSettings']);
            Route::get('/registers/sales', [FinancialRegisterController::class, 'sales']);
            Route::get('/registers/payments', [FinancialRegisterController::class, 'payments']);
            Route::get('/registers/cash-movements', [FinancialRegisterController::class, 'cashMovements']);
            Route::get('/sales', [SaleController::class, 'index']);
            Route::post('/sales', [SaleController::class, 'store'])->middleware('throttle:60,1');
            Route::get('/sales/{sale}', [SaleController::class, 'show']);
            Route::post('/sales/{sale}/revision', [SaleController::class, 'revise'])->middleware('throttle:10,1');
            Route::get('/customer-returns', [CustomerReturnController::class, 'index']);
            Route::get('/customer-returns/{return}', [CustomerReturnController::class, 'show']);
            Route::get('/customer-returns/{return}/history', [CustomerReturnController::class, 'history']);
            Route::get('/sales/{sale}/return-eligibility', [CustomerReturnController::class, 'eligibility']);
            Route::post('/sales/{sale}/returns', [CustomerReturnController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/payments', [PaymentController::class, 'index']);
            Route::post('/payments', [PaymentController::class, 'store'])->middleware('throttle:60,1');
            Route::get('/payments/{payment}', [PaymentController::class, 'show']);
            Route::get('/customers', [CustomerController::class, 'index']);
            Route::post('/customers', [CustomerController::class, 'store']);
            Route::get('/customers/{customer}', [CustomerController::class, 'show']);
            Route::put('/customers/{customer}', [CustomerController::class, 'update']);
            Route::post('/customers/{customer}/deactivate', [CustomerLifecycleController::class, 'deactivate']);
            Route::post('/customers/{customer}/reactivate', [CustomerLifecycleController::class, 'reactivate']);
            Route::delete('/customers/{customer}', [CustomerLifecycleController::class, 'softDelete']);
            Route::post('/customers/{customer}/restore', [CustomerLifecycleController::class, 'restore']);
            Route::get('/customers/{customer}/ledger', [CustomerLedgerController::class, 'show']);
            Route::get('/customers/{customer}/balance-preview', [CustomerBalancePreviewController::class, 'show'])->middleware('throttle:30,1');
            Route::get('/customers/{customer}/interest-history', [InterestCalculationHistoryController::class, 'index']);
            Route::get('/customers/{customer}/interest-history/{run}', [InterestCalculationHistoryController::class, 'show']);
            Route::get('/reconciliation/customers/{customer}', [CustomerReconciliationController::class, 'show']);
            Route::post('/reconciliation/customers/{customer}/repair', [FinancialAdministrationController::class, 'repairCustomer'])->middleware('throttle:5,1');
            Route::get('/interest-policy', [FinancialAdministrationController::class, 'shopPolicy']);
            Route::post('/interest-policy', [FinancialAdministrationController::class, 'updateShopPolicy'])->middleware('throttle:10,1');
            Route::get('/customers/{customer}/interest-policy', [FinancialAdministrationController::class, 'customerPolicy']);
            Route::post('/customers/{customer}/interest-policy', [FinancialAdministrationController::class, 'updateCustomerPolicy'])->middleware('throttle:10,1');
            Route::get('/financial-audit', [FinancialAdministrationController::class, 'auditHistory']);
            Route::post('/customers/{customer}/payments/{payment}/correction', [PaymentCorrectionController::class, 'store'])->middleware('throttle:10,1');
        });
    });
});
