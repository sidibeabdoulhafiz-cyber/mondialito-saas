<?php

namespace App\Support\Carrieres;

use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\But;
use App\Models\Carton;
use App\Models\Club;
use App\Models\Distinction;
use App\Models\Entraineur;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Rencontre;
use App\Models\Sportif;
use App\Support\Equipes\Effectif;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carrières (reprise de Mondialito Sports : Carrieres et StatistiquesCarriere). Règles prudentes : deux homonymes
 * ne sont jamais fusionnés au hasard. Même nom et prénom ET même date de naissance, sinon une nouvelle carrière ;
 * jamais deux fiches d'un même tournoi sur une carrière. La plateforme peut fusionner deux carrières.
 */
final class Carrieres
{
    public static function cle(?string $nom, ?string $prenom): string
    {
        return Effectif::normaliser($nom).'|'.Effectif::normaliser($prenom);
    }

    private static function sansFiltre(callable $traitement): mixed
    {
        return app(OrganisationCourante::class)->sansFiltre($traitement);
    }

    private static function slug(string $texte): string
    {
        return self::slugLibre(Sportif::class, $texte);
    }

    /**
     * @param  class-string<Model>  $modele
     */
    private static function slugLibre(string $modele, string $texte): string
    {
        $base = Str::slug($texte) ?: 'fiche';
        $slug = $base;

        for ($i = 2; $modele::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * Club d'une inscription : même président et même nom (sans accents ni majuscules), sinon un nouveau club.
     */
    public static function rattacherClub(Equipe $equipe): Club
    {
        return self::sansFiltre(function () use ($equipe): Club {
            $cle = Effectif::normaliser($equipe->nom);

            if ($equipe->club_id && ($club = Club::query()->find($equipe->club_id)) && $club->cle === $cle) {
                return $club;
            }

            $club = Club::query()->where('cle', $cle)
                ->when($equipe->president_id, fn (Builder $query) => $query->where('president_id', $equipe->president_id), fn (Builder $query) => $query->whereNull('president_id'))
                ->first()
                ?? Club::query()->create(['nom' => $equipe->nom, 'cle' => $cle, 'president_id' => $equipe->president_id, 'slug' => self::slugLibre(Club::class, $equipe->nom)]);

            if ($equipe->club_id !== $club->id) {
                $equipe->forceFill(['club_id' => $club->id])->saveQuietly();
            }

            return $club;
        });
    }

    /**
     * Bilan d'un club : une ligne par inscription dans un tournoi public, et les totaux.
     *
     * @return array{saisons: Collection<int, array<string, mixed>>, totaux: array<string, int|null>}
     */
    public static function bilanClub(Club $club): array
    {
        return self::bilanEquipes('club_id', $club->id);
    }

    /**
     * Bilan d'un président ou d'un entraîneur sur toutes les équipes qu'il a dirigées (repris de Mondialito Sports).
     *
     * @return array{saisons: Collection<int, array<string, mixed>>, totaux: array<string, int|null>}
     */
    public static function bilanResponsable(string $role, int $id): array
    {
        return self::bilanEquipes($role === 'president' ? 'president_id' : 'entraineur_id', $id);
    }

    /**
     * Entraîneur d'une équipe, d'après le nom saisi : on reprend celui déjà connu du même président ou du même club
     * s'il porte le même nom, sinon une nouvelle fiche. Deux homonymes sans lien ne sont jamais confondus.
     */
    public static function rattacherEntraineur(Equipe $equipe): ?Entraineur
    {
        return self::sansFiltre(function () use ($equipe): ?Entraineur {
            $nom = trim((string) $equipe->entraineur);

            if ($nom === '') {
                if ($equipe->entraineur_id) {
                    $equipe->forceFill(['entraineur_id' => null])->saveQuietly();
                }

                return null;
            }

            $cle = Effectif::normaliser($nom);

            if ($equipe->entraineur_id && ($actuel = Entraineur::query()->find($equipe->entraineur_id)) && $actuel->cle === $cle) {
                return $actuel;
            }

            $entraineur = Entraineur::query()->where('cle', $cle)
                ->where(fn (Builder $query) => $query->when($equipe->president_id, fn (Builder $query) => $query->where('ajoute_par', $equipe->president_id))
                    ->orWhereHas('equipes', fn (Builder $equipes) => $equipes->where('club_id', $equipe->club_id ?: 0)->orWhere('president_id', $equipe->president_id ?: 0)))
                ->first()
                ?? Entraineur::query()->create(['nom' => $nom, 'cle' => $cle, 'ajoute_par' => $equipe->president_id ?? auth()->id(), 'slug' => self::slugLibre(Entraineur::class, $nom)]);

            $equipe->forceFill(['entraineur_id' => $entraineur->id])->saveQuietly();

            return $entraineur;
        });
    }

    /**
     * @return array{saisons: Collection<int, array<string, mixed>>, totaux: array<string, int|null>}
     */
    private static function bilanEquipes(string $colonne, int $id): array
    {
        return self::sansFiltre(function () use ($colonne, $id): array {
            $equipes = Equipe::query()->with(['tournoi', 'organisation', 'club', 'president', 'ficheEntraineur'])->where($colonne, $id)->get()
                ->filter(fn (Equipe $equipe): bool => $equipe->tournoi !== null && ! in_array($equipe->tournoi->statut, [StatutTournoi::Brouillon, StatutTournoi::Annule], true));
            $ids = $equipes->pluck('id');
            $matchs = Rencontre::query()->publies()->where('statut', StatutRencontre::Termine)
                ->where(fn (Builder $query) => $query->whereIn('equipe_domicile_id', $ids)->orWhereIn('equipe_exterieur_id', $ids))->get();

            $saisons = $equipes->map(function (Equipe $equipe) use ($matchs): array {
                $ligne = ['equipe' => $equipe, 'tournoi' => $equipe->tournoi, 'organisation' => $equipe->organisation, 'joues' => 0, 'gagnes' => 0, 'nuls' => 0, 'perdus' => 0, 'bp' => 0, 'bc' => 0];

                foreach ($matchs as $match) {
                    $domicile = $match->equipe_domicile_id === $equipe->id;

                    if (! $domicile && $match->equipe_exterieur_id !== $equipe->id) {
                        continue;
                    }

                    $ligne['joues']++;
                    $ligne['bp'] += (int) ($domicile ? $match->score_domicile : $match->score_exterieur);
                    $ligne['bc'] += (int) ($domicile ? $match->score_exterieur : $match->score_domicile);
                    $vainqueur = $match->vainqueurId();
                    // Un nul gagné aux tirs au but compte comme victoire, comme dans Mondialito Sports.
                    $ligne[$vainqueur === $equipe->id ? 'gagnes' : ($vainqueur !== null ? 'perdus' : 'nuls')]++;
                }

                $ligne['resultat'] = $equipe->tournoi->champion_id === $equipe->id ? 'Champion' : null;

                return $ligne;
            })->sortByDesc(fn (array $ligne) => $ligne['tournoi']->date_debut ?? $ligne['tournoi']->created_at)->values();

            $totaux = ['tournois' => $saisons->count(), 'titres' => $saisons->where('resultat', 'Champion')->count()];

            foreach (['joues', 'gagnes', 'nuls', 'perdus', 'bp', 'bc'] as $cle) {
                $totaux[$cle] = $saisons->sum($cle);
            }

            $totaux['pct_victoires'] = $totaux['joues'] ? (int) round(100 * $totaux['gagnes'] / $totaux['joues']) : null;

            return ['saisons' => $saisons, 'totaux' => $totaux];
        });
    }

    public static function rattacher(Joueur $joueur): Sportif
    {
        return self::sansFiltre(function () use ($joueur): Sportif {
            $joueur->loadMissing('equipe');
            $cle = self::cle($joueur->nom, $joueur->prenom);
            $date = $joueur->date_naissance?->toDateString();

            // Fiche déjà rattachée : on garde la carrière tant que le nom n'a pas changé.
            if ($joueur->sportif_id && ($sportif = Sportif::query()->find($joueur->sportif_id))) {
                if ($sportif->cle === $cle) {
                    if ($date && ! $sportif->date_naissance) {
                        $sportif->update(['date_naissance' => $date]);
                    }

                    return $sportif;
                }

                // Nom corrigé : si la carrière ne contient que cette fiche, on la corrige ; sinon on la détache.
                if ($sportif->joueurs()->whereKeyNot($joueur->id)->doesntExist()) {
                    $sportif->update(['nom' => $joueur->nom, 'prenom' => $joueur->prenom, 'cle' => $cle, 'date_naissance' => $date ?: $sportif->date_naissance]);

                    return $sportif;
                }
            }

            $choisi = null;

            if ($date) {
                foreach (Sportif::query()->where('cle', $cle)->whereDate('date_naissance', $date)->get() as $candidat) {
                    $memeTournoi = $joueur->equipe && Joueur::query()->where('sportif_id', $candidat->id)->whereKeyNot($joueur->id)
                        ->whereHas('equipe', fn (Builder $query) => $query->where('tournoi_id', $joueur->equipe->tournoi_id))->exists();

                    if (! $memeTournoi) {
                        $choisi = $candidat;
                        break;
                    }
                }
            }

            $choisi ??= Sportif::query()->create(['prenom' => $joueur->prenom, 'nom' => $joueur->nom, 'cle' => $cle,
                'date_naissance' => $date, 'slug' => self::slug($joueur->prenom.' '.$joueur->nom)]);

            if ($joueur->sportif_id !== $choisi->id) {
                $joueur->forceFill(['sportif_id' => $choisi->id])->saveQuietly();
            }

            return $choisi;
        });
    }

    /**
     * Fusionne deux carrières d'un même sportif (doublon). Refusé si elles ont une fiche dans un même tournoi.
     *
     * @throws ValidationException
     */
    public static function fusionner(Sportif $garde, Sportif $doublon): void
    {
        self::sansFiltre(function () use ($garde, $doublon): void {
            if ($garde->is($doublon)) {
                throw ValidationException::withMessages(['doublon' => 'Choisissez deux carrières différentes.']);
            }

            $tournois = fn (Sportif $sportif): Collection => Joueur::query()->where('sportif_id', $sportif->id)
                ->join('equipes', 'equipes.id', '=', 'joueurs.equipe_id')->pluck('equipes.tournoi_id');

            if ($tournois($garde)->intersect($tournois($doublon))->isNotEmpty()) {
                throw ValidationException::withMessages(['doublon' => 'Ces deux carrières ont chacune une fiche dans le même tournoi : ce sont deux personnes différentes.']);
            }

            DB::transaction(function () use ($garde, $doublon): void {
                Joueur::query()->where('sportif_id', $doublon->id)->update(['sportif_id' => $garde->id]);
                $garde->update(['date_naissance' => $garde->date_naissance ?? $doublon->date_naissance]);
                $doublon->delete();
            });
        });
    }

    /**
     * Détache une fiche de sa carrière (homonyme rattaché par erreur) : elle reçoit une carrière à elle.
     */
    public static function detacher(int $joueurId): Sportif
    {
        return self::sansFiltre(function () use ($joueurId): Sportif {
            $joueur = Joueur::query()->findOrFail($joueurId);
            $sportif = Sportif::query()->create(['prenom' => $joueur->prenom, 'nom' => $joueur->nom, 'cle' => self::cle($joueur->nom, $joueur->prenom),
                'date_naissance' => $joueur->date_naissance, 'slug' => self::slug($joueur->prenom.' '.$joueur->nom)]);
            $joueur->forceFill(['sportif_id' => $sportif->id])->saveQuietly();

            return $sportif;
        });
    }

    /**
     * Fiches d'une carrière, toutes organisations : [id => « Équipe · Tournoi (Organisation) »].
     *
     * @return array<int, string>
     */
    public static function fiches(Sportif $sportif): array
    {
        return self::sansFiltre(fn (): array => Joueur::query()->with(['equipe.tournoi', 'organisation'])->where('sportif_id', $sportif->id)->get()
            ->mapWithKeys(fn (Joueur $joueur): array => [$joueur->id => $joueur->equipe?->nom.' · '.$joueur->equipe?->tournoi?->nom.' ('.$joueur->organisation?->nom.')'])->all());
    }

    /**
     * Rattache toutes les fiches qui n'ont pas encore de carrière.
     */
    public static function rattacherTout(): int
    {
        return self::sansFiltre(function (): int {
            $nombre = 0;
            Equipe::query()->whereNull('club_id')->orderBy('id')->each(function (Equipe $equipe) use (&$nombre): void {
                self::rattacherClub($equipe);
                $nombre++;
            });
            Equipe::query()->whereNotNull('entraineur')->whereNull('entraineur_id')->orderBy('id')->each(function (Equipe $equipe) use (&$nombre): void {
                self::rattacherEntraineur($equipe);
                $nombre++;
            });
            Joueur::query()->with('equipe')->whereNull('sportif_id')->orderBy('id')->each(function (Joueur $joueur) use (&$nombre): void {
                self::rattacher($joueur);
                $nombre++;
            });

            return $nombre;
        });
    }

    /**
     * Carrière : une ligne par tournoi public, et les totaux. Seuls comptent les matchs publiés terminés et les
     * buts et cartons non annulés.
     *
     * @return array{saisons: Collection<int, array<string, mixed>>, totaux: array<string, int>}
     */
    public static function bilan(Sportif $sportif): array
    {
        return self::sansFiltre(function () use ($sportif): array {
            $fiches = Joueur::query()->with(['equipe.tournoi', 'organisation'])->where('sportif_id', $sportif->id)->get()
                ->filter(fn (Joueur $joueur): bool => $joueur->equipe?->tournoi !== null
                    && ! in_array($joueur->equipe->tournoi->statut, [StatutTournoi::Brouillon, StatutTournoi::Annule], true));
            $ids = $fiches->pluck('id');
            $matchsPublics = Rencontre::query()->publies()->where('statut', StatutRencontre::Termine)->select('id');
            $buts = But::query()->whereIn('joueur_id', $ids)->whereIn('rencontre_id', $matchsPublics)->get()->groupBy('joueur_id');
            $cartons = Carton::query()->whereIn('joueur_id', $ids)->whereIn('rencontre_id', $matchsPublics)->get()->groupBy('joueur_id');
            $distinctions = Distinction::query()->validees()->whereIn('joueur_id', $ids)->get()->groupBy('joueur_id');

            $saisons = $fiches->map(function (Joueur $joueur) use ($buts, $cartons, $distinctions): array {
                $sesButs = $buts->get($joueur->id, collect());
                $sesCartons = $cartons->get($joueur->id, collect());
                $equipe = $joueur->equipe;

                return [
                    'fiche' => $joueur, 'equipe' => $equipe, 'tournoi' => $equipe->tournoi, 'organisation' => $joueur->organisation,
                    'matchs' => Rencontre::query()->publies()->where('statut', StatutRencontre::Termine)
                        ->where(fn (Builder $query) => $query->where('equipe_domicile_id', $equipe->id)->orWhere('equipe_exterieur_id', $equipe->id))->count(),
                    'buts' => $sesButs->reject(fn (But $but): bool => $but->type === TypeBut::ContreSonCamp)->count(),
                    'jaunes' => $sesCartons->filter(fn (Carton $carton): bool => $carton->type === TypeCarton::Jaune)->count(),
                    'rouges' => $sesCartons->filter(fn (Carton $carton): bool => $carton->type !== TypeCarton::Jaune)->count(),
                    'distinctions' => $distinctions->get($joueur->id, collect())->map(fn (Distinction $distinction): string => $distinction->intitule())->values()->all(),
                ];
            })->sortByDesc(fn (array $ligne) => $ligne['tournoi']->date_debut ?? $ligne['tournoi']->created_at)->values();

            return [
                'saisons' => $saisons,
                'totaux' => [
                    'tournois' => $saisons->count(),
                    'buts' => $saisons->sum('buts'),
                    'jaunes' => $saisons->sum('jaunes'),
                    'rouges' => $saisons->sum('rouges'),
                    'distinctions' => $saisons->sum(fn (array $ligne): int => count($ligne['distinctions'])),
                ],
            ];
        });
    }
}
