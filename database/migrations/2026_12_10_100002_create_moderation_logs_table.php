<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal de modération (tâche n° 31) : qui a fait quoi, sur quoi, quand et pourquoi.
 * Masquer ou réafficher une annonce ou un commentaire (RG-12), classer un signalement (US-20),
 * suspendre un compte (US-23), changer un rôle (US-24), trancher un litige (RG-26, tâche n° 33).
 * L'élément visé est polymorphe (subject_type + subject_id) : annonce, commentaire, signalement, utilisateur…
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderator_id')->nullable()->constrained('users')->restrictOnDelete(); // auteur (nul : automatique)
            $table->string('action', 30)->index(); // App\Enums\ModerationAction
            $table->morphs('subject');             // élément visé
            $table->string('reason', 500)->nullable(); // motif communiqué à l'auteur du contenu
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_logs');
    }
};
