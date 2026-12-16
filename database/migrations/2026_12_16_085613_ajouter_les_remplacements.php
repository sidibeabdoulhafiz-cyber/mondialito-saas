<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remplacements au journal du match : le joueur qui entre. Une ligne annulée reste au journal.
     */
    public function up(): void
    {
        Schema::table('evenements_rencontre', function (Blueprint $table) {
            $table->foreignId('joueur_entrant_id')->nullable()->after('joueur_id')->constrained('joueurs')->nullOnDelete();
            $table->uuid()->nullable()->unique()->after('id');
            $table->timestamp('annule_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evenements_rencontre', function (Blueprint $table) {
            $table->dropConstrainedForeignId('joueur_entrant_id');
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'annule_at']);
        });
    }
};
