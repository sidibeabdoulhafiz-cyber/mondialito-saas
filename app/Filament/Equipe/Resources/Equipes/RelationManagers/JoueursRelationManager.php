<?php

namespace App\Filament\Equipe\Resources\Equipes\RelationManagers;

use App\Filament\Partage\JoueursDeLEquipe;

/**
 * Effectif vu par le président : il ajoute et corrige ses joueurs, et demande leur retrait.
 */
class JoueursRelationManager extends JoueursDeLEquipe
{
    protected function actionsDeLEspace(): array
    {
        return [
            $this->actionDemanderLeRetrait(),
            $this->actionAnnulerLaDemande(),
        ];
    }
}
