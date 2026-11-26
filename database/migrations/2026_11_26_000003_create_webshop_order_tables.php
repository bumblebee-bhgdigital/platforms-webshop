<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etappe 2: Bestellungen, Zahlungen, Einstellungen, Nummernkreise.
 *
 * Alles, was auf einem Beleg steht, wird eingefroren (Name, Preis, Steuersatz,
 * Lieferzeit, Stand). Ändert jemand nach der Bestellung den Artikel, bleibt
 * die Bestellung, wie sie war.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webshop_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained('teams')->cascadeOnDelete();
            $t->boolean('mollie_enabled')->default(false);
            $t->string('mollie_mode', 10)->default('test');
            $t->text('mollie_test_key')->nullable();
            $t->text('mollie_live_key')->nullable();
            $t->unsignedBigInteger('mail_channel_id')->nullable();
            $t->json('issuer')->nullable();
            $t->string('frontend_url')->nullable();
            $t->string('order_number_prefix', 20)->default('WS');
            $t->unsignedInteger('invoice_threshold_cents')->default(25000);
            $t->text('receipt_footer')->nullable();
            $t->timestamps();
        });

        Schema::create('webshop_number_sequences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->string('key', 50);
            $t->unsignedInteger('last_value')->default(0);
            $t->timestamps();
            $t->unique(['team_id', 'key']);
        });

        Schema::create('webshop_orders', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('shop_id')->constrained('webshop_shops')->restrictOnDelete();
            $t->string('number', 40);
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('access_code_id')->nullable()->constrained('webshop_access_codes')->nullOnDelete();
            $t->foreignId('stand_id')->nullable()->constrained('webshop_stands')->nullOnDelete();
            $t->string('stand_number', 50)->nullable();
            $t->string('company')->nullable();
            $t->string('contact_name');
            $t->string('email');
            $t->string('phone', 40)->nullable();
            $t->text('notes')->nullable();
            $t->string('billing_street')->nullable();
            $t->string('billing_zip', 20)->nullable();
            $t->string('billing_city')->nullable();
            $t->unsignedInteger('total_cents');
            $t->json('tax_totals');
            $t->boolean('needs_invoice')->default(false);
            $t->timestamp('legal_accepted_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->string('mail_status', 40)->nullable();
            $t->timestamp('mail_sent_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'number']);
            $t->index(['shop_id', 'status']);
        });

        Schema::create('webshop_order_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('webshop_orders')->cascadeOnDelete();
            $t->foreignId('slot_id')->nullable()->constrained('webshop_delivery_slots')->nullOnDelete();
            $t->date('date');
            $t->time('time_from');
            $t->time('time_to')->nullable();
            $t->string('label');
            $t->unsignedInteger('subtotal_cents');
            $t->timestamps();
            $t->index(['slot_id']);
        });

        Schema::create('webshop_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('webshop_orders')->cascadeOnDelete();
            $t->foreignId('delivery_id')->constrained('webshop_order_deliveries')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('webshop_products')->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('webshop_product_variants')->nullOnDelete();
            $t->string('name');
            $t->string('variant_name')->nullable();
            $t->string('size_label')->nullable();
            $t->unsignedInteger('unit_price_cents');
            $t->decimal('tax_rate', 5, 2);
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('line_total_cents');
            $t->timestamps();
        });

        Schema::create('webshop_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('webshop_orders')->cascadeOnDelete();
            $t->string('provider', 20)->default('mollie');
            $t->string('provider_id')->nullable()->unique();
            $t->string('mode', 10)->nullable();
            $t->unsignedInteger('amount_cents');
            $t->string('currency', 3)->default('EUR');
            $t->string('status', 30);
            $t->string('method', 40)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedInteger('refunded_cents')->default(0);
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webshop_payments');
        Schema::dropIfExists('webshop_order_items');
        Schema::dropIfExists('webshop_order_deliveries');
        Schema::dropIfExists('webshop_orders');
        Schema::dropIfExists('webshop_number_sequences');
        Schema::dropIfExists('webshop_settings');
    }
};
