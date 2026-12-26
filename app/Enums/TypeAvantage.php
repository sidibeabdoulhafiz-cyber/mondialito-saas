<?php

namespace App\Enums;

use App\Models\Paiement;

/**
 * Ce que donne un code promo ou un parrainage.
 */
enum TypeAvantage: string
{
    case Pourcent = 'pourcent';
    case Montant = 'montant';
    case Mois = 'mois';
    case Conceptions = 'conceptions';

    public function libelle(): string
    {
        return match ($this) {
            self::Pourcent => 'Réduction en % sur l’abonnement',
            self::Montant => 'Réduction en F CFA sur l’abonnement',
            self::Mois => 'Mois d’abonnement offerts',
            self::Conceptions => 'Conceptions d’affiches offertes',
        };
    }

    public function decrire(int $valeur): string
    {
        return match ($this) {
            self::Pourcent => $valeur.' % de réduction sur l’abonnement',
            self::Montant => Paiement::francs($valeur).' de réduction sur l’abonnement',
            self::Mois => $valeur.' mois d’abonnement offert'.($valeur > 1 ? 's' : ''),
            self::Conceptions => $valeur.' conception'.($valeur > 1 ? 's' : '').' d’affiche offerte'.($valeur > 1 ? 's' : ''),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type): array => [$type->value => $type->libelle()])->all();
    }
}
