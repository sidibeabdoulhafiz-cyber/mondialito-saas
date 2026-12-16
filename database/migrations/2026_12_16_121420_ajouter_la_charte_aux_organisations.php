<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Charte d'une organisation : son logo et sa couleur (tirée du logo), utilisés dans son espace.
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('telephone');
            $table->string('couleur', 7)->nullable()->after('logo');
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn(['logo', 'couleur']);
        });
    }
};
