<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Décors de fête de l'accueil (repris de Mondialito Sports) : « auto », « oui » ou « non ».
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('decor_noel', 4)->default('auto');
            $table->string('decor_nouvel_an', 4)->default('auto');
        });
    }

    public function down(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn(['decor_noel', 'decor_nouvel_an']));
    }
};
