<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Un seul opérateur à la fois sur la feuille d'un match : qui a la main et jusqu'à quand.
     */
    public function up(): void
    {
        Schema::table('rencontres', function (Blueprint $table) {
            $table->foreignId('operateur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('operateur_jusqu_au')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rencontres', function (Blueprint $table) {
            $table->dropConstrainedForeignId('operateur_id');
            $table->dropColumn('operateur_jusqu_au');
        });
    }
};
