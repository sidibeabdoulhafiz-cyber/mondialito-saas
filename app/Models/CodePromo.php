<?php

namespace App\Models;

use App\Enums\TypeAvantage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Code promo de la plateforme, avec son apporteur s'il y en a un.
 */
#[Fillable(['code', 'apporteur', 'type', 'valeur', 'forfait_id', 'debut', 'fin', 'max_utilisations', 'est_actif', 'titre', 'est_public'])]
class CodePromo extends Model
{
    protected $table = 'codes_promo';

    protected static function booted(): void
    {
        static::saving(fn (CodePromo $code) => $code->code = self::normaliser($code->code));
    }

    public static function normaliser(string $code): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', $code));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TypeAvantage::class, 'valeur' => 'integer', 'debut' => 'date', 'fin' => 'date', 'max_utilisations' => 'integer', 'est_actif' => 'boolean', 'est_public' => 'boolean'];
    }

    public function estValable(): bool
    {
        return $this->est_actif && ! $this->debut?->isFuture() && ! ($this->fin && $this->fin->isBefore(today()));
    }

    /**
     * Codes annoncés à tous les organisateurs, valables et pas encore épuisés.
     *
     * @return Collection<int, CodePromo>
     */
    public static function annonces(): Collection
    {
        $utilisations = DB::table('avantages')->selectRaw('count(*)')->whereColumn('code_promo_id', 'codes_promo.id');

        return static::query()->with('forfait')->where('est_public', true)->where('est_actif', true)
            ->select('codes_promo.*')->selectSub($utilisations, 'utilisations')->latest('id')->get()
            ->filter(fn (CodePromo $code): bool => $code->estValable() && ($code->max_utilisations === null || $code->utilisations < $code->max_utilisations))->values();
    }

    /**
     * Forfait et date limite, en clair.
     */
    public function conditions(): string
    {
        return ($this->forfait ? 'Sur le forfait '.$this->forfait->nom : 'Sur tous les forfaits').($this->fin ? ', jusqu’au '.$this->fin->translatedFormat('j F Y') : '').'.';
    }

    /**
     * @return BelongsTo<Forfait, $this>
     */
    public function forfait(): BelongsTo
    {
        return $this->belongsTo(Forfait::class);
    }
}
