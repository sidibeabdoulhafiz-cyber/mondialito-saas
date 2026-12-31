<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accès ouverts ou fermés à une organisation en dehors de son forfait, et blocage d'un compte sans le supprimer.
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table): void {
            $table->json('fonctions_forcees')->nullable();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('bloque_at')->nullable();
            $table->string('motif_blocage', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn('fonctions_forcees'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['bloque_at', 'motif_blocage']));
    }
};
