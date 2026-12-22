<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Parrainage entre organisateurs, et domaine propre (marque blanche).
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('code_parrainage', 12)->nullable()->unique();
            $table->foreignId('parrainee_par_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->string('domaine', 190)->nullable()->unique();
            $table->timestamp('domaine_active_at')->nullable();
        });

        foreach (DB::table('organisations')->pluck('id') as $id) {
            DB::table('organisations')->where('id', $id)->update(['code_parrainage' => Str::lower(Str::random(10))]);
        }
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parrainee_par_id');
            $table->dropUnique(['code_parrainage']);
            $table->dropUnique(['domaine']);
            $table->dropColumn(['code_parrainage', 'domaine', 'domaine_active_at']);
        });
    }
};
