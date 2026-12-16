<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pages légales de chaque organisation (reprises de Mondialito Sports) : confidentialité, conditions, cookies.
     */
    public function up(): void
    {
        Schema::create('pages_legales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40);
            $table->string('titre', 120);
            $table->longText('contenu');
            $table->timestamps();
            $table->unique(['organisation_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages_legales');
    }
};
