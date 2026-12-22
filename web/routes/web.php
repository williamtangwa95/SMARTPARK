<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataTableController;
use App\Http\Controllers\GateController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Public Auth & Rate-Limited Payment Webhook
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'verifyForgotPassword'])
    ->middleware('throttle:5,1')
    ->name('password.verify');
Route::get('/reset-password/{user}', [AuthController::class, 'showResetPassword'])
    ->middleware('signed')
    ->name('password.reset.form');
Route::post('/reset-password/{user}', [AuthController::class, 'completeResetPassword'])
    ->middleware('throttle:5,1')
    ->name('password.reset.submit');

Route::post('/webhooks/snippe', [WebhookController::class, 'snippe'])
    ->middleware('throttle:60,1')
    ->name('webhooks.snippe');

Route::post('/webhooks/anpr', [WebhookController::class, 'anpr'])
    ->middleware('throttle:120,1')
    ->name('webhooks.anpr');

// Authenticated SmartPark Routes (All permissions enforced server-side)
Route::middleware('auth')->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/gate-alerts', [DashboardController::class, 'gateAlerts'])->name('dashboard.gate-alerts');

    // User Profile & Password
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Business Profile & Details (Business Owner & Super Admin)
    Route::get('/business', [BusinessController::class, 'edit'])->name('business.edit');
    Route::patch('/business/{business}', [BusinessController::class, 'update'])->name('business.update');

    // System UI Settings (Super Admin Only)
    Route::get('/settings', [SystemSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/appearance', [SystemSettingsController::class, 'updateAppearance'])->name('settings.appearance.update');
    Route::post('/settings/navigation-layout', [SystemSettingsController::class, 'updateNavigationLayout'])->name('settings.navigation-layout');

    // Locations
    Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
    Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
    Route::get('/locations/{location}', [LocationController::class, 'show'])->name('locations.show');
    Route::patch('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
    Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');

    // Parking Monitoring Cameras (Live Vehicle Presence & Counting)
    Route::get('/cameras', [CameraController::class, 'index'])->name('cameras.index');
    Route::post('/cameras', [CameraController::class, 'store'])->name('cameras.store');
    Route::patch('/cameras/{camera}', [CameraController::class, 'update'])->name('cameras.update');
    Route::delete('/cameras/{camera}', [CameraController::class, 'destroy'])->name('cameras.destroy');
    Route::post('/cameras/{camera}/scan', [CameraController::class, 'scan'])->name('cameras.scan');
    Route::post('/cameras/scan-all', [CameraController::class, 'scanAll'])->name('cameras.scan-all');

    // Staff Management
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::patch('/staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
    Route::post('/staff/{staff}/reset-password', [StaffController::class, 'resetPassword'])->name('staff.reset-password');
    Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])->name('staff.destroy');

    // Vehicle Categories, Brands, Rates & Capacity
    Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
    Route::post('/catalog/categories', [CatalogController::class, 'storeCategory'])->name('catalog.categories.store');
    Route::patch('/catalog/categories/{category}', [CatalogController::class, 'updateCategory'])->name('catalog.categories.update');
    Route::delete('/catalog/categories/{category}', [CatalogController::class, 'destroyCategory'])->name('catalog.categories.destroy');
    Route::post('/catalog/brands', [CatalogController::class, 'storeBrand'])->name('catalog.brands.store');
    Route::patch('/catalog/brands/{brand}', [CatalogController::class, 'updateBrand'])->name('catalog.brands.update');
    Route::delete('/catalog/brands/{brand}', [CatalogController::class, 'destroyBrand'])->name('catalog.brands.destroy');
    Route::post('/catalog/rates', [CatalogController::class, 'upsertRate'])->name('catalog.rates.upsert');
    Route::post('/catalog/rates/bulk', [CatalogController::class, 'bulkUpsertRates'])->name('catalog.rates.bulk');
    Route::delete('/catalog/rates/{rate}', [CatalogController::class, 'destroyRate'])->name('catalog.rates.destroy');
    Route::post('/catalog/capacity', [CatalogController::class, 'upsertCapacity'])->name('catalog.capacity.upsert');
    Route::post('/catalog/capacity/bulk', [CatalogController::class, 'bulkUpsertCapacity'])->name('catalog.capacity.bulk');
    Route::delete('/catalog/capacity/{capacity}', [CatalogController::class, 'destroyCapacity'])->name('catalog.capacity.destroy');

    // Unified Gate Scan (Entry & Exit) + ANPR + Payments
    Route::get('/gate/scan', [GateController::class, 'scanView'])->name('gate.scan');
    Route::get('/gate/entry', [GateController::class, 'entryView'])->name('gate.entry');
    Route::get('/gate/exit', [GateController::class, 'exitView'])->name('gate.exit');
    Route::post('/gate/anpr-scan', [GateController::class, 'anprScan'])->name('gate.anpr');
    Route::post('/gate/anpr-stream-scan', [GateController::class, 'anprStreamScan'])->name('gate.anpr.stream');
    Route::post('/gate/entry', [GateController::class, 'registerEntry'])->name('gate.entry.store');
    Route::get('/gate/exit/active-sessions', [GateController::class, 'activeSessions'])->name('gate.exit.active');
    Route::get('/gate/exit/lookup', [GateController::class, 'lookupExit'])->name('gate.exit.lookup');
    Route::post('/gate/exit/{session}/pay-cash', [GateController::class, 'payCash'])->name('gate.exit.pay-cash');
    Route::post('/gate/exit/{session}/pay-snippe', [GateController::class, 'paySnippe'])->name('gate.exit.pay-snippe');
    Route::post('/gate/exit/{session}/checkout', [GateController::class, 'completeCheckout'])->name('gate.exit.checkout');
    Route::post('/sessions/{session}/cancel', [GateController::class, 'cancelSession'])->name('sessions.cancel');

    // Receipts (DomPDF)
    Route::get('/receipts/{receipt}/pdf', [ReceiptController::class, 'downloadPdf'])->name('receipts.pdf');

    // Reports (DomPDF + PhpSpreadsheet Excel)
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
    Route::get('/reports/export/excel', [ReportController::class, 'exportExcel'])->name('reports.export.excel');

    // Server-Side Paginated DataTables Endpoints
    Route::prefix('datatables')->name('dt.')->group(function () {
        Route::get('/dashboard/active-sessions', [DataTableController::class, 'dashboardActiveSessions'])->name('dashboard.active');
        Route::get('/dashboard/completed-sessions', [DataTableController::class, 'dashboardCompletedSessions'])->name('dashboard.completed');
        Route::get('/reports/sessions', [DataTableController::class, 'reportSessions'])->name('reports.sessions');
        Route::get('/reports/audits', [DataTableController::class, 'reportAudits'])->name('reports.audits');
        Route::get('/locations/{location}/active-sessions', [DataTableController::class, 'locationActiveSessions'])->name('locations.active');
        Route::get('/staff', [DataTableController::class, 'staff'])->name('staff');
        Route::get('/cameras/logs', [DataTableController::class, 'cameraLogs'])->name('cameras.logs');
    });
});
