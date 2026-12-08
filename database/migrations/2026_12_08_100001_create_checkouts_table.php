<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entité Paiement (ajoutée au MCD le 08/12/2026, tâche n° 21) : une tentative de paiement d'une commande.
 *
 * Pourquoi une table à part ? La commande ne naît qu'une fois le paiement validé par le webhook Stripe (RG-20).
 * Entre le clic sur « Payer » et ce webhook, il faut pourtant garder :
 * - les montants calculés au moment du clic (RG-16), pour que la commande reprenne exactement ce qui a été payé ;
 * - l'adresse de livraison saisie par l'acheteur ;
 * - la réservation des annonces (RG-19) et sa date d'expiration (30 minutes).
 * Un paiement abandonné expire et libère ses annonces, sans jamais créer de commande.
 *
 * Associations :
 * - « Régler »   (Utilisateur 0,n — Paiement 1,1)  : buyer_id
 * - « Réserver » (Paiement 1,n — Annonce 0,1)      : listings.checkout_id, l'annonce réservée par ce paiement
 * - « Aboutir »  (Paiement 0,1 — Commande 0,1)     : order_id, rempli par le webhook (tâche n° 22)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkouts', function (Blueprint $table) {
            $table->id();                                                                         // id_paiement
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();             // Régler
            $table->foreignId('order_id')->nullable()->unique()->constrained()->restrictOnDelete(); // Aboutir

            $table->string('status', 20)->default('pending')->index();          // statut (App\Enums\CheckoutStatus)
            $table->string('stripe_checkout_session_id')->nullable()->unique(); // id_session_stripe (cs_…)
            $table->text('stripe_checkout_url')->nullable();                    // page de paiement hébergée par Stripe

            // Montants figés au moment du clic, en centimes (RG-14 à RG-17)
            $table->unsignedInteger('subtotal');
            $table->string('shipping_method', 20); // mode d'envoi retenu pour le lot (RG-15)
            $table->unsignedInteger('shipping_fee');
            $table->unsignedInteger('protection_fee');
            $table->unsignedInteger('total');

            // Adresse de livraison saisie dans le panier, recopiée ensuite dans la commande
            $table->string('shipping_first_name');
            $table->string('shipping_last_name');
            $table->string('shipping_address');
            $table->string('shipping_postal_code', 10);
            $table->string('shipping_city');
            $table->char('shipping_country', 2);

            $table->timestamp('expires_at')->index(); // fin de la réservation (RG-19 : 30 minutes)
            $table->timestamps();
        });

        Schema::table('listings', function (Blueprint $table) {
            // Réserver : le paiement en cours qui bloque l'annonce. Nul quand elle n'est pas réservée
            $table->foreignId('checkout_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE checkouts ADD CONSTRAINT chk_checkouts_total
                CHECK (total = subtotal + shipping_fee + protection_fee)');
        }
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checkout_id');
        });

        Schema::dropIfExists('checkouts');
    }
};
