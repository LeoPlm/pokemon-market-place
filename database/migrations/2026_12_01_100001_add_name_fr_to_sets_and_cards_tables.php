<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Noms français du catalogue : le site est en français, mais les cartes Gen 1 sont référencées en anglais.
 * Ajout au MCD : attribut nom_fr sur Extension et sur Carte (à reporter dans Looping).
 * Nullable : certaines extensions n'existent pas en français dans TCGdex (Base Set 2, Gym Heroes…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->string('name_fr')->nullable()->after('name'); // nom_fr (ex. « Set de Base »)
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->string('name_fr')->nullable()->after('name'); // nom_fr (ex. « Dracaufeu »)
            $table->index('name_fr');                             // recherche par nom français
        });
    }

    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropIndex(['name_fr']);
            $table->dropColumn('name_fr');
        });

        Schema::table('sets', function (Blueprint $table) {
            $table->dropColumn('name_fr');
        });
    }
};
