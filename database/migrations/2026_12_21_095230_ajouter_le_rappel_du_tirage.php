<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rappel du tirage au sort (repris de Mondialito Sports) : la date d'envoi évite un second rappel automatique.
     */
    public function up(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->timestamp('tirage_rappel_envoye_at')->nullable()->after('tirage_rappel_auto');
        });
    }

    public function down(): void
    {
        Schema::table('tournois', fn (Blueprint $table) => $table->dropColumn('tirage_rappel_envoye_at'));
    }
};
