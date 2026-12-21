<?php

namespace App\Support\Tournois;

use App\Models\Actualite;
use App\Models\Annonce;
use App\Models\Rencontre;
use App\Models\Tournoi;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Après la modification d'un tournoi ou d'un match (repris de Mondialito Sports : AnnonceChangement) : prépare
 * l'annonce (titre, texte, dates) et la publie en actualité ou en annonce, liée au tournoi.
 */
final class AnnonceChangement
{
    /** Champs suivis : leur modification propose une annonce. */
    public const CHAMPS_MATCH = ['date_heure', 'terrain', 'equipe_domicile_id', 'equipe_exterieur_id', 'statut', 'est_publie'];

    /**
     * La date et le lieu du tirage n'y figurent pas : ils ne concernent que les présidents des équipes inscrites,
     * prévenus par le rappel e-mail (RappelTirage), jamais par une annonce publique.
     */
    public const CHAMPS_TOURNOI = ['date_debut', 'date_fin', 'lieu', 'nom', 'statut', 'montant_inscription'];

    /**
     * Valeurs brutes des champs suivis, à garder avant l'enregistrement.
     *
     * @return array<string, mixed>
     */
    public static function avant(Tournoi|Rencontre $cible): array
    {
        return collect($cible instanceof Rencontre ? self::CHAMPS_MATCH : self::CHAMPS_TOURNOI)
            ->mapWithKeys(fn (string $champ): array => [$champ => $cible->getRawOriginal($champ)])->all();
    }

    /**
     * Ce qui a changé, prêt pour le formulaire d'annonce, ou null si rien d'intéressant pour le public.
     *
     * @param  array<string, mixed>  $avant
     * @return array{sujet: string, titre: string, texte: string, ancienne: ?string, nouvelle: ?string, lien: string, cible: string, changes: list<string>}|null
     */
    public static function preparer(Tournoi|Rencontre $cible, array $avant): ?array
    {
        $champs = $cible instanceof Rencontre ? self::CHAMPS_MATCH : self::CHAMPS_TOURNOI;
        $changes = array_values(array_filter($champs, fn (string $champ): bool => array_key_exists($champ, $avant)
            && self::valeur($avant[$champ]) !== self::valeur($cible->getAttribute($champ))));

        if ($changes === []) {
            return null;
        }

        return $cible instanceof Rencontre ? self::pourMatch($cible, $avant, $changes) : self::pourTournoi($cible, $avant, $changes);
    }

    /**
     * Crée l'actualité ou l'annonce.
     *
     * @param  array{type?: string, titre: string, texte: string, statut?: string}  $donnees
     * @param  array{sujet: string, nouvelle: ?string, cible: string, lien: string}  $preparee
     */
    public static function creer(Tournoi|Rencontre $cible, array $donnees, array $preparee): Actualite|Annonce
    {
        $rencontre = $cible instanceof Rencontre ? $cible : null;
        $tournoi = $rencontre ? $rencontre->tournoi : $cible;
        $publie = ($donnees['statut'] ?? 'publie') === 'publie';
        $bouton = $rencontre ? 'Voir le match' : 'Voir le tournoi';

        if (($donnees['type'] ?? 'actualite') === 'annonce') {
            $date = $rencontre?->date_heure ?? $tournoi->date_fin;

            return Annonce::query()->create([
                'tournoi_id' => $tournoi->id,
                'titre' => Str::limit($donnees['titre'], 120, ''),
                'texte' => Str::limit($donnees['texte'], 300),
                'lien' => $preparee['lien'],
                'libelle_bouton' => $bouton,
                'annonceur' => $tournoi->organisation?->nom,
                'emplacements' => ['tournoi', 'accueil'],
                'debut_at' => today(),
                'fin_at' => $date && $date->isFuture() ? $date->copy()->addDay() : today()->addDays(14),
                'ordre' => 0,
                'est_active' => $publie,
            ]);
        }

        return Actualite::query()->create([
            'tournoi_id' => $tournoi->id,
            'titre' => $donnees['titre'],
            // Chapeau court (le texte complet suit) : « Changement de date : désormais vendredi 11 décembre à 17h30. »
            'resume' => Str::limit($preparee['nouvelle'] ? $preparee['sujet'].' : désormais '.$preparee['nouvelle'].'.' : $preparee['sujet'].' – '.$preparee['cible'].'.', 290),
            'categorie' => 'Communiqués',
            'mots_cles' => $tournoi->nom,
            'contenu' => $donnees['texte']."\n\n[".$bouton.']('.$preparee['lien'].')',
            'est_publie' => $publie,
            'published_at' => $publie ? now() : null,
        ]);
    }

    private static function valeur(mixed $valeur): ?string
    {
        return match (true) {
            $valeur === null || $valeur === '' => null,
            $valeur instanceof CarbonInterface => $valeur->format('Y-m-d H:i'),
            $valeur instanceof BackedEnum => (string) $valeur->value,
            is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur) === 1 => Carbon::parse($valeur)->format('Y-m-d H:i'),
            is_bool($valeur) => $valeur ? '1' : '0',
            default => (string) $valeur,
        };
    }

    private static function date(mixed $valeur): ?Carbon
    {
        return $valeur ? Carbon::parse($valeur instanceof CarbonInterface ? $valeur->toDateTimeString() : $valeur) : null;
    }

    /**
     * @param  array<string, mixed>  $avant
     * @param  list<string>  $changes
     * @return array{sujet: string, titre: string, texte: string, ancienne: ?string, nouvelle: ?string, lien: string, cible: string, changes: list<string>}
     */
    private static function pourMatch(Rencontre $rencontre, array $avant, array $changes): array
    {
        $rencontre->loadMissing(['equipeDomicile', 'equipeExterieur', 'tournoi.organisation', 'poule']);
        $phase = $rencontre->libellePhase();
        $affiche = $rencontre->equipeDomicile || $rencontre->equipeExterieur ? $rencontre->affiche() : $phase;
        $ancienne = self::date($avant['date_heure'] ?? null);
        $nouvelle = $rencontre->date_heure;
        $complet = fn (?CarbonInterface $date): string => $date ? $date->translatedFormat('l j F').' à '.$date->format('H\hi') : 'une date à venir';
        $lieu = $rencontre->terrain ? ' au '.$rencontre->terrain : '';
        $contexte = $affiche === $phase ? 'Le match « '.$phase.' » ('.$rencontre->tournoi?->nom.')' : 'Le match '.$affiche.' ('.$phase.', '.$rencontre->tournoi?->nom.')';
        $dateChange = in_array('date_heure', $changes, true);

        if ($dateChange) {
            $memeJour = $ancienne && $nouvelle && $ancienne->isSameDay($nouvelle);
            [$sujet, $texte] = match (true) {
                ! $nouvelle => ['Match reporté', $contexte.' initialement prévu le '.$complet($ancienne).' est reporté. La nouvelle date sera annoncée très bientôt.'],
                ! $ancienne => ['Match programmé', $contexte.' se jouera le '.$complet($nouvelle).$lieu.'.'],
                $memeJour => ['Changement d’horaire', $contexte.' du '.$nouvelle->translatedFormat('l j F').' se jouera à '.$nouvelle->format('H\hi').' au lieu de '.$ancienne->format('H\hi').$lieu.'.'],
                $nouvelle->greaterThan($ancienne) => ['Changement de date', $contexte.' initialement prévu le '.$complet($ancienne).' est reporté au '.$complet($nouvelle).$lieu.'.'],
                default => ['Changement de date', $contexte.' initialement prévu le '.$complet($ancienne).' est avancé au '.$complet($nouvelle).$lieu.'.'],
            };
        } elseif (in_array('terrain', $changes, true)) {
            [$sujet, $texte] = ['Changement de lieu', $contexte.($nouvelle ? ' du '.$complet($nouvelle) : '').' se jouera au '.($rencontre->terrain ?: 'lieu qui sera communiqué')
                .(filled($avant['terrain'] ?? null) ? ' et non plus au '.$avant['terrain'] : '').'.'];
        } else {
            [$sujet, $texte] = ['Information', $contexte.' a été mis à jour. Retrouvez tous les détails sur notre site.'];
        }

        if (filled($rencontre->motif_report) && $dateChange) {
            $texte .= ' Motif : '.rtrim($rencontre->motif_report, '.').'.';
        }

        return [
            'sujet' => $sujet,
            'titre' => Str::limit($sujet.' – '.$affiche, 120, ''),
            'texte' => $texte.' Merci de prendre note.',
            'ancienne' => $ancienne ? $complet($ancienne) : null,
            'nouvelle' => $dateChange ? $complet($nouvelle) : null,
            'lien' => route('organisation.tournoi', ['organisation' => $rencontre->tournoi->organisation, 'tournoi' => $rencontre->tournoi->slug]),
            'cible' => 'Match '.$affiche.' · '.$rencontre->tournoi?->nom,
            'changes' => $changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $avant
     * @param  list<string>  $changes
     * @return array{sujet: string, titre: string, texte: string, ancienne: ?string, nouvelle: ?string, lien: string, cible: string, changes: list<string>}
     */
    private static function pourTournoi(Tournoi $tournoi, array $avant, array $changes): array
    {
        $debutAvant = self::date($avant['date_debut'] ?? null);
        $finAvant = self::date($avant['date_fin'] ?? null);
        $periode = fn (?CarbonInterface $debut, ?CarbonInterface $fin): string => $debut
            ? 'du '.$debut->translatedFormat('j F').($fin && ! $fin->isSameDay($debut) ? ' au '.$fin->translatedFormat('j F Y') : ' '.$debut->year)
            : 'à une date à venir';
        $nom = 'Le tournoi '.$tournoi->nom;
        $datesChangent = array_intersect(['date_debut', 'date_fin'], $changes) !== [];

        if ($datesChangent) {
            $sens = $tournoi->date_debut && $debutAvant && $tournoi->date_debut->lessThan($debutAvant) ? 'avancé' : 'reporté';
            [$sujet, $texte] = ['Changement de date', $nom.' initialement prévu '.$periode($debutAvant, $finAvant).' est '.$sens.' '.$periode($tournoi->date_debut, $tournoi->date_fin)
                .($tournoi->lieu ? ' à '.$tournoi->lieu : '').'.'];
        } elseif (in_array('lieu', $changes, true)) {
            [$sujet, $texte] = ['Changement de lieu', $nom.' ('.$periode($tournoi->date_debut, $tournoi->date_fin).') se jouera à '.($tournoi->lieu ?: 'un lieu qui sera communiqué')
                .(filled($avant['lieu'] ?? null) ? ' et non plus à '.$avant['lieu'] : '').'.'];
        } else {
            [$sujet, $texte] = ['Information', 'Des informations ont changé pour '.$tournoi->nom.'. Retrouvez tous les détails sur notre site.'];
        }

        if (filled($tournoi->motif_report) && $datesChangent) {
            $texte .= ' Motif : '.rtrim($tournoi->motif_report, '.').'.';
        }

        return [
            'sujet' => $sujet,
            'titre' => Str::limit($sujet.' – '.$tournoi->nom, 120, ''),
            'texte' => $texte.' Merci de prendre note.',
            'ancienne' => $datesChangent ? $periode($debutAvant, $finAvant) : null,
            'nouvelle' => $datesChangent ? $periode($tournoi->date_debut, $tournoi->date_fin) : null,
            'lien' => route('organisation.tournoi', ['organisation' => $tournoi->organisation, 'tournoi' => $tournoi->slug]),
            'cible' => 'Tournoi '.$tournoi->nom,
            'changes' => $changes,
        ];
    }
}
