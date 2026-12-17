<?php

namespace App\Support\Push;

use App\Enums\Fonction;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\Actualite;
use App\Models\But;
use App\Models\Carton;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alertes automatiques (repris de Mondialito Sports : AlertesPush) : article publié, coup d'envoi, but, carton,
 * score final, inscriptions ouvertes. Envoyées après l'enregistrement ; une erreur n'empêche jamais la saisie.
 */
final class AlertesPush
{
    /**
     * Le site propose les alertes : fonction comprise dans le forfait et clés de la plateforme créées.
     */
    public static function disponibles(Organisation $organisation): bool
    {
        return $organisation->aLaFonction(Fonction::Notifications) && filled(config('services.webpush.cle_publique'));
    }

    /**
     * Après l'enregistrement, dans l'organisation de l'élément (le rappel peut s'exécuter hors de son contexte).
     */
    private static function apres(Model $element, callable $traitement): void
    {
        $organisation = $element->organisation;

        if (! $organisation instanceof Organisation) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => app(OrganisationCourante::class)->pour($organisation, $traitement), report: true));
    }

    private static function notificateur(): Notificateur
    {
        return app(Notificateur::class);
    }

    public static function actualite(Actualite $actualite): void
    {
        if (! $actualite->est_publie || ($actualite->published_at && $actualite->published_at->isFuture())
            || ! ($actualite->wasRecentlyCreated || $actualite->wasChanged(['est_publie', 'published_at']))) {
            return;
        }

        self::apres($actualite, fn () => self::notificateur()->automatique('actualite_publiee', $actualite, 'actualites',
            $actualite->categorie ? Str::limit($actualite->categorie, 40).' · '.$actualite->organisation->nom : 'Nouvel article',
            Str::limit($actualite->titre, 200), '/actualites/'.$actualite->slug));
    }

    public static function rencontre(Rencontre $rencontre): void
    {
        if (! $rencontre->wasChanged('statut') || ! in_array($rencontre->statut, [StatutRencontre::EnCours, StatutRencontre::Termine], true)) {
            return;
        }

        self::apres($rencontre, function () use ($rencontre): void {
            $match = self::matchPublic($rencontre->fresh());

            if (! $match) {
                return;
            }

            $url = '/tournois/'.$match->tournoi->slug;

            if ($match->statut === StatutRencontre::EnCours) {
                self::notificateur()->automatique('match_commence', $match, 'matchs',
                    'Coup d’envoi : '.$match->affiche(), $match->tournoi->nom.($match->terrain ? ' · '.$match->terrain : '').'. Suivez le score en direct.',
                    $url, $match->tournoi_id);

                return;
            }

            self::notificateur()->automatique('match_termine', $match, 'matchs',
                'Score final : '.$match->equipeDomicile->nom.' '.(int) $match->score_domicile.' – '.(int) $match->score_exterieur.' '.$match->equipeExterieur->nom,
                $match->tournoi->nom.' : résultats et classement à jour.', $url, $match->tournoi_id);
        });
    }

    /**
     * But saisi pendant le match : alerte aux personnes qui suivent le tournoi.
     */
    public static function but(But $but): void
    {
        self::apres($but, function () use ($but): void {
            $match = self::matchPublic($but->rencontre()->first());

            if (! $match || $match->statut !== StatutRencontre::EnCours) {
                return;
            }

            $but->loadMissing(['joueur', 'equipe']);
            $precision = match ($but->type) {
                TypeBut::ContreSonCamp => ' (contre son camp)',
                TypeBut::Penalty => ' (penalty)',
                default => '',
            };

            self::notificateur()->automatique('but', $but, null,
                'But ! '.$match->equipeDomicile->nom.' '.(int) $match->score_domicile.' – '.(int) $match->score_exterieur.' '.$match->equipeExterieur->nom,
                ($but->joueur?->nomComplet() ?: 'But').$precision.($but->equipe ? ' · '.$but->equipe->nom : '').($but->minute ? ' · '.$but->minute.'e minute' : ''),
                '/tournois/'.$match->tournoi->slug, $match->tournoi_id);
        });
    }

    public static function carton(Carton $carton): void
    {
        self::apres($carton, function () use ($carton): void {
            $match = self::matchPublic($carton->rencontre()->first());

            if (! $match || $match->statut !== StatutRencontre::EnCours) {
                return;
            }

            $carton->loadMissing(['joueur', 'equipe']);
            $libelle = match ($carton->type) {
                TypeCarton::Jaune => 'Carton jaune',
                TypeCarton::Rouge => 'Carton rouge',
                TypeCarton::DeuxiemeJaune => 'Deuxième jaune : carton rouge',
                default => 'Carton',
            };

            self::notificateur()->automatique('carton', $carton, null, $libelle.' · '.$match->affiche(),
                ($carton->joueur?->nomComplet() ?: 'Joueur').($carton->equipe ? ' ('.$carton->equipe->nom.')' : '').($carton->minute ? ' · '.$carton->minute.'e minute' : ''),
                '/tournois/'.$match->tournoi->slug, $match->tournoi_id);
        });
    }

    public static function tournoi(Tournoi $tournoi): void
    {
        if (! $tournoi->wasChanged('statut') || $tournoi->statut !== StatutTournoi::Ouvert) {
            return;
        }

        self::apres($tournoi, fn () => self::notificateur()->automatique('inscriptions_ouvertes', $tournoi, 'tournois',
            'Inscriptions ouvertes : '.$tournoi->nom,
            'Inscrivez votre équipe'.($tournoi->date_debut ? ' avant le '.$tournoi->date_debut->translatedFormat('j F') : '').'.',
            '/tournois/'.$tournoi->slug));
    }

    /**
     * Seuls les matchs publiés d'un tournoi public, avec deux équipes connues, sont annoncés.
     */
    private static function matchPublic(?Rencontre $rencontre): ?Rencontre
    {
        $rencontre?->loadMissing(['tournoi', 'equipeDomicile', 'equipeExterieur']);

        return $rencontre && $rencontre->est_publie && $rencontre->tournoi?->statut->estPublic()
            && $rencontre->equipeDomicile && $rencontre->equipeExterieur ? $rencontre : null;
    }
}
