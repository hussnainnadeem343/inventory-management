<?php

use App\Http\Controllers\Feed\FeedDecantingController;
use App\Http\Controllers\Feed\FeedHubController;
use App\Http\Controllers\Feed\FeedPosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'module:feed'])->prefix('feed')->name('feed.')->group(function () {

    // Pets & Feeds Module Hub (Launchpad)
    Route::get('/hub', FeedHubController::class)->name('hub');

    // 1. Feeds POS Counter
    Route::middleware('permission:feed.pos')->group(function () {
        Route::get('/pos', [FeedPosController::class, 'index'])->name('pos');
        Route::get('/pos/search', [FeedPosController::class, 'search'])->name('pos.search');
        Route::post('/pos', [FeedPosController::class, 'store'])->name('pos.store');
        Route::get('/pos/receipt/{sale}', [FeedPosController::class, 'receipt'])->name('pos.receipt');
    });

    // 2. Bulk Bag Decanting (Open Bag System)
    Route::middleware('permission:feed.decanting')->group(function () {
        Route::get('/decanting', [FeedDecantingController::class, 'index'])->name('decanting.index');
        Route::post('/decanting', [FeedDecantingController::class, 'store'])->name('decanting.store');
    });
});
