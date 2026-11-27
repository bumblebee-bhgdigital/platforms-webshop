<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etappe 4: Erstattungen als eigene Bewegung.
 *
 * In PausePlus stand nur ein Betrag an der Zahlung, und der DATEV-Export hat
 * eine Teilerstattung als volle gebucht. Hier ist jede Erstattung eine Zeile:
 * wann, wie viel, warum, von wem – und ob Mollie sie angenommen hat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webshop_refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('webshop_orders')->cascadeOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained('webshop_payments')->nullOnDelete();
            // ausgelöst = von uns angestoßen; extern = im Mollie-Dashboard oder Rückbuchung der Bank
            $t->string('source', 20)->default('triggered');
            $t->string('provider_refund_id')->nullable();
            $t->unsignedInteger('amount_cents');
            // pending | refunded | failed | charged_back
            $t->string('status', 20);
            $t->string('reason')->nullable();
            $t->text('error')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['order_id']);
        });

        Schema::table('webshop_orders', function (Blueprint $t) {
            // team | customer | payment | external – wer hat storniert?
            $t->string('cancelled_by', 20)->nullable()->after('cancel_reason');
            $t->string('cancel_mail_status', 40)->nullable()->after('mail_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('webshop_orders', function (Blueprint $t) {
            $t->dropColumn(['cancelled_by', 'cancel_mail_status']);
        });
        Schema::dropIfExists('webshop_refunds');
    }
};
