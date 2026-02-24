<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\Accounting\AccountController;
use App\Http\Controllers\Accounting\JournalController;
use Illuminate\Support\Facades\Route;

// ─── Public ───────────────────────────────────────────────────────────────────

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
});

// ─── Protected (requires Sanctum token) ──────────────────────────────────────

Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me',     [AuthController::class, 'me']);
    });

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index']);

    // ── Master Data ───────────────────────────────────────────────────────────

    Route::apiResource('warehouses', WarehouseController::class);

    Route::prefix('products')->group(function () {
        Route::get('search',         [ProductController::class, 'search']);   // GET /products/search?q=
        Route::get('{id}/stock',     [ProductController::class, 'stock']);    // GET /products/{id}/stock
    });
    Route::apiResource('products', ProductController::class);

    Route::prefix('contacts')->group(function () {
        Route::get('customers', [ContactController::class, 'customers']);     // GET /contacts/customers
        Route::get('suppliers', [ContactController::class, 'suppliers']);     // GET /contacts/suppliers
    });
    Route::apiResource('contacts', ContactController::class)->except(['destroy']);

    // ── Stock ─────────────────────────────────────────────────────────────────

    Route::prefix('stock')->group(function () {
        Route::get('/',                              [StockController::class, 'index']);           // GET  /stock
        Route::get('{productId}/movements',          [StockController::class, 'movements']);       // GET  /stock/{id}/movements
        Route::post('transfers',                     [StockController::class, 'createTransfer']);  // POST /stock/transfers
        Route::post('transfers/{id}/send',           [StockController::class, 'sendTransfer']);    // POST /stock/transfers/{id}/send
        Route::post('transfers/{id}/complete',       [StockController::class, 'completeTransfer']);// POST /stock/transfers/{id}/complete
        Route::post('transfers/{id}/cancel',         [StockController::class, 'cancelTransfer']); // POST /stock/transfers/{id}/cancel
    });

    // ── Sales ─────────────────────────────────────────────────────────────────

    Route::prefix('invoices')->group(function () {
        Route::get('/',              [InvoiceController::class, 'index']);    // GET  /invoices
        Route::post('/',             [InvoiceController::class, 'store']);    // POST /invoices
        Route::get('{id}',           [InvoiceController::class, 'show']);     // GET  /invoices/{id}
        Route::put('{id}',           [InvoiceController::class, 'update']);   // PUT  /invoices/{id}
        Route::post('{id}/confirm',  [InvoiceController::class, 'confirm']); // POST /invoices/{id}/confirm
        Route::post('{id}/payments', [InvoiceController::class, 'pay']);     // POST /invoices/{id}/payments
        Route::post('{id}/cancel',   [InvoiceController::class, 'cancel']);  // POST /invoices/{id}/cancel
    });

    // ── Purchasing ────────────────────────────────────────────────────────────

    Route::prefix('purchase-orders')->group(function () {
        Route::get('/',              [PurchaseOrderController::class, 'index']);   // GET  /purchase-orders
        Route::post('/',             [PurchaseOrderController::class, 'store']);   // POST /purchase-orders
        Route::get('{id}',           [PurchaseOrderController::class, 'show']);    // GET  /purchase-orders/{id}
        Route::post('{id}/send',     [PurchaseOrderController::class, 'send']);    // POST /purchase-orders/{id}/send
        Route::post('{id}/receive',  [PurchaseOrderController::class, 'receive']); // POST /purchase-orders/{id}/receive
        Route::post('{id}/payments', [PurchaseOrderController::class, 'pay']);     // POST /purchase-orders/{id}/payments
        Route::post('{id}/cancel',   [PurchaseOrderController::class, 'cancel']);  // POST /purchase-orders/{id}/cancel
    });

    // ── Accounting ────────────────────────────────────────────────────────────

    Route::prefix('accounting')->group(function () {
        // Chart of Accounts
        Route::get('accounts',       [AccountController::class, 'index']);    // GET  /accounting/accounts
        Route::post('accounts',      [AccountController::class, 'store']);    // POST /accounting/accounts
        Route::put('accounts/{id}',  [AccountController::class, 'update']);   // PUT  /accounting/accounts/{id}
        Route::delete('accounts/{id}', [AccountController::class, 'destroy']);// DELETE /accounting/accounts/{id}

        // Journals (read-only — auto-generated by services)
        Route::get('journals',       [JournalController::class, 'index']);    // GET  /accounting/journals
        Route::get('journals/{id}',  [JournalController::class, 'show']);     // GET  /accounting/journals/{id}

        // Reports
        Route::get('reports/balance-sheet', [JournalController::class, 'balanceSheet']);  // GET /accounting/reports/balance-sheet?as_of=
        Route::get('reports/profit-loss',   [JournalController::class, 'profitAndLoss']); // GET /accounting/reports/profit-loss?from=&to=
    });

});