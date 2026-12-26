<?php

namespace App\Models;

use App\Enums\Fonction;
use App\Enums\TypeConception;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Pennant\Feature;

/**
 * Forfait de la plateforme (Gratuit, Pro, Pro Max…) : prix, limites et fonctions, réglés par le super-administrateur.
 * Une limite vide veut dire « illimité ».
 */
#[Fillable(['slug', 'nom', 'prix', 'commission', 'periode', 'max_tournois_actifs', 'max_staff', 'mention_plateforme', 'fonctions', 'par_defaut', 'ordre',
    'description', 'avantages', 'mis_en_avant', 'est_visible', 'affiches_types', 'affiches_par_mois', 'affiches_partenaires', 'affiches_impression', 'conceptions'])]
class Forfait extends Model
{
    /** @var array<string, string> */
    public const PERIODES = ['tournoi' => 'par tournoi', 'an' => 'par an', 'mois' => 'par mois'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prix' => 'integer',
            'commission' => 'decimal:2',
            'max_tournois_actifs' => 'integer',
            'max_staff' => 'integer',
            'mention_plateforme' => 'boolean',
            'fonctions' => 'array',
            'par_defaut' => 'boolean',
            'avantages' => 'array',
            'mis_en_avant' => 'boolean',
            'est_visible' => 'boolean',
            'affiches_types' => 'array',
            'affiches_par_mois' => 'integer',
            'affiches_partenaires' => 'integer',
            'affiches_impression' => 'boolean',
            'conceptions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Forfait $forfait): void {
            if ($forfait->par_defaut) {
                static::query()->whereKeyNot($forfait->getKey() ?? 0)->update(['par_defaut' => false]);
            }
        });

        // Les drapeaux Pennant se recalculent quand un forfait change.
        static::saved(fn () => Feature::purge(array_map(fn (Fonction $fonction): string => $fonction->drapeau(), Fonction::cases())));
    }

    public static function parDefaut(): ?self
    {
        return static::query()->where('par_defaut', true)->first();
    }

    public function inclut(Fonction $fonction): bool
    {
        return in_array($fonction->value, $this->fonctions ?? [], true);
    }

    /**
     * Conceptions comprises par tournoi : null = illimité, 0 = non compris.
     */
    public function conceptionsComprises(TypeConception $type): ?int
    {
        $limites = $this->conceptions ?? [];

        return array_key_exists($type->value, $limites) ? ($limites[$type->value] === null ? null : (int) $limites[$type->value]) : 0;
    }

    public function prixAffiche(): string
    {
        if ($this->prix === 0) {
            return '0 F CFA';
        }

        return number_format($this->prix, 0, ',', ' ').' F CFA'.($this->periode ? ' '.(self::PERIODES[$this->periode] ?? $this->periode) : '');
    }

    /**
     * @return HasMany<Organisation, $this>
     */
    public function organisations(): HasMany
    {
        return $this->hasMany(Organisation::class);
    }
}
