<?php

use Illuminate\Support\Facades\Route;
use Platform\Webshop\Http\Controllers\Api\GuestController;

// Token-gesichert (/api/webshop/guest, api.auth). Team fest aus WEBSHOP_GUEST_TEAM_ID.
Route::prefix('guest')->name('webshop.api.guest.')->middleware('throttle:120,1')->group(function () {
    Route::get('/shops', [GuestController::class, 'shops'])->name('shops.index');
    Route::get('/shops/{shop}', [GuestController::class, 'shop'])->name('shops.show');
    // Zugangscodes nicht durchprobieren lassen.
    Route::post('/shops/{shop}/unlock', [GuestController::class, 'unlock'])->middleware('throttle:20,1')->name('shops.unlock');

    Route::post('/orders', [GuestController::class, 'placeOrder'])->middleware('throttle:20,1')->name('orders.store');
    Route::get('/orders/{uuid}', [GuestController::class, 'order'])->name('orders.show');
    Route::post('/orders/{uuid}/cancel', [GuestController::class, 'cancelOrder'])->middleware('throttle:10,1')->name('orders.cancel');
});
