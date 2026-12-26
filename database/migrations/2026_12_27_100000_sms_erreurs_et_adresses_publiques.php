<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * SMS et erreurs suivis par la plateforme ; les adresses publiques des présidents et des annonces ne montrent plus
     * de numéro qui se devine (cahier des charges : identifiants publics ULID).
     */
    public function up(): void
    {
        Schema::create('sms_journal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('objet', 20);
            // Numéro masqué : le journal sert à compter, pas à garder les numéros des clients.
            $table->string('destinataire', 30);
            $table->unsignedTinyInteger('parties')->default(1);
            $table->string('statut', 20);
            $table->boolean('est_test')->default(false);
            $table->string('erreur', 500)->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'created_at']);
        });

        Schema::create('erreurs_application', function (Blueprint $table) {
            $table->id();
            $table->string('empreinte', 64)->unique();
            $table->string('classe');
            $table->text('message');
            $table->string('endroit', 500);
            $table->string('page', 500)->nullable();
            $table->unsignedInteger('nombre')->default(1);
            $table->timestamp('derniere_at');
            $table->timestamp('alerte_at')->nullable();
            $table->timestamp('resolue_at')->nullable();
            $table->timestamps();
        });

        foreach (['users', 'annonces'] as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->ulid('ulid')->nullable()->unique());
            DB::table($nom)->select('id')->orderBy('id')->chunkById(500, function ($lignes) use ($nom): void {
                foreach ($lignes as $ligne) {
                    DB::table($nom)->where('id', $ligne->id)->update(['ulid' => Str::lower((string) Str::ulid())]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'annonces'] as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->dropUnique(['ulid']));
            Schema::table($nom, fn (Blueprint $table) => $table->dropColumn('ulid'));
        }

        Schema::dropIfExists('erreurs_application');
        Schema::dropIfExists('sms_journal');
    }
};
