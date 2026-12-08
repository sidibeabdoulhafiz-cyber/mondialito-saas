<?php

namespace App\Exceptions;

use DomainException;

/**
 * Une action sur un tournoi contredit ses règles (changement de statut interdit, format figé…).
 * Le message est destiné à l'organisateur.
 */
class RegleTournoiEnfreinte extends DomainException
{
    /**
     * @param  list<string>  $raisons
     */
    public function __construct(string $message, public readonly array $raisons = [])
    {
        parent::__construct($message);
    }
}
