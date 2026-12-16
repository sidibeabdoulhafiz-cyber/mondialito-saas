<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Règlement : suspension d'un match après N cartons jaunes cumulés (vide = pas de suspension au cumul).
     */
    public function up(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->unsignedTinyInteger('jaunes_avant_suspension')->nullable()->after('bareme_fair_play');
        });
    }

    public function down(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->dropColumn('jaunes_avant_suspension');
        });
    }
};
