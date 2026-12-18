<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingCompanyController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GSTController;
use App\Http\Controllers\GstMasterController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\PurchaseBillController;
use App\Http\Controllers\SubAdminController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/csrf-token', function () {
    return response()->json(['csrf_token' => csrf_token()]);
})->name('csrf.token');

Route::get('/api/company-settings', [SettingsController::class, 'getCompanySettings'])->name('api.company-settings');

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware('permission:customers')->group(function () {
        Route::resource('customers', CustomerController::class);
    });

    Route::middleware('permission:billing_companies')->group(function () {
        Route::resource('billing-companies', BillingCompanyController::class);
        Route::patch('billing-companies/{billing_company}/toggle-status', [BillingCompanyController::class, 'toggleStatus'])
            ->name('billing-companies.toggle-status');
        Route::patch('billing-companies/{billing_company}/make-default', [BillingCompanyController::class, 'makeDefault'])
            ->name('billing-companies.make-default');
    });

    Route::middleware('permission:categories')->group(function () {
        Route::resource('categories', CategoryController::class);
        Route::patch('categories/{category}/toggle-status', [CategoryController::class, 'toggleStatus'])->name('categories.toggle-status');
    });

    Route::middleware('permission:units')->group(function () {
        Route::resource('units', UnitController::class);
        Route::patch('units/{unit}/toggle-status', [UnitController::class, 'toggleStatus'])->name('units.toggle-status');
    });
    Route::get('units-api/by-category', [UnitController::class, 'byCategory'])->name('units.by-category')->middleware('auth');

    Route::middleware('permission:vendors')->group(function () {
        Route::resource('vendors', VendorController::class);
    });

    Route::middleware('permission:item_management')->group(function () {
        Route::resource('items', ItemController::class);
        Route::get('items-api/active', [ItemController::class, 'getActive'])->name('items.active');
        Route::get('items-api/check-duplicate', [ItemController::class, 'checkDuplicate']);
    });

    Route::middleware('permission:purchase_bills')->group(function () {
        Route::get('purchase-bills/{purchase_bill}/invoice/view', [PurchaseBillController::class, 'viewInvoice'])->name('purchase-bills.invoice.view');
        Route::get('purchase-bills/{purchase_bill}/invoice/download', [PurchaseBillController::class, 'downloadInvoice'])->name('purchase-bills.invoice.download');
        Route::get('purchase-bills/{purchase_bill}/return', [PurchaseBillController::class, 'createReturn'])->name('purchase-bills.return.create');
        Route::post('purchase-bills/{purchase_bill}/return', [PurchaseBillController::class, 'storeReturn'])->name('purchase-bills.return.store');
        Route::resource('purchase-bills', PurchaseBillController::class);
    });

    Route::middleware('permission:billing')->group(function () {
        Route::get('billing/{billing}/download', [BillingController::class, 'download'])->name('billing.download');
        Route::post('billing/{billing}/payments', [BillingController::class, 'addPayment'])->name('billing.payments.add');
        Route::get('payments/{payment}/receipt', [BillingController::class, 'downloadPaymentReceipt'])->name('payments.receipt');
        Route::post('billing/{billing}/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
        Route::get('billing/{billing}/return', [BillingController::class, 'createReturn'])->name('billing.return.create');
        Route::post('billing/{billing}/return', [BillingController::class, 'storeReturn'])->name('billing.return.store');
        Route::get('billing/{billing}/credit-note/download', [BillingController::class, 'downloadCreditNote'])->name('billing.credit-note.download');
        Route::resource('billing', BillingController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    });

    Route::get('gst', [GSTController::class, 'index'])->name('gst.index')->middleware('permission:gst_management');

    Route::middleware('permission:gst_master')->group(function () {
        Route::resource('gst-masters', GstMasterController::class);
        Route::patch('gst-masters/{gst_master}/toggle-status', [GstMasterController::class, 'toggleStatus'])->name('gst-masters.toggle-status');
    });

    Route::middleware('permission:daily_reports')->group(function () {
        Route::get('daily-reports', [DailyReportController::class, 'index'])->name('daily-reports.index');
        Route::get('daily-reports/export', [DailyReportController::class, 'export'])->name('daily-reports.export');
    });

    Route::prefix('reports')->name('reports.')->middleware('report_access')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/sales', [ReportController::class, 'salesSummary'])->name('sales');
        Route::get('/purchase', [ReportController::class, 'purchaseSummary'])->name('purchase');
        Route::get('/monthly-sales', [ReportController::class, 'monthlySalesSummary'])->name('monthly-sales');
        Route::get('/monthly-purchase', [ReportController::class, 'monthlyPurchaseSummary'])->name('monthly-purchase');
        Route::get('/gst', [ReportController::class, 'gstSummary'])->name('gst');
        Route::get('/ledger', [ReportController::class, 'partyLedger'])->name('ledger');
        Route::get('/stock', [ReportController::class, 'stockReport'])->name('stock');

        Route::get('/sales/export', [ReportController::class, 'exportSalesSummary'])->name('sales.export');
        Route::get('/purchase/export', [ReportController::class, 'exportPurchaseSummary'])->name('purchase.export');
        Route::get('/monthly-sales/export', [ReportController::class, 'exportMonthlySales'])->name('monthly-sales.export');
        Route::get('/monthly-purchase/export', [ReportController::class, 'exportMonthlyPurchase'])->name('monthly-purchase.export');
        Route::get('/gst/export', [ReportController::class, 'exportGstSummary'])->name('gst.export');
        Route::get('/stock/export', [ReportController::class, 'exportStockReport'])->name('stock.export');
        Route::get('/ledger/export', [ReportController::class, 'exportPartyLedger'])->name('ledger.export');
    });

    Route::middleware('permission:stock_management')->group(function () {
        Route::get('stocks', [\App\Http\Controllers\StockController::class, 'index'])->name('stocks.index');
        Route::post('stocks/{stock}/adjust', [\App\Http\Controllers\StockController::class, 'adjust'])->name('stocks.adjust');
        Route::get('stocks/{stock}', [\App\Http\Controllers\StockController::class, 'show'])->name('stocks.show');
    });

    Route::middleware('permission:admin_users')->group(function () {
        Route::resource('admin-users', AdminUserController::class)->parameters([
            'admin-users' => 'user'
        ]);
    });

    Route::resource('sub-admins', SubAdminController::class)->parameters([
        'sub-admins' => 'user'
    ]);

    Route::middleware('permission:activity_logs')->group(function () {
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
        Route::post('activity-logs/export', [ActivityLogController::class, 'export'])->name('activity-logs.export');
        Route::delete('activity-logs/clear', [ActivityLogController::class, 'clear'])->name('activity-logs.clear');
        Route::post('activity-logs/request-delete-otp', [ActivityLogController::class, 'requestDeleteOtp'])->name('activity-logs.request-delete-otp');
        Route::post('activity-logs/verify-delete-otp', [ActivityLogController::class, 'verifyDeleteOtp'])->name('activity-logs.verify-delete-otp');
        Route::delete('activity-logs/{activityLog}', [ActivityLogController::class, 'destroy'])->name('activity-logs.destroy');
    });

    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('settings/website', [SettingsController::class, 'editWebsite'])->name('settings.website.edit');
    Route::patch('settings/website', [SettingsController::class, 'updateWebsite'])->name('settings.website.update');

    Route::get('settings/invoice', [SettingsController::class, 'editInvoice'])->name('settings.invoice.edit');
    Route::patch('settings/invoice', [SettingsController::class, 'updateInvoice'])->name('settings.invoice.update');
});

require __DIR__.'/auth.php';
