<?php

use Illuminate\Support\Facades\Route;

// Prefix + Middleware (web/auth/Modul-Guard) kommen aus ModuleRouter::group().
// Route-Namen daher voll qualifiziert ('webshop.*').

Route::get('/', \Platform\Webshop\Livewire\Dashboard::class)->name('webshop.dashboard');
Route::get('/aktionen/{shop}', \Platform\Webshop\Livewire\ShopOrders::class)->whereNumber('shop')->name('webshop.shops.orders');
