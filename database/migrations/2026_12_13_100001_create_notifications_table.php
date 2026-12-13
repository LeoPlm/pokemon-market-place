<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications affichées sur le site (tâche n° 34). Table technique de Laravel (canal « database »),
 * comme sessions ou jobs : elle ne fait pas partie du MCD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');                 // classe de la notification
            $table->morphs('notifiable');           // destinataire
            $table->text('data');                   // titre, texte et lien, en JSON
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
