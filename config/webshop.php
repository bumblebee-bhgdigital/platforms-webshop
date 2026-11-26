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

    /**
     * Gast-API (/api/webshop/guest/*) fürs Shop-Frontend. Das Team kommt fest
     * von hier, nie aus dem Token – eine Instanz bedient genau ein Team.
     * Ohne Team ist die API aus (503).
     */
    'guest_api' => [
        'team_id' => env('WEBSHOP_GUEST_TEAM_ID'),
    ],

    /**
     * Mollie-Schlüssel, falls in den Webshop-Einstellungen keiner steht
     * (Demo, Entwicklung). Im Betrieb gehört er in die Einstellungen.
     */
    'mollie' => [
        'api_key' => env('WEBSHOP_MOLLIE_KEY'),
    ],

    'payment' => [
        // Nur Entwicklung/Demo: ohne Zahlungsanbieter sofort bestätigen.
        'without_payment' => (bool) env('WEBSHOP_WITHOUT_PAYMENT', false),
    ],
];
