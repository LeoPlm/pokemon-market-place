<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Litiges et SAV (tâche n° 33).
 *
 * - dispute_photos : photos jointes par l'acheteur à l'ouverture du litige (US-08 : carte abîmée, non conforme).
 *   Stockées sur le disque privé : seuls l'acheteur, le vendeur et l'équipe peuvent les voir (DisputePolicy::view).
 * - dispute_messages : fil d'échange du litige entre l'acheteur, le vendeur et l'équipe de modération.
 * - support_requests : réclamations envoyées par le formulaire de contact / SAV (RG-27), rattachables à une
 *   commande, ouvertes aussi aux visiteurs (user_id nul).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispute_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('dispute_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('content', 2000);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('support_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();  // nul : visiteur
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); // commande concernée (RG-27)
            $table->string('name', 100);
            $table->string('email');
            $table->string('subject', 150);
            $table->text('message');
            $table->string('status', 20)->default('open')->index(); // open, closed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_requests');
        Schema::dropIfExists('dispute_messages');
        Schema::dropIfExists('dispute_photos');
    }
};
