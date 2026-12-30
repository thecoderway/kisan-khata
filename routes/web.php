<?php

use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\PlatformPaymentSettingController;
use App\Http\Controllers\Admin\PlatformSubscriptionSettingController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\Admin\SubscriptionPaymentController as AdminSubscriptionPaymentController;
use App\Http\Controllers\Admin\SubscriptionPlanController;
use App\Http\Middleware\EnsurePlatformAdminSession;
use App\Http\Middleware\PlatformAdminSecurityHeaders;
use App\Modules\Auth\Presentation\Controllers\AuthenticatedSessionController;
use App\Modules\Auth\Presentation\Controllers\DashboardController;
use App\Modules\Auth\Presentation\Controllers\EmailVerificationController;
use App\Modules\Auth\Presentation\Controllers\ForcePasswordChangeController;
use App\Modules\Auth\Presentation\Controllers\NewPasswordController;
use App\Modules\Auth\Presentation\Controllers\PasswordResetLinkController;
use App\Modules\Auth\Presentation\Controllers\RegisteredShopController;
use App\Modules\Customers\Presentation\Controllers\CustomerLifecycleController;
use App\Modules\Customers\Presentation\Controllers\Web\CustomerController;
use App\Modules\Financial\Presentation\Controllers\Web\FinancialWorkspaceController;
use App\Modules\Inventory\Presentation\Controllers\Web\InventoryWorkspaceController;
use App\Modules\Shops\Presentation\Controllers\Web\GeographicLookupController;
use App\Modules\Shops\Presentation\Controllers\Web\ShopProfileController;
use App\Modules\Subscriptions\Presentation\Controllers\Web\SubscriptionPaymentController;
use App\Modules\Subscriptions\Presentation\Controllers\Web\SubscriptionPlanController as ShopSubscriptionPlanController;
use App\Modules\Users\Presentation\Controllers\Web\DeviceSessionController;
use App\Modules\Users\Presentation\Controllers\Web\UserAuditHistoryController;
use App\Modules\Users\Presentation\Controllers\Web\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::prefix('admin')->name('admin.')->middleware(PlatformAdminSecurityHeaders::class)->group(function (): void {
    Route::middleware('guest:admin')->group(function (): void {
        Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
        Route::post('/login', [AdminSessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
        Route::get('/verify', [AdminSessionController::class, 'challenge'])->name('otp.create');
        Route::post('/verify', [AdminSessionController::class, 'verify'])->middleware('throttle:10,1')->name('otp.verify');
        Route::post('/verify/resend', [AdminSessionController::class, 'resend'])->middleware('throttle:3,1')->name('otp.resend');
        Route::post('/verify/cancel', [AdminSessionController::class, 'cancel'])->name('otp.cancel');
    });

    Route::middleware(['auth:admin', 'platform-owner', EnsurePlatformAdminSession::class])->group(function (): void {
        Route::get('/shops', [AdminShopController::class, 'index'])->name('shops.index');
        Route::get('/shops/{shop}', [AdminShopController::class, 'show'])->whereNumber('shop')->name('shops.show');
        Route::resource('subscription-plans', SubscriptionPlanController::class)->except(['show', 'destroy']);
        Route::get('/subscription-settings', [PlatformSubscriptionSettingController::class, 'edit'])->name('subscription-settings.edit');
        Route::put('/subscription-settings', [PlatformSubscriptionSettingController::class, 'update'])->name('subscription-settings.update');
        Route::patch('/subscription-plans/{subscription_plan}/toggle-active', [SubscriptionPlanController::class, 'toggleActive'])->name('subscription-plans.toggle-active');
        Route::get('/payment-settings', [PlatformPaymentSettingController::class, 'edit'])->name('payment-settings.edit');
        Route::put('/payment-settings', [PlatformPaymentSettingController::class, 'update'])->name('payment-settings.update');
        Route::get('/subscription-payments', [AdminSubscriptionPaymentController::class, 'index'])->name('subscription-payments.index');
        Route::get('/subscription-payments/{subscriptionPayment}/screenshot', [AdminSubscriptionPaymentController::class, 'screenshot'])->name('subscription-payments.screenshot');
        Route::post('/subscription-payments/{subscriptionPayment}/approve', [AdminSubscriptionPaymentController::class, 'approve'])->middleware('throttle:10,1')->name('subscription-payments.approve');
        Route::post('/subscription-payments/{subscriptionPayment}/reject', [AdminSubscriptionPaymentController::class, 'reject'])->middleware('throttle:10,1')->name('subscription-payments.reject');
        Route::post('/logout', [AdminSessionController::class, 'destroy'])->name('logout');
    });
});

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisteredShopController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredShopController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
});

Route::middleware(['auth', 'verified', 'password.changed'])->group(function (): void {
    Route::get('/first-login/password', [ForcePasswordChangeController::class, 'edit'])->name('password.first-login.edit');
    Route::post('/first-login/password', [ForcePasswordChangeController::class, 'update'])->middleware('throttle:5,1')->name('password.first-login.update');
});

Route::middleware(['auth', 'verified', 'password.changed', 'tenant'])->group(function (): void {
    Route::get('/devices', [DeviceSessionController::class, 'index'])->name('devices.index');
    Route::post('/devices/revoke', [DeviceSessionController::class, 'revoke'])->middleware('throttle:10,1')->name('devices.revoke');
    Route::post('/devices/revoke-others', [DeviceSessionController::class, 'revokeOthers'])->middleware('throttle:5,1')->name('devices.revoke-others');
});

Route::middleware(['auth', 'verified', 'password.changed', 'tenant', 'subscription.access'])->group(function (): void {
    Route::get('/scanner/mobile', fn () => view('scanner.mobile'))->name('scanner.mobile');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/subscription', [ShopSubscriptionPlanController::class, 'index'])->name('subscription.index');
    Route::get('/subscription/payment-qr', [SubscriptionPaymentController::class, 'qr'])->name('subscription.payments.qr');
    Route::post('/subscription/payments', [SubscriptionPaymentController::class, 'store'])->middleware('throttle:5,1')->name('subscription.payments.store');
    Route::get('/inventory/products', [InventoryWorkspaceController::class, 'products'])->name('inventory.products');
    Route::get('/inventory/stock', [InventoryWorkspaceController::class, 'stock'])->name('inventory.stock');
    Route::get('/suppliers', [InventoryWorkspaceController::class, 'suppliers'])->name('suppliers.index');
    Route::get('/stock-settings', [InventoryWorkspaceController::class, 'stockSettings'])
        ->middleware('can:create,App\\Modules\\Inventory\\Domain\\Models\\Product')
        ->name('inventory.stock-settings');
    Route::view('/inventory/reports', 'inventory.reports')->name('inventory.reports');
    Route::get('/inventory/categories', [InventoryWorkspaceController::class, 'categories'])->middleware('can:manageInventoryCategories')->name('inventory.categories');
    Route::get('/inventory/units', [InventoryWorkspaceController::class, 'units'])->middleware('can:manageInventoryUnits')->name('inventory.units');
    Route::get('/financial/{section}', FinancialWorkspaceController::class)->whereIn('section', ['sales', 'payments', 'cash-movements', 'ledger', 'interest', 'interest-history', 'reconciliation', 'audit'])->name('financial.workspace');

    Route::get('/customers/villages', [CustomerController::class, 'villageOptions'])->name('customers.villages');
    Route::resource('customers', CustomerController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/customers/{customer}/deactivate', [CustomerLifecycleController::class, 'deactivate'])->name('customers.deactivate');
    Route::post('/customers/{customer}/reactivate', [CustomerLifecycleController::class, 'reactivate'])->name('customers.reactivate');
    Route::delete('/customers/{customer}', [CustomerLifecycleController::class, 'softDelete'])->name('customers.soft-delete');
    Route::post('/customers/{customer}/restore', [CustomerLifecycleController::class, 'restore'])->name('customers.restore');

    Route::prefix('shop-profile')->name('shop-profile.')->group(function (): void {
        Route::get('/', [ShopProfileController::class, 'edit'])->name('edit');
        Route::put('/', [ShopProfileController::class, 'update'])->name('update');
        Route::prefix('locations')->name('locations.')->group(function (): void {
            Route::get('/states', [GeographicLookupController::class, 'states'])->name('states');
            Route::get('/states/{state}/districts', [GeographicLookupController::class, 'districts'])->name('districts');
            Route::get('/states/{state}/districts/{district}/subdistricts', [GeographicLookupController::class, 'subdistricts'])->name('subdistricts');
            Route::get('/states/{state}/districts/{district}/subdistricts/{subdistrict}/villages', [GeographicLookupController::class, 'villages'])->name('villages');
        });
    });

    Route::prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::get('/create', [UserManagementController::class, 'create'])->name('create');
        Route::get('/{user}/actions/{action}', [UserManagementController::class, 'lifecycleForm'])->whereNumber('user')->name('lifecycle-form');
        Route::post('/', [UserManagementController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/audit-history', UserAuditHistoryController::class)->name('audit');
        Route::post('/{user}/deactivate', [UserManagementController::class, 'deactivate'])->name('deactivate');
        Route::post('/{user}/reactivate', [UserManagementController::class, 'reactivate'])->name('reactivate');
        Route::patch('/{user}/role', [UserManagementController::class, 'changeRole'])->name('role');
    });
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
