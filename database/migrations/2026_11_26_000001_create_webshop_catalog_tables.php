<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sortiment: Kategorien, Produkte, Varianten, Allergene, Zusatzstoffe.
 *
 * Bewusst eigene Tabellen statt der von PausePlus: Der Webshop soll auch bei
 * Kunden laufen, die PausePlus nicht haben, und umgekehrt.
 *
 * Geld in Cent (ganze Zahlen) – keine Rundung im Speicher, und Mollie will
 * ohnehin einen exakten Betrag.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webshop_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['team_id', 'sort_order']);
        });

        Schema::create('webshop_products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()
                ->constrained('webshop_categories')->nullOnDelete();

            $table->string('name');
            $table->text('description')->nullable();
            $table->string('size_label')->nullable();        // "0,5 l PET", "1 Portion"
            $table->string('sku')->nullable();

            $table->unsignedInteger('price_cents');          // brutto
            $table->decimal('tax_rate', 5, 2);

            $table->boolean('is_vegetarian')->default(false);
            $table->boolean('is_vegan')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);

            // ContextFile aus platform-core, bewusst ohne FK (wie PausePlus)
            $table->unsignedBigInteger('image_context_file_id')->nullable();

            $table->timestamps();

            $table->index(['team_id', 'category_id']);
        });

        // Sorten: "Wrap – Hähnchen", "Tee – Pfefferminz". Ohne eigenen Preis
        // gilt der des Produkts.
        Schema::create('webshop_product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('webshop_products')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('price_cents')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        foreach (['allergens', 'additives'] as $art) {
            Schema::create("webshop_{$art}", function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
                $table->string('code', 20);                  // "A1", "9.1"
                $table->string('name');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['team_id', 'code']);
            });
        }

        Schema::create('webshop_product_allergen', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('webshop_products')->cascadeOnDelete();
            $table->foreignId('allergen_id')->constrained('webshop_allergens')->cascadeOnDelete();
            $table->primary(['product_id', 'allergen_id']);
        });

        Schema::create('webshop_product_additive', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('webshop_products')->cascadeOnDelete();
            $table->foreignId('additive_id')->constrained('webshop_additives')->cascadeOnDelete();
            $table->primary(['product_id', 'additive_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webshop_product_additive');
        Schema::dropIfExists('webshop_product_allergen');
        Schema::dropIfExists('webshop_additives');
        Schema::dropIfExists('webshop_allergens');
        Schema::dropIfExists('webshop_product_variants');
        Schema::dropIfExists('webshop_products');
        Schema::dropIfExists('webshop_categories');
    }
};
