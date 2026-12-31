<?php

namespace App\Support;

use App\Enums\StatutRencontre;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Facades\Vite;

/**
 * Données lues par les moteurs de recherche (schema.org, JSON-LD) : un tournoi et un match peuvent s'afficher dans Google
 * avec leur date, leur lieu et leurs équipes. Rien n'y est écrit qui ne soit déjà sur la page.
 */
final class DonneesStructurees
{
    /**
     * Balise prête à poser dans la page. Les chevrons sont échappés : un nom d'équipe ne peut pas fermer la balise.
     *
     * @param  list<array<string, mixed>|null>  $elements
     */
    public static function balise(array $elements): string
    {
        $elements = array_values(array_filter($elements));

        return $elements === [] ? '' : '<script type="application/ld+json" nonce="'.Vite::cspNonce().'">'
            .json_encode(['@context' => 'https://schema.org', '@graph' => $elements], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR).'</script>';
    }

    /**
     * @return array<string, mixed>
     */
    public static function organisation(Organisation $organisation): array
    {
        return self::nettoyer([
            '@type' => 'SportsOrganization',
            'name' => $organisation->nom,
            'url' => url('/'),
            'logo' => Marque::logoDe($organisation),
            'sport' => 'Football',
            'address' => $organisation->ville ? ['@type' => 'PostalAddress', 'addressLocality' => $organisation->ville] : null,
            'sameAs' => array_values($organisation->reseaux ?? []),
        ]);
    }

    /**
     * Un événement sans date ni lieu est refusé par Google : il n'est pas annoncé.
     *
     * @return array<string, mixed>|null
     */
    public static function tournoi(Tournoi $tournoi, Organisation $organisation): ?array
    {
        $lieu = $tournoi->lieu ?: $organisation->ville;

        return $tournoi->date_debut && $lieu ? self::nettoyer([
            '@type' => 'SportsEvent',
            'name' => $tournoi->nom,
            'description' => $tournoi->description,
            'url' => url('/tournois/'.$tournoi->slug),
            'image' => $tournoi->urlImage('photo_couverture') ?? $tournoi->urlImage('logo'),
            'sport' => 'Football',
            'startDate' => $tournoi->date_debut->toDateString(),
            'endDate' => $tournoi->date_fin?->toDateString(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => self::lieu($lieu, $organisation),
            'organizer' => ['@type' => 'Organization', 'name' => $organisation->nom, 'url' => url('/')],
        ]) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function match(Rencontre $match, Tournoi $tournoi, Organisation $organisation): ?array
    {
        $lieu = $tournoi->lieu ?: $organisation->ville;
        $equipes = array_values(array_filter([$match->equipeDomicile?->nom, $match->equipeExterieur?->nom]));

        return $match->date_heure && $lieu && count($equipes) === 2 ? self::nettoyer([
            '@type' => 'SportsEvent',
            'name' => $match->affiche(),
            'description' => $match->libellePhase().' · '.$tournoi->nom,
            'url' => url('/tournois/'.$tournoi->slug.'/matchs/'.$match->ulid),
            'image' => $tournoi->urlImage('photo_couverture') ?? $tournoi->urlImage('logo'),
            'sport' => 'Football',
            'startDate' => $match->date_heure->toAtomString(),
            'eventStatus' => 'https://schema.org/'.match ($match->statut) {
                StatutRencontre::Reporte => 'EventPostponed',
                StatutRencontre::Annule => 'EventCancelled',
                default => 'EventScheduled',
            },
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => self::lieu($lieu, $organisation),
            'homeTeam' => ['@type' => 'SportsTeam', 'name' => $equipes[0]],
            'awayTeam' => ['@type' => 'SportsTeam', 'name' => $equipes[1]],
            'organizer' => ['@type' => 'Organization', 'name' => $organisation->nom, 'url' => url('/')],
        ]) : null;
    }

    /**
     * Fil d'Ariane : nom => adresse, du plus général au plus précis.
     *
     * @param  array<string, string>  $etapes
     * @return array<string, mixed>
     */
    public static function fil(array $etapes): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn (int $i, string $nom, string $adresse): array => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $nom, 'item' => url($adresse)],
            array_keys(array_keys($etapes)), array_map(strval(...), array_keys($etapes)), array_values($etapes),
        )];
    }

    /**
     * La plateforme elle-même, avec la recherche de tournois.
     *
     * @return list<array<string, mixed>>
     */
    public static function plateforme(): array
    {
        return [
            self::nettoyer(['@type' => 'Organization', 'name' => Marque::nom(), 'url' => url('/'), 'logo' => Marque::logo()]),
            ['@type' => 'WebSite', 'name' => Marque::nom(), 'url' => url('/'), 'inLanguage' => 'fr',
                'potentialAction' => ['@type' => 'SearchAction', 'target' => url('/').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function lieu(string $lieu, Organisation $organisation): array
    {
        return ['@type' => 'Place', 'name' => $lieu, 'address' => $organisation->ville ?: $lieu];
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private static function nettoyer(array $donnees): array
    {
        return array_filter($donnees, filled(...));
    }
}
