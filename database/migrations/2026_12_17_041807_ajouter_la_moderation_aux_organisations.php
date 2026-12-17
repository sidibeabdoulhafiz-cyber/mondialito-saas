<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Console plateforme : validation et suspension des organisations, tracées.
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->timestamp('valide_at')->nullable();
            $table->timestamp('suspendu_at')->nullable();
            $table->string('motif_suspension', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn(['valide_at', 'suspendu_at', 'motif_suspension']);
        });
    }
};
