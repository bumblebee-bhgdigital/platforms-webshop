<?php

use Illuminate\Support\Facades\Route;

// Prefix + Middleware (web/auth/Modul-Guard) kommen aus ModuleRouter::group().
// Route-Namen daher voll qualifiziert ('webshop.*').

Route::get('/', \Platform\Webshop\Livewire\Dashboard::class)->name('webshop.dashboard');
Route::get('/bestellungen', \Platform\Webshop\Livewire\Operations::class)->name('webshop.operations');
Route::get('/aktionen', \Platform\Webshop\Livewire\ShopList::class)->name('webshop.shops.index');
Route::get('/umsatz', \Platform\Webshop\Livewire\Finance::class)->name('webshop.finance');
Route::get('/aktionen/{shop}', \Platform\Webshop\Livewire\ShopOrders::class)->whereNumber('shop')->name('webshop.shops.orders');
Route::get('/aktionen/{shop}/einrichtung', \Platform\Webshop\Livewire\ShopSetup::class)->whereNumber('shop')->name('webshop.shops.setup');
Route::get('/artikel', \Platform\Webshop\Livewire\Products::class)->name('webshop.products');
Route::get('/einstellungen', \Platform\Webshop\Livewire\Settings::class)->name('webshop.settings');
Route::get('/einstellungen/allergene', \Platform\Webshop\Livewire\Declarations::class)->name('webshop.settings.declarations');
