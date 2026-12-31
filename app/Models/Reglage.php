<?php

namespace App\Models;

use App\Support\Marque;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglages de la plateforme, changés dans la console sans toucher au code.
 */
#[Fillable(['cle', 'valeur'])]
class Reglage extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'cle';

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valeur' => 'array'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defauts(): array
    {
        return [
            'mention' => 'Propulsé par '.Marque::nom(),
            'parrainage' => ['actif' => true, 'declencheur' => 'tournoi', 'parrain_type' => 'conceptions', 'parrain_valeur' => 2,
                'filleul_type' => 'conceptions', 'filleul_valeur' => 1, 'plafond' => 10],
            // Une organisation créée attend l'accord de la plateforme.
            'inscription' => ['immediate' => false, 'maximum' => 3],
            // Code de Google Search Console, pour suivre le référencement.
            'referencement' => ['google' => ''],
            'portefeuille' => ['delai_heures' => 72, 'retrait_minimum' => 5000],
            // SMS aux acheteurs, en plus de l'e-mail ; plafond par organisation et par mois.
            'sms' => ['achat' => false, 'billets' => true, 'paiement' => true, 'recu' => true, 'maximum' => 200],
        ];
    }

    public static function lire(string $cle): mixed
    {
        $valeur = static::query()->find($cle)?->valeur;
        $defaut = self::defauts()[$cle] ?? null;

        return is_array($defaut) ? [...$defaut, ...($valeur ?? [])] : ($valeur ?? $defaut);
    }

    public static function ecrire(string $cle, mixed $valeur): void
    {
        static::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
    }
}
