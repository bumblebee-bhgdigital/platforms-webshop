<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aktionen (Shops), Lieferzeiten, Sortiment je Aktion, Stände, Zugangscodes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webshop_shops', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();

            $table->string('name');                          // "HERA 2027"
            $table->string('slug');                          // "hera-2027"
            $table->text('description')->nullable();
            $table->text('notice')->nullable();              // Hinweis im Shop

            // draft | announced | open | closed | archived
            $table->string('status')->default('draft');

            // Aktionstage. Eintägig: first_day = last_day.
            $table->date('first_day');
            $table->date('last_day');

            // Bestellschluss: fest (order_deadline_at) ODER relativ zum ersten
            // Aktionstag (deadline_days_before + deadline_time).
            $table->string('deadline_mode')->default('fixed'); // fixed | relative
            $table->dateTime('order_deadline_at')->nullable();
            $table->unsignedSmallInteger('deadline_days_before')->nullable();
            $table->time('deadline_time')->nullable();

            // Storno durch den Kunden: none | until_deadline
            $table->string('cancellation_mode')->default('none');

            // Stand: list = nur aus der Standliste, free = Freitext,
            // list_or_free = Liste mit Ausweg "mein Stand fehlt".
            $table->boolean('requires_stand')->default(true);
            $table->string('stand_mode')->default('list_or_free');

            $table->timestamps();

            $table->unique(['team_id', 'slug']);
        });

        Schema::create('webshop_delivery_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('webshop_shops')->cascadeOnDelete();
            $table->date('date');
            $table->time('time_from');
            $table->time('time_to')->nullable();
            $table->string('label')->nullable();
            $table->unsignedInteger('capacity')->nullable(); // Lieferungen; null = unbegrenzt
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['shop_id', 'date', 'time_from']);
        });

        Schema::create('webshop_shop_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('webshop_shops')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('webshop_products')->cascadeOnDelete();
            $table->unsignedInteger('price_cents')->nullable(); // null = Produktpreis
            $table->unsignedInteger('max_quantity')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'product_id']);
        });

        Schema::create('webshop_stands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('webshop_shops')->cascadeOnDelete();
            $table->string('number');                        // "A12"
            $table->string('number_sort');                   // "a00000012" – natürliche Reihenfolge
            $table->string('company')->nullable();
            $table->string('area')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'number']);
            $table->index(['shop_id', 'number_sort']);
        });

        Schema::create('webshop_access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('webshop_shops')->cascadeOnDelete();

            $table->string('code');                          // wie angezeigt: "HERA2027"
            $table->string('code_normalized');               // "HERA2027" – Großbuchstaben, ohne Leerzeichen
            $table->uuid('invite_token')->unique();          // für den Einladungslink
            $table->string('label')->nullable();

            $table->unsignedInteger('max_uses')->nullable(); // null = Sammelcode
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();

            // Vorbelegung (Einzelcode je Aussteller)
            $table->string('prefill_company')->nullable();
            $table->foreignId('prefill_stand_id')->nullable()
                ->constrained('webshop_stands')->nullOnDelete();

            $table->timestamps();

            $table->unique(['shop_id', 'code_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webshop_access_codes');
        Schema::dropIfExists('webshop_stands');
        Schema::dropIfExists('webshop_shop_products');
        Schema::dropIfExists('webshop_delivery_slots');
        Schema::dropIfExists('webshop_shops');
    }
};
