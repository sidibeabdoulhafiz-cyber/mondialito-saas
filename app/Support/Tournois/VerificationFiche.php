<?php

namespace App\Support\Tournois;

use App\Models\But;
use App\Models\Carton;
use App\Models\FicheCochee;
use App\Models\Joueur;
use App\Models\User;

/**
 * Compare la fiche de match cochée (reprise de Mondialito Sports : VerificationFiche) (lue sur la photo dans le navigateur) avec ce qui est enregistré sur la plateforme :
 * buts (dont penalty), contre son camp et cartons, joueur par joueur, puis le score qui en découle.
 * Tout concorde : la fiche est marquée vérifiée. Sinon : la liste des écarts, en clair.
 */
final class VerificationFiche
{
    public const SEUIL = 0.11;

    public const LIBELLES = ['buts' => 'but', 'pen' => 'penalty', 'csc' => 'contre son camp', 'j' => 'carton jaune', 'j2' => 'deuxième jaune', 'r' => 'carton rouge'];

    /**
     * @param  array<int, float>  $valeurs  part foncée de chaque case, dans l'ordre du layout
     * @return array{conforme: bool, ecarts: array<int, string>, score_fiche: array{0:int,1:int}, coches: int}
     */
    public function verifier(FicheCochee $fiche, array $valeurs, ?User $par = null, ?string $photo = null): array
    {
        $cases = $fiche->layout['cases'] ?? [];
        if (count($valeurs) !== count($cases)) {
            throw new \InvalidArgumentException('La lecture ne correspond pas à cette fiche : réimprimez-la et reprenez la photo.');
        }
        $f = $fiche->rencontre()->with(['equipeDomicile', 'equipeExterieur'])->firstOrFail();

        // Ce que dit la fiche, joueur par joueur
        $surFiche = [];
        $equipeDe = [];
        $coches = 0;
        foreach ($cases as $i => $c) {
            $equipeDe[$c['j']] = $c['e'];
            $surFiche[$c['j']] ??= array_fill_keys(array_keys(self::LIBELLES), 0);
            if ((float) $valeurs[$i] >= self::SEUIL) {
                $surFiche[$c['j']][$c['k']]++;
                $coches++;
            }
        }

        // Ce que dit la plateforme
        $enBase = [];
        foreach (But::query()->where('rencontre_id', $f->id)->get() as $b) {
            $t = $b->type?->value ?? 'normal';
            $enBase[$b->joueur_id] ??= array_fill_keys(array_keys(self::LIBELLES), 0);
            if ($t === 'csc') {
                $enBase[$b->joueur_id]['csc']++;
            } else {
                $enBase[$b->joueur_id]['buts']++;
                if ($t === 'penalty') {
                    $enBase[$b->joueur_id]['pen']++;
                }
            }
        }
        foreach (Carton::query()->where('rencontre_id', $f->id)->get() as $c) {
            $k = ['jaune' => 'j', 'jaune_rouge' => 'j2', 'rouge' => 'r'][$c->type?->value] ?? null;
            if ($k) {
                $enBase[$c->joueur_id] ??= array_fill_keys(array_keys(self::LIBELLES), 0);
                $enBase[$c->joueur_id][$k]++;
            }
        }

        $noms = Joueur::query()->with('equipe')->whereIn('id', array_unique(array_merge(array_keys($surFiche), array_keys($enBase))))->get()->keyBy('id');
        $ecarts = [];
        foreach (array_unique(array_merge(array_keys($surFiche), array_keys($enBase))) as $id) {
            $j = $noms->get($id);
            $qui = $j ? $j->nomComplet().' ('.($j->equipe?->nom ?? '?').')' : 'Joueur supprimé';
            if (! isset($surFiche[$id])) {
                $total = array_sum($enBase[$id]);
                $ecarts[] = $qui.' : '.$total.' événement(s) enregistré(s), mais ce joueur n’est pas sur la fiche imprimée.';

                continue;
            }
            foreach (self::LIBELLES as $k => $libelle) {
                $a = $surFiche[$id][$k];
                $b = $enBase[$id][$k] ?? 0;
                if ($a !== $b) {
                    $ecarts[] = $qui.' : '.$a.' '.$libelle.($a > 1 && $k !== 'pen' ? 's' : '').' coché'.($a > 1 ? 's' : '').' sur la fiche, '.$b.' enregistré'.($b > 1 ? 's' : '').'.';
                }
            }
        }

        // Score d'après la fiche : buts de l'équipe + contre son camp de l'adversaire
        $score = [0, 0];
        foreach ($surFiche as $id => $n) {
            $cote = (int) ($equipeDe[$id] ?? 0) === (int) $f->equipe_domicile_id ? 0 : 1;
            $score[$cote] += $n['buts'];
            $score[1 - $cote] += $n['csc'];
        }
        if ($f->score_domicile !== null && $f->score_exterieur !== null && ! $f->forfait && [(int) $f->score_domicile, (int) $f->score_exterieur] !== $score) {
            $ecarts[] = 'Score d’après la fiche : '.$score[0].'-'.$score[1].' ; score enregistré : '.$f->score_domicile.'-'.$f->score_exterieur.'.';
        }

        $conforme = ! $ecarts;
        $fiche->forceFill([
            'resultat' => ['valeurs' => array_map('floatval', $valeurs), 'ecarts' => $ecarts, 'score' => $score, 'coches' => $coches, 'lu_le' => now()->toIso8601String(), 'par' => $par?->id],
            'photo' => $photo ?? $fiche->photo,
            'verifiee_at' => $conforme ? now() : null, 'verifiee_par' => $conforme ? $par?->id : null,
        ])->save();

        return ['conforme' => $conforme, 'ecarts' => $ecarts, 'score_fiche' => $score, 'coches' => $coches];
    }
}
