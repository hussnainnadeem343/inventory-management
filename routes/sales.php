<?php

use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sales\SaleReturnController;
use App\Http\Controllers\Sales\SalesHubController;
use Illuminate\Support\Facades\Route;

// Sales & POS Module Hub (Launchpad)
Route::get('/sales-hub', SalesHubController::class)->name('sales.hub')->middleware(['module:pos', 'permission:pos.access,sales.view_invoices']);

// POS & Multi-Item Sales
Route::middleware('permission:pos.access')->group(function () {
    Route::get('/pos', [SaleController::class, 'create'])->name('pos');
    Route::get('/sales/create', [SaleController::class, 'create'])->name('sales.create');
    Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
    Route::post('/sales-returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
    Route::get('/sales-returns/invoice-items/{sale}', [SaleReturnController::class, 'invoiceItems'])->name('sales.returns.invoice-items');
});

// Invoices History, Receipts & Credit Collection
Route::middleware('permission:sales.view_invoices')->group(function () {
    Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
});

Route::middleware('permission:pos.access,sales.view_invoices')->group(function () {
    Route::post('/sales/{sale}/collect-payment', [SaleController::class, 'collectPayment'])->name('sales.collect-payment');

    Route::get('/sales-returns', [SaleReturnController::class, 'index'])->name('sales.returns.index');
    Route::get('/sales-returns/{saleReturn}', [SaleReturnController::class, 'show'])->name('sales.returns.show');
    Route::get('/sales-returns/{saleReturn}/receipt', [SaleReturnController::class, 'receipt'])->name('sales.returns.receipt');

    Route::get('/customers', [CustomerController::class, 'index'])->name('sales.customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('sales.customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('sales.customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('sales.customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('sales.customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('sales.customers.update');
    Route::post('/customers/{customer}/collect-payment', [CustomerController::class, 'collectPayment'])->name('sales.customers.collect-payment');
});
