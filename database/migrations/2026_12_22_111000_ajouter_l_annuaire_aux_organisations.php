<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Annuaire public des tournois : une organisation peut en sortir.
     */
    public function up(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->boolean('dans_annuaire')->default(true));
    }

    public function down(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn('dans_annuaire'));
    }
};
