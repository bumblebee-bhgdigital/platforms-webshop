<?php

use Illuminate\Support\Facades\Route;
use Platform\Webshop\Http\Controllers\ReceiptController;

// Öffentlich (ohne Login), nur mit gültiger Signatur.
Route::get('/beleg/{uuid}', ReceiptController::class)
    ->middleware('signed')
    ->name('webshop.receipt');
