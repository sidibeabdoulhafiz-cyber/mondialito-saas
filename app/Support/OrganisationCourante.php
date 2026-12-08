<?php

namespace App\Support;

use App\Models\Organisation;

/**
 * Organisation active pour la requête (ou le job) en cours.
 *
 * Elle est définie par l'adresse visitée (sous-domaine) ou par l'espace organisateur Filament.
 * Les modèles métier sont filtrés sur elle ; sans organisation définie, toute requête sur ces
 * modèles échoue, sauf à l'intérieur de sansFiltre(), réservé aux traitements de plateforme.
 */
class OrganisationCourante
{
    private ?Organisation $organisation = null;

    private int $niveauSansFiltre = 0;

    public function definir(?Organisation $organisation): void
    {
        $this->organisation = $organisation;
    }

    public function get(): ?Organisation
    {
        return $this->organisation;
    }

    public function id(): ?int
    {
        return $this->organisation?->getKey();
    }

    public function estDefinie(): bool
    {
        return $this->organisation !== null;
    }

    /**
     * Exécute un traitement de plateforme qui voit les données de toutes les organisations.
     *
     * @template T
     *
     * @param  callable(): T  $traitement
     * @return T
     */
    public function sansFiltre(callable $traitement): mixed
    {
        $this->niveauSansFiltre++;

        try {
            return $traitement();
        } finally {
            $this->niveauSansFiltre--;
        }
    }

    public function filtreDesactive(): bool
    {
        return $this->niveauSansFiltre > 0;
    }

    /**
     * Exécute un traitement dans le contexte d'une organisation donnée (jobs, commandes, tests).
     *
     * @template T
     *
     * @param  callable(): T  $traitement
     * @return T
     */
    public function pour(Organisation $organisation, callable $traitement): mixed
    {
        $precedente = $this->organisation;
        $this->organisation = $organisation;

        try {
            return $traitement();
        } finally {
            $this->organisation = $precedente;
        }
    }
}
