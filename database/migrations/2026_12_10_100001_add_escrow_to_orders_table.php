<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Séquestre et traçabilité de la commande (tâche n° 23, RG-21 à RG-24).
 *
 * - orders : identifiants Stripe du versement au vendeur (transfert, RG-24) et du remboursement de l'acheteur
 *   (RG-21, RG-22, RG-26), et la date de fin (terminée ou remboursée). Ils prouvent où est parti l'argent.
 * - order_status_history : chaque changement de statut d'une commande, avec sa date et son auteur
 *   (« chaque transition est tracée », AGENT.md §5). L'auteur est nul pour une action automatique
 *   (tâche planifiée) ou venue de Stripe (webhook).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('stripe_transfer_id')->nullable()->unique()->after('stripe_payment_intent_id'); // id_transfert_stripe
            $table->string('stripe_refund_id')->nullable()->unique()->after('stripe_transfer_id');          // id_remboursement_stripe
            $table->timestamp('closed_at')->nullable()->after('received_at');                              // date_cloture
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // auteur (nul : automatique)
            $table->string('from_status', 20)->nullable(); // nul à la naissance de la commande
            $table->string('to_status', 20);
            $table->string('note', 500)->nullable();       // motif (annulation, décision de litige…)
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_history');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['stripe_transfer_id']);
            $table->dropUnique(['stripe_refund_id']);
            $table->dropColumn(['stripe_transfer_id', 'stripe_refund_id', 'closed_at']);
        });
    }
};
