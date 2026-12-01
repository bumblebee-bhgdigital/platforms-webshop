<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zwei Schalter, die vorher nur in der .env standen und damit nur über den
 * Server zu ändern waren: welches Team die Bestellseite bedient und ob zum
 * Testen ohne Bezahlung bestellt werden darf.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webshop_settings', function (Blueprint $t) {
            $t->boolean('guest_api_enabled')->default(false)->after('frontend_url');
            $t->boolean('without_payment')->default(false)->after('mollie_live_key');
        });
    }

    public function down(): void
    {
        Schema::table('webshop_settings', function (Blueprint $t) {
            $t->dropColumn(['guest_api_enabled', 'without_payment']);
        });
    }
};
