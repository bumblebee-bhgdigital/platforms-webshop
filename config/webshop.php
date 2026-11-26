<?php

return [

    /**
     * Routing – wie die übrigen Module über den Pfad (…/webshop/…).
     */
    'routing' => [
        'mode'   => env('WEBSHOP_MODE', 'path'),
        'prefix' => 'webshop',
    ],

    'guard' => 'web',

    'navigation' => [
        'route' => 'webshop.dashboard',
        'icon'  => 'heroicon-o-shopping-bag',
        'order' => 55,
    ],

    /**
     * Erlaubte Steuersätze je Artikel.
     */
    'tax_rates' => [7.0, 19.0],
];
