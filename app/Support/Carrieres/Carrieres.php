<?php

namespace App\Support\Carrieres;

use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\But;
use App\Models\Carton;
use App\Models\Distinction;
use App\Models\Joueur;
use App\Models\Rencontre;
use App\Models\Sportif;
use App\Support\Equipes\Effectif;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Builder;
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
        $base = Str::slug($texte) ?: 'sportif';
        $slug = $base;

        for ($i = 2; Sportif::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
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
