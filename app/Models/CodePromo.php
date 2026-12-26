<?php

namespace App\Models;

use App\Enums\TypeAvantage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Code promo de la plateforme, avec son apporteur s'il y en a un.
 */
#[Fillable(['code', 'apporteur', 'type', 'valeur', 'forfait_id', 'debut', 'fin', 'max_utilisations', 'est_actif'])]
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
        return ['type' => TypeAvantage::class, 'valeur' => 'integer', 'debut' => 'date', 'fin' => 'date', 'max_utilisations' => 'integer', 'est_actif' => 'boolean'];
    }

    public function estValable(): bool
    {
        return $this->est_actif && ! $this->debut?->isFuture() && ! ($this->fin && $this->fin->isBefore(today()));
    }

    /**
     * @return BelongsTo<Forfait, $this>
     */
    public function forfait(): BelongsTo
    {
        return $this->belongsTo(Forfait::class);
    }
}
