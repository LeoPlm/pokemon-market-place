<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Événements de webhook Stripe déjà reçus (tâche n° 22) : c'est ce qui rend le webhook idempotent.
 *
 * Stripe peut envoyer plusieurs fois le même événement (réseau coupé, réponse trop lente : il réessaie pendant
 * 3 jours). L'id de l'événement (evt_…) est la clé primaire : un second INSERT du même id est ignoré par la base,
 * même si les deux requêtes arrivent au même instant. Un paiement ne crée donc jamais deux commandes.
 *
 * Table technique, hors MCD : elle ne décrit pas le métier mais le dialogue avec le prestataire de paiement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id')->primary();          // id de l'événement Stripe (evt_…)
            $table->string('type', 100)->index();     // ex. checkout.session.completed
            $table->timestamp('processed_at')->nullable(); // rempli quand le job l'a traité sans erreur
            $table->timestamps();                     // created_at = date de réception
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
    }
};
