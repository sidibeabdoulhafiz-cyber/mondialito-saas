<?php

namespace App\Support\Tournois;

use App\Enums\FormatTournoi;
use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\But;
use App\Models\Carton;
use App\Models\Distinction;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\Effectif;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Éditions passées (reprises de Mondialito Sports : ArchiveTournoi) : un tournoi déjà joué, saisi après coup du
 * premier match à la finale, sans inscription, sans tirage, sans alerte ni e-mail. Il reste en brouillon (invisible)
 * jusqu'à « Publier ». Publier suffit : il entre dans l'historique, avec son palmarès tiré des résultats.
 *
 * Saisie rapide (une ligne par match, sous un titre de phase) :
 *
 *   [Poule A]
 *   Lions 2-1 Aigles | 12/05/2025 16:00
 *   [Quarts de finale]
 *   Lions 1-1 Éléphants (4-3 tab)
 *   [Finale]
 *   Lions 2-0 Panthères
 *
 * Les équipes inconnues sont créées (et placées dans la poule du titre). Ressaisir le même match le met à jour.
 */
final class EditionsPassees
{
    public const PHASES = [
        'seizieme_finale' => '/seizi/u', 'huitieme_finale' => '/huiti/u', 'quart_finale' => '/quart/u',
        'demi_finale' => '/demi/u', 'troisieme_place' => '/(3e|3ème|troisi|petite)/u', 'finale' => '/finale/u', 'barrage' => '/barrage/u',
    ];

    /**
     * Tour du tableau final de chaque phase (la petite finale est jouée au tour de la finale).
     */
    private const TOURS = ['seizieme_finale' => 1, 'huitieme_finale' => 2, 'quart_finale' => 3, 'demi_finale' => 4, 'troisieme_place' => 5, 'finale' => 5];

    /**
     * Distinctions tirées des résultats, recalculées à chaque publication.
     */
    private const PALMARES = ['champion', 'finaliste', 'troisieme', 'meilleur_buteur'];

    /**
     * @param  array<string, mixed>  $donnees
     */
    public static function creer(array $donnees): Tournoi
    {
        $tournoi = new Tournoi;
        $tournoi->forceFill([
            'nom' => $donnees['nom'],
            'description' => $donnees['description'] ?? ('Édition '.Carbon::parse($donnees['date_debut'])->year.'.'),
            'lieu' => $donnees['lieu'] ?? null,
            'date_debut' => $donnees['date_debut'],
            'date_fin' => $donnees['date_fin'] ?? $donnees['date_debut'],
            'numero_edition' => $donnees['numero_edition'] ?? null,
            'format' => ($donnees['format'] ?? 'poules') === 'elimination' ? FormatTournoi::EliminationDirecte : FormatTournoi::PoulesEtPhaseFinale,
            'max_equipes' => 2, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'montant_inscription' => 0,
            'statut' => StatutTournoi::Brouillon, 'est_archive' => true,
        ])->save();

        return $tournoi;
    }

    public static function equipe(Tournoi $tournoi, string $nom, ?Poule $poule = null): Equipe
    {
        $nom = trim((string) preg_replace('/\s+/u', ' ', $nom));
        $cle = Effectif::normaliser($nom);
        $equipe = $tournoi->equipes()->get()->first(fn (Equipe $equipe): bool => Effectif::normaliser($equipe->nom) === $cle);

        if (! $equipe) {
            $equipe = new Equipe;
            $equipe->tournoi()->associate($tournoi);
            $equipe->forceFill(['nom' => $nom, 'statut' => StatutEquipe::Inscrite])->save();
        }

        if ($poule && ! $equipe->poule_id) {
            $equipe->forceFill(['poule_id' => $poule->id])->save();
        }

        return $equipe;
    }

    public static function poule(Tournoi $tournoi, string $nom): Poule
    {
        $nom = trim($nom);
        $nom = mb_convert_case(mb_strtolower(preg_match('/^(poule|groupe)\b/iu', $nom) ? $nom : 'Poule '.$nom), MB_CASE_TITLE);

        return $tournoi->poules()->firstOrCreate(['nom' => $nom], ['ordre' => $tournoi->poules()->count() + 1]);
    }

    /**
     * Enregistre (ou met à jour) un match. Score inconnu : le match est gardé (affiche, date) et reste « à compléter ».
     *
     * @param  array{phase?: string, poule_id?: ?int, equipe_domicile_id: int, equipe_exterieur_id: int, score_domicile?: ?int, score_exterieur?: ?int, tab_domicile?: ?int, tab_exterieur?: ?int, date?: ?string}  $donnees
     */
    public static function match(Tournoi $tournoi, array $donnees): Rencontre
    {
        return DB::transaction(function () use ($tournoi, $donnees): Rencontre {
            $type = $donnees['phase'] ?? 'groupes';
            $domicile = (int) $donnees['equipe_domicile_id'];
            $exterieur = (int) $donnees['equipe_exterieur_id'];
            $champs = match ($type) {
                'groupes' => ['phase' => Rencontre::PHASE_GROUPES, 'poule_id' => Equipe::query()->whereKey($domicile)->value('poule_id') ?? ($donnees['poule_id'] ?? null), 'tour' => null, 'est_petite_finale' => false],
                'barrage' => ['phase' => Rencontre::PHASE_BARRAGE, 'poule_id' => null, 'tour' => null, 'est_petite_finale' => false],
                default => ['phase' => Rencontre::PHASE_TABLEAU, 'poule_id' => null, 'tour' => self::TOURS[$type] ?? 1, 'est_petite_finale' => $type === 'troisieme_place'],
            };

            $rencontre = $tournoi->rencontres()->where('phase', $champs['phase'])->where('est_petite_finale', $champs['est_petite_finale'])
                ->when($champs['tour'], fn ($query) => $query->where('tour', $champs['tour']))
                ->where(fn ($query) => $query->where(fn ($q) => $q->where('equipe_domicile_id', $domicile)->where('equipe_exterieur_id', $exterieur))
                    ->orWhere(fn ($q) => $q->where('equipe_domicile_id', $exterieur)->where('equipe_exterieur_id', $domicile)))
                ->first();

            if (! $rencontre) {
                $rencontre = new Rencontre;
                $rencontre->tournoi()->associate($tournoi);
                $rencontre->forceFill([
                    'numero' => (string) ($tournoi->rencontres()->count() + 1),
                    'ordre' => $champs['phase'] === Rencontre::PHASE_TABLEAU ? $tournoi->rencontres()->where('tour', $champs['tour'])->count() + 1 : null,
                ]);
            }

            $connu = isset($donnees['score_domicile'], $donnees['score_exterieur']);
            $rencontre->forceFill($champs + [
                'equipe_domicile_id' => $domicile, 'equipe_exterieur_id' => $exterieur,
                'score_domicile' => $connu ? (int) $donnees['score_domicile'] : null,
                'score_exterieur' => $connu ? (int) $donnees['score_exterieur'] : null,
                'tab_domicile' => $donnees['tab_domicile'] ?? null, 'tab_exterieur' => $donnees['tab_exterieur'] ?? null,
                'date_heure' => ! empty($donnees['date']) ? Carbon::parse($donnees['date']) : $rencontre->date_heure,
                'statut' => $connu ? StatutRencontre::Termine : StatutRencontre::Planifie,
                'est_publie' => true,
            ])->save();

            return $rencontre->fresh();
        });
    }

    /**
     * Saisie rapide.
     *
     * @return array{matchs: int, equipes: int, erreurs: array<int, string>}
     */
    public static function importer(Tournoi $tournoi, string $texte): array
    {
        $rapport = ['matchs' => 0, 'equipes' => 0, 'erreurs' => []];
        $avant = $tournoi->equipes()->count();
        $type = 'groupes';
        $poule = null;

        foreach (preg_split('/\R/u', $texte) ?: [] as $n => $ligne) {
            $ligne = trim($ligne);

            if ($ligne === '' || str_starts_with($ligne, '#')) {
                continue;
            }

            if (preg_match('/^\[(.+)\]$/u', $ligne, $m) || (preg_match('/^(poule|groupe)\s+\S+$/iu', $ligne) && ($m = [1 => $ligne]))) {
                $titre = trim($m[1]);

                if (preg_match('/^(poule|groupe)\b/iu', $titre)) {
                    $type = 'groupes';
                    $poule = self::poule($tournoi, $titre);
                } else {
                    $type = collect(self::PHASES)->search(fn (string $motif): bool => (bool) preg_match($motif, mb_strtolower($titre)));
                    $poule = null;

                    if (! $type) {
                        $rapport['erreurs'][$n + 1] = 'Titre non reconnu : « '.$titre.' » (Poule A, Huitièmes, Quarts, Demi-finales, 3e place, Finale, Barrage).';
                        $type = 'groupes';
                    }
                }

                continue;
            }

            [$match, $date] = array_pad(array_map('trim', explode('|', $ligne, 2)), 2, null);

            if (! preg_match('/^(.+?)\s+(\d+)\s*[-–:]\s*(\d+)\s+(.+?)(?:\s*\((\d+)\s*[-–:]\s*(\d+)\s*(?:tab|t\.a\.b\.?|pen\w*)\))?$/iu', $match, $m)) {
                // Affiche sans score (programme) : « Lions vs Aigles »
                if (preg_match('/^(.+?)\s+(?:vs\.?|contre|-|–)\s+(.+)$/iu', $match, $v)) {
                    $m = [0 => $match, 1 => $v[1], 2 => '', 3 => '', 4 => $v[2]];
                } else {
                    $rapport['erreurs'][$n + 1] = 'Ligne non comprise : « '.$ligne.' » (attendu : Équipe 1 2-1 Équipe 2, ou Équipe 1 vs Équipe 2).';

                    continue;
                }
            }

            try {
                $dateIso = $date ? Carbon::createFromFormat(str_contains($date, ':') ? 'd/m/Y H:i' : 'd/m/Y', $date)->toDateTimeString() : null;
            } catch (Throwable) {
                $rapport['erreurs'][$n + 1] = 'Date non comprise : « '.$date.' » (attendu : 12/05/2025 ou 12/05/2025 16:00). Match enregistré sans date.';
                $dateIso = null;
            }

            if ($type === 'groupes' && ! $poule) {
                $poule = self::poule($tournoi, 'A');
            }

            $a = self::equipe($tournoi, $m[1], $type === 'groupes' ? $poule : null);
            $b = self::equipe($tournoi, $m[4], $type === 'groupes' ? $poule : null);
            self::match($tournoi, [
                'phase' => $type, 'poule_id' => $poule?->id, 'equipe_domicile_id' => $a->id, 'equipe_exterieur_id' => $b->id,
                'score_domicile' => $m[2] !== '' ? (int) $m[2] : null, 'score_exterieur' => $m[3] !== '' ? (int) $m[3] : null,
                'tab_domicile' => isset($m[5]) && $m[5] !== '' ? (int) $m[5] : null, 'tab_exterieur' => isset($m[6]) && $m[6] !== '' ? (int) $m[6] : null,
                'date' => $dateIso,
            ]);
            $rapport['matchs']++;
        }

        $rapport['equipes'] = $tournoi->equipes()->count() - $avant;
        self::finaliser($tournoi);

        return $rapport;
    }

    /**
     * Joueur d'une équipe retrouvé par son nom (« Koffi Yao »), créé s'il n'existe pas : sa carrière est rattachée.
     */
    public static function joueur(Equipe $equipe, string $nomComplet): Joueur
    {
        $nomComplet = trim((string) preg_replace('/\s+/u', ' ', $nomComplet));
        $cle = Effectif::normaliser($nomComplet);
        $joueur = $equipe->joueurs()->where('inconnu', false)->get()->first(fn (Joueur $joueur): bool => Effectif::normaliser(trim($joueur->prenom.' '.$joueur->nom)) === $cle
            || Effectif::normaliser(trim($joueur->nom.' '.$joueur->prenom)) === $cle);

        if ($joueur) {
            return $joueur;
        }

        $parties = explode(' ', $nomComplet, 2);
        $joueur = new Joueur;
        $joueur->equipe()->associate($equipe);
        $joueur->forceFill(['prenom' => count($parties) > 1 ? $parties[0] : '', 'nom' => $parties[1] ?? $parties[0], 'est_actif' => true])->save();

        return $joueur;
    }

    /**
     * Phase d'un match d'une édition passée : « quart_finale », « finale »… (l'inverse de TOURS).
     */
    public static function phaseDe(Rencontre $rencontre): string
    {
        return match (true) {
            $rencontre->estDePoule() => 'groupes',
            $rencontre->estDuBarrage() => 'barrage',
            $rencontre->est_petite_finale => 'troisieme_place',
            default => ['seizieme_finale', 'huitieme_finale', 'quart_finale', 'demi_finale', 'finale'][max(1, min(5, (int) $rencontre->tour)) - 1],
        };
    }

    /**
     * Remplace les buts et cartons d'un match saisi. Jamais plus de buteurs que de buts marqués.
     *
     * @param  list<array{equipe_id: int, joueur: ?string, minute?: ?int, type?: string}>  $buts
     * @param  list<array{equipe_id: int, joueur: ?string, minute?: ?int, type?: string}>  $cartons
     */
    public static function evenements(Rencontre $rencontre, array $buts, array $cartons = []): void
    {
        if ($rencontre->score_domicile !== null && $rencontre->score_exterieur !== null) {
            foreach ([[$rencontre->equipe_domicile_id, (int) $rencontre->score_domicile], [$rencontre->equipe_exterieur_id, (int) $rencontre->score_exterieur]] as [$id, $score]) {
                $nombre = collect($buts)->filter(fn (array $but): bool => (int) ($but['equipe_id'] ?? 0) === (int) $id && trim((string) ($but['joueur'] ?? '')) !== '')->count();

                if ($nombre > $score) {
                    throw new InvalidArgumentException((Equipe::query()->find($id)?->nom ?? 'Une équipe').' : '.$nombre.' buteur(s) pour '.$score.' but(s) au score. Corrigez le score ou retirez un but.');
                }
            }
        }

        DB::transaction(function () use ($rencontre, $buts, $cartons): void {
            But::withoutGlobalScopes()->where('rencontre_id', $rencontre->id)->delete();
            Carton::withoutGlobalScopes()->where('rencontre_id', $rencontre->id)->delete();

            foreach ($buts as $but) {
                $equipe = Equipe::query()->find($but['equipe_id'] ?? 0);

                if (! $equipe || trim((string) ($but['joueur'] ?? '')) === '') {
                    continue;
                }

                // Contre son camp : le but compte pour l'adversaire, mais il est marqué par un joueur de l'autre équipe.
                $type = TypeBut::tryFrom($but['type'] ?? 'normal') ?? TypeBut::Normal;
                $equipeDuJoueur = $type === TypeBut::ContreSonCamp
                    ? Equipe::query()->find($equipe->id === $rencontre->equipe_domicile_id ? $rencontre->equipe_exterieur_id : $rencontre->equipe_domicile_id)
                    : $equipe;
                self::creerBut($rencontre, self::joueur($equipeDuJoueur, $but['joueur']), $equipeDuJoueur, $type, $but['minute'] ?? null);
            }

            foreach ($cartons as $carton) {
                $equipe = Equipe::query()->find($carton['equipe_id'] ?? 0);

                if (! $equipe || trim((string) ($carton['joueur'] ?? '')) === '') {
                    continue;
                }

                $nouveau = new Carton;
                $nouveau->forceFill([
                    'organisation_id' => $rencontre->organisation_id, 'rencontre_id' => $rencontre->id, 'joueur_id' => self::joueur($equipe, $carton['joueur'])->id,
                    'equipe_id' => $equipe->id, 'minute' => ($carton['minute'] ?? null) ?: null, 'type' => TypeCarton::tryFrom($carton['type'] ?? 'jaune') ?? TypeCarton::Jaune,
                    'uuid' => (string) Str::uuid(), 'auteur_id' => auth()->id(),
                ])->save();
            }
        });
    }

    private static function creerBut(Rencontre $rencontre, Joueur $joueur, Equipe $equipe, TypeBut $type, mixed $minute): void
    {
        $but = new But;
        $but->forceFill([
            'organisation_id' => $rencontre->organisation_id, 'rencontre_id' => $rencontre->id, 'joueur_id' => $joueur->id,
            'equipe_id' => $equipe->id, 'minute' => $minute ?: null, 'type' => $type,
            'uuid' => (string) Str::uuid(), 'auteur_id' => auth()->id(),
        ])->save();
    }

    /**
     * Fin de saisie : chaque équipe dans la poule de ses matchs de poule, champion = vainqueur de la finale, dates du
     * tournoi d'après les matchs.
     */
    public static function finaliser(Tournoi $tournoi): void
    {
        self::reparerPoules($tournoi);
        $finale = $tournoi->rencontres()->duTableau()->where('est_petite_finale', false)->orderByDesc('tour')->get();
        $finale = $finale->where('tour', $finale->max('tour'))->count() === 1 ? $finale->first() : null;
        $dates = $tournoi->rencontres()->whereNotNull('date_heure');

        $tournoi->forceFill([
            'champion_id' => $finale?->vainqueurId() ?? $tournoi->champion_id,
            'max_equipes' => max(2, (int) $tournoi->max_equipes, $tournoi->equipes()->count()),
            'date_debut' => ($debut = (clone $dates)->min('date_heure')) ? Carbon::parse($debut)->toDateString() : $tournoi->date_debut,
            'date_fin' => ($fin = (clone $dates)->max('date_heure')) ? Carbon::parse($fin)->toDateString() : $tournoi->date_fin,
        ])->saveQuietly();
    }

    /**
     * Remet chaque équipe dans la poule de la plupart de ses matchs de poule, puis chaque match de poule dans la poule
     * commune de ses deux équipes. Retourne le nombre de corrections.
     */
    public static function reparerPoules(Tournoi $tournoi): int
    {
        if (! $tournoi->est_archive) {
            return 0;
        }

        $corrections = 0;
        $matchs = $tournoi->rencontres()->dePoule()->whereNotNull('poule_id')->get(['id', 'poule_id', 'equipe_domicile_id', 'equipe_exterieur_id']);
        $parEquipe = [];

        foreach ($matchs as $match) {
            foreach ([$match->equipe_domicile_id, $match->equipe_exterieur_id] as $equipe) {
                $parEquipe[$equipe][$match->poule_id] = ($parEquipe[$equipe][$match->poule_id] ?? 0) + 1;
            }
        }

        foreach ($parEquipe as $equipeId => $poules) {
            arsort($poules);
            $corrections += $tournoi->equipes()->whereKey($equipeId)->where(fn ($query) => $query->whereNull('poule_id')->orWhere('poule_id', '!=', (int) array_key_first($poules)))
                ->update(['poule_id' => (int) array_key_first($poules)]);
        }

        $poules = $tournoi->equipes()->pluck('poule_id', 'id');

        foreach ($matchs as $match) {
            $commune = $poules[$match->equipe_domicile_id] ?? null;

            if ($commune && $commune === ($poules[$match->equipe_exterieur_id] ?? null) && (int) $match->poule_id !== (int) $commune) {
                Rencontre::query()->whereKey($match->id)->update(['poule_id' => $commune]);
                $corrections++;
            }
        }

        return $corrections;
    }

    /**
     * Buts d'un match par côté (domicile, extérieur), contre son camp compris.
     *
     * @return array{0: int, 1: int}
     */
    public static function butsParCote(Rencontre $rencontre): array
    {
        $domicile = $exterieur = 0;

        foreach ($rencontre->buts as $but) {
            // Parenthèses indispensables : « xor » passe après « ?: » en PHP.
            $pourDomicile = (((int) $but->equipe_id === (int) $rencontre->equipe_domicile_id) xor ($but->type === TypeBut::ContreSonCamp));
            $pourDomicile ? $domicile++ : $exterieur++;
        }

        return [$domicile, $exterieur];
    }

    /**
     * Matchs terminés dont les buteurs ne couvrent pas encore le score (forfaits exclus).
     *
     * @return Collection<int, array{match: Rencontre, manque: int, dom: int, ext: int}>
     */
    public static function butsAAttribuer(Tournoi $tournoi): Collection
    {
        return $tournoi->rencontres()->with(['equipeDomicile', 'equipeExterieur', 'buts'])->where('statut', StatutRencontre::Termine)
            ->whereNull('forfait')->whereNotNull('score_domicile')->whereNotNull('score_exterieur')
            ->reorder()->orderBy('date_heure')->orderBy('id')->get()
            ->map(function (Rencontre $rencontre): array {
                [$domicile, $exterieur] = self::butsParCote($rencontre);

                return ['match' => $rencontre, 'dom' => $domicile, 'ext' => $exterieur,
                    'manque' => max(0, (int) $rencontre->score_domicile - $domicile) + max(0, (int) $rencontre->score_exterieur - $exterieur)];
            })
            ->filter(fn (array $ligne): bool => $ligne['manque'] > 0)->values();
    }

    /**
     * « Joueur inconnu » d'une équipe : il porte les buts dont le buteur n'est pas connu. Scores et statistiques
     * d'équipe restent justes ; le site affiche « Buteur inconnu » sans jamais le classer. Pas de carrière.
     */
    public static function joueurInconnu(Equipe $equipe): Joueur
    {
        $joueur = $equipe->joueurs()->where('inconnu', true)->first();

        if (! $joueur) {
            $joueur = new Joueur;
            $joueur->equipe()->associate($equipe);
            $joueur->forceFill(['nom' => 'Joueur 1', 'prenom' => $equipe->nom, 'inconnu' => true, 'est_actif' => false])->save();
        }

        return $joueur;
    }

    /**
     * Attribue chaque but sans buteur au « joueur inconnu » de son équipe. Retourne le nombre de buts attribués.
     */
    public static function completerButsInconnus(Tournoi $tournoi): int
    {
        abort_unless($tournoi->est_archive, 403);
        $nombre = 0;

        DB::transaction(function () use ($tournoi, &$nombre): void {
            foreach (self::butsAAttribuer($tournoi) as $ligne) {
                $match = $ligne['match'];

                foreach ([[$match->equipeDomicile, (int) $match->score_domicile - $ligne['dom']], [$match->equipeExterieur, (int) $match->score_exterieur - $ligne['ext']]] as [$equipe, $manque]) {
                    for ($i = 0; $i < $manque; $i++) {
                        self::creerBut($match, self::joueurInconnu($equipe), $equipe, TypeBut::Normal, null);
                        $nombre++;
                    }
                }
            }
        });

        return $nombre;
    }

    /**
     * Rend l'édition visible (terminée), avec son palmarès. $buteurs : que faire des buts sans buteur —
     * « exiger » (refus tant qu'il en manque), « inconnu » (au joueur inconnu de chaque équipe), « laisser ».
     */
    public static function publier(Tournoi $tournoi, User $par, string $buteurs = 'exiger'): void
    {
        abort_unless($tournoi->est_archive, 403);

        if ($buteurs === 'inconnu') {
            self::completerButsInconnus($tournoi);
        } elseif ($buteurs === 'exiger' && $tournoi->statut === StatutTournoi::Brouillon && ($manque = self::butsAAttribuer($tournoi)->sum('manque'))) {
            throw new InvalidArgumentException($manque.' but(s) sans buteur : attribuez-les avant de publier.');
        }

        self::finaliser($tournoi);
        $tournoi->forceFill(['statut' => StatutTournoi::Termine])->saveQuietly();
        self::palmares($tournoi->fresh(), $par);
        Log::info('Édition passée publiée', ['tournoi' => $tournoi->id, 'par' => $par->id]);
    }

    /**
     * Palmarès recalculé à chaque publication : champion, finaliste, 3e et meilleur(s) buteur(s) d'après les
     * résultats, validés aussitôt. Les autres distinctions (meilleur joueur, fair-play…) ne sont pas touchées.
     */
    public static function palmares(Tournoi $tournoi, User $par): void
    {
        Distinction::query()->where('tournoi_id', $tournoi->id)->whereIn('type', self::PALMARES)->delete();
        Palmares::proposer($tournoi);
        Distinction::query()->where('tournoi_id', $tournoi->id)->whereIn('type', self::PALMARES)->get()
            ->each(fn (Distinction $distinction) => Palmares::valider($distinction, $par));
    }

    /**
     * Supprime définitivement une édition passée et tout ce qu'elle contient (jamais un tournoi « vivant »).
     */
    public static function supprimer(Tournoi $tournoi, User $par): void
    {
        abort_unless($tournoi->est_archive, 403);

        DB::transaction(function () use ($tournoi): void {
            $rencontres = $tournoi->rencontres()->pluck('id');
            But::withoutGlobalScopes()->whereIn('rencontre_id', $rencontres)->delete();
            Carton::withoutGlobalScopes()->whereIn('rencontre_id', $rencontres)->delete();
            Distinction::query()->where('tournoi_id', $tournoi->id)->delete();
            $tournoi->forceFill(['champion_id' => null])->saveQuietly();
            $tournoi->rencontres()->delete();
            Joueur::query()->whereIn('equipe_id', $tournoi->equipes()->select('id'))->delete();
            $tournoi->equipes()->delete();
            $tournoi->poules()->delete();
            $tournoi->delete();
        });

        Log::info('Édition passée supprimée', ['tournoi' => $tournoi->id, 'par' => $par->id]);
    }
}
