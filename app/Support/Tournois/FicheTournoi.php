<?php

namespace App\Support\Tournois;

use App\Enums\FormatTournoi;
use App\Enums\TypeBut;
use App\Models\But;
use App\Models\Carton;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Equipes\Effectif;
use App\Support\Marque;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * « Fiche tournoi » (reprise de Mondialito Sports) : un document texte (modèle dans resources/fiches) qui résume une
 * édition entière — tournoi, poules, équipes, effectifs, matchs, buteurs, cartons — et s'importe d'un coup.
 *
 * 1. analyser() lit la fiche sans rien enregistrer : ce qui est compris, les erreurs (qui bloquent l'import, avec leur
 *    ligne), les avertissements et les questions de la section « À VÉRIFIER ».
 * 2. importer() crée (ou complète) l'édition avec les mêmes briques que la saisie à la main (EditionsPassees).
 *
 * Réimporter la même fiche met à jour sans doublon : équipes, joueurs et matchs sont retrouvés par leur nom.
 */
final class FicheTournoi
{
    public const SECTIONS = ['tournoi' => 'tournoi', 'equipes' => 'equipes', 'joueurs' => 'joueurs', 'matchs' => 'matchs', 'a verifier' => 'questions'];

    public const TITRES = ['groupes' => 'Poule', 'barrage' => 'Barrages', 'seizieme_finale' => 'Seizièmes de finale', 'huitieme_finale' => 'Huitièmes de finale',
        'quart_finale' => 'Quarts de finale', 'demi_finale' => 'Demi-finales', 'troisieme_place' => '3e place', 'finale' => 'Finale'];

    public static function modele(): string
    {
        return str_replace('{{MARQUE}}', Marque::nom(), (string) file_get_contents(resource_path('fiches/modele-fiche-tournoi.txt')));
    }

    /**
     * Texte à donner à une IA avec les photos des affiches : elle pose ses questions, puis écrit la fiche.
     */
    public static function consigneIa(): string
    {
        return str_replace(['{{MODELE}}', '{{MARQUE}}'], [self::modele(), Marque::nom()], (string) file_get_contents(resource_path('fiches/prompt-ia-fiche-tournoi.txt')));
    }

    /**
     * Édition passée qui porte déjà ce nom ou ce numéro : la fiche risque de la doubler.
     *
     * @param  array<string, mixed>  $analyse
     */
    public static function doublon(array $analyse): ?Tournoi
    {
        $nom = self::cle((string) ($analyse['tournoi']['nom'] ?? ''));
        $numero = $analyse['tournoi']['numero_edition'] ?? null;
        $editions = Tournoi::query()->where('est_archive', true)->orderBy('id')->get();

        return $editions->first(fn (Tournoi $tournoi): bool => $nom !== '' && self::cle($tournoi->nom) === $nom)
            ?? $editions->first(fn (Tournoi $tournoi): bool => $numero !== null && (int) $tournoi->numero_edition === $numero);
    }

    /**
     * @return array{tournoi: array, poules: array<string, array<int, string>>, sansPoule: array<int, string>,
     *   joueurs: array<string, array<int, array{nom: string, numero: ?int}>>, blocs: array<int, array>, questions: array<int, string>,
     *   erreurs: array<int, string>, avertissements: array<int, string>, stats: array}
     */
    public static function analyser(string $texte): array
    {
        $r = ['tournoi' => [], 'poules' => [], 'sansPoule' => [], 'joueurs' => [], 'blocs' => [], 'questions' => [],
            'erreurs' => [], 'avertissements' => [], 'manque' => [], 'stats' => []];
        $section = null;
        $bloc = null;      // index du bloc de matchs courant
        $match = null;     // index du match courant dans le bloc
        $lignes = preg_split('/\R/u', str_replace("\u{FEFF}", '', $texte));

        foreach ($lignes as $i => $brute) {
            $n = $i + 1;
            $ligne = trim(str_replace(["\u{2013}", "\u{2014}", "\u{2019}", "\u{00A0}"], ['-', '-', "'", ' '], $brute));
            if ($ligne === '' || str_starts_with($ligne, '#') || $ligne === '```' || str_starts_with($ligne, '```')) {
                continue;
            }
            if (preg_match('/^={2,}\s*(.+?)\s*={2,}$/u', $ligne, $m)) {
                $cle = trim(Str::lower(Str::ascii($m[1])));
                $section = self::SECTIONS[$cle] ?? null;
                if (! $section) {
                    self::erreur($r, $n, 'Section inconnue « '.$m[1].' » (attendu : TOURNOI, ÉQUIPES, JOUEURS, MATCHS, À VÉRIFIER).');
                }

                continue;
            }

            match ($section) {
                'tournoi' => self::lireTournoi($r, $n, $ligne),
                'equipes' => self::lireEquipes($r, $n, $ligne),
                'joueurs' => self::lireJoueurs($r, $n, $ligne),
                'questions' => $r['questions'][] = ltrim($ligne, "-•* \t"),
                'matchs' => self::lireMatchs($r, $n, $ligne, $bloc, $match),
                default => self::erreur($r, $n, 'Ligne hors section : ajoutez d’abord un titre comme « === MATCHS === »'),
            };
        }

        self::verifier($r);

        return $r;
    }

    private static function lireTournoi(array &$r, int $n, string $ligne): void
    {
        if (! preg_match('/^([^:]+?)\s*:\s*(.*)$/u', $ligne, $m)) {
            self::erreur($r, $n, 'Attendu « Nom : valeur ».');

            return;
        }
        $cle = Str::lower(Str::ascii(trim($m[1])));
        $v = trim($m[2]);
        if ($v === '' || $v === '?') {
            return;
        }
        switch (true) {
            case $cle === 'nom': $r['tournoi']['nom'] = Str::limit($v, 150, '');
                break;
            case str_starts_with($cle, 'edition'):
                ctype_digit($v) && (int) $v < 200 ? $r['tournoi']['numero_edition'] = (int) $v : self::erreur($r, $n, 'Édition : un nombre (ex. 8).');
                break;
            case $cle === 'lieu' || $cle === 'ville': $r['tournoi']['lieu'] = Str::limit($v, 150, '');
                break;
            case $cle === 'debut' || $cle === 'date de debut':
                ($d = self::date($v)) ? $r['tournoi']['date_debut'] = $d : self::erreur($r, $n, 'Début : date au format JJ/MM/AAAA.');
                break;
            case $cle === 'fin' || $cle === 'date de fin':
                ($d = self::date($v)) ? $r['tournoi']['date_fin'] = $d : self::erreur($r, $n, 'Fin : date au format JJ/MM/AAAA.');
                break;
            case $cle === 'format':
                $f = Str::lower(Str::ascii($v));
                str_starts_with($f, 'elim') ? $r['tournoi']['format'] = 'elimination'
                    : (str_starts_with($f, 'poule') ? $r['tournoi']['format'] = 'poules' : self::erreur($r, $n, 'Format : « poules » ou « elimination ».'));
                break;
            case str_starts_with($cle, 'qualifi'):
                ctype_digit($v) && (int) $v >= 1 && (int) $v <= 8 ? $r['tournoi']['qualifies_par_poule'] = (int) $v : self::erreur($r, $n, 'Qualifiés par poule : un nombre de 1 à 8.');
                break;
            default: $r['avertissements'][$n] = 'Information ignorée : « '.trim($m[1]).' ».';
        }
    }

    private static function lireEquipes(array &$r, int $n, string $ligne): void
    {
        if (! preg_match('/^(.+?)\s*:\s*(.*)$/u', $ligne, $m)) {
            self::erreur($r, $n, 'Attendu « Poule A : Équipe 1, Équipe 2, … ».');

            return;
        }
        $titre = Str::lower(Str::ascii(trim($m[1])));
        $equipes = self::liste($m[2]);
        if (preg_match('/^(?:poule|groupe)\s+(\S+)$/', $titre, $p)) {
            $cle = 'Poule '.mb_strtoupper($p[1]);
            foreach ($equipes as $e) {
                if (($ailleurs = self::pouleDe($r, $e)) && $ailleurs !== $cle) {
                    self::erreur($r, $n, '« '.$e.' » est déjà dans la '.$ailleurs.'.');
                } elseif (! in_array($e, $r['poules'][$cle] ?? [], true)) {
                    $r['poules'][$cle][] = $e;
                }
            }
        } elseif (str_contains($titre, 'finale') || str_contains($titre, 'sans poule')) {
            $r['sansPoule'] = array_values(array_unique(array_merge($r['sansPoule'], $equipes)));
        } else {
            self::erreur($r, $n, 'Titre inconnu « '.trim($m[1]).' » : « Poule A » ou « Phase finale seulement ».');
        }
    }

    private static function lireJoueurs(array &$r, int $n, string $ligne): void
    {
        if (! preg_match('/^(.+?)\s*:\s*(.*)$/u', $ligne, $m)) {
            self::erreur($r, $n, 'Attendu « Équipe : Joueur 1, Joueur 2 (10), … ».');

            return;
        }
        foreach (self::liste($m[2]) as $j) {
            preg_match('/^(.+?)\s*\((\d{1,2})\)$/u', $j, $num);
            $r['joueurs'][self::nom($m[1])][] = ['nom' => $num ? trim($num[1]) : $j, 'numero' => $num ? (int) $num[2] : null, 'ligne' => $n];
        }
    }

    private static function lireMatchs(array &$r, int $n, string $ligne, ?int &$bloc, ?int &$match): void
    {
        // Titre de bloc : [Poule A], [Quarts de finale]…
        if (preg_match('/^\[(.+)\]$/u', $ligne, $m)) {
            $titre = trim($m[1]);
            $plat = Str::lower(Str::ascii($titre));
            if (preg_match('/^(?:poule|groupe)\s+(\S+)$/', $plat, $p)) {
                $r['blocs'][] = ['titre' => 'Poule '.mb_strtoupper($p[1]), 'type' => 'groupes', 'poule' => 'Poule '.mb_strtoupper($p[1]), 'matchs' => []];
            } elseif ($type = collect(EditionsPassees::PHASES)->search(fn ($re) => preg_match($re, $plat))) {
                $r['blocs'][] = ['titre' => self::TITRES[$type], 'type' => $type, 'poule' => null, 'matchs' => []];
            } else {
                self::erreur($r, $n, 'Titre inconnu « '.$titre.' » (Poule A, Barrages, Huitièmes, Quarts, Demi-finales, 3e place, Finale).');
                $r['blocs'][] = ['titre' => $titre, 'type' => null, 'poule' => null, 'matchs' => []];
            }
            $bloc = array_key_last($r['blocs']);
            $match = null;

            return;
        }

        // Buts / cartons d'un match
        if (preg_match('/^(buts?|cartons?)\s+(.+?)\s*:\s*(.*)$/iu', $ligne, $m)) {
            if ($bloc === null || $match === null) {
                self::erreur($r, $n, 'Buts ou cartons sans match au-dessus.');

                return;
            }
            self::lireEvenements($r, $n, $bloc, $match, Str::lower(Str::ascii($m[1])), self::nom($m[2]), $m[3]);

            return;
        }

        // Match
        if ($bloc === null) {
            $r['blocs'][] = ['titre' => 'Poule A', 'type' => 'groupes', 'poule' => 'Poule A', 'matchs' => []];
            $bloc = array_key_last($r['blocs']);
            $r['avertissements'][$n] = 'Match sans titre au-dessus : rangé en « Poule A ».';
        }
        [$affiche, $quand] = array_pad(array_map('trim', explode('|', $ligne, 2)), 2, null);
        $re = '/^(.+?)\s+(\d{1,2}|\?)\s*-\s*(\d{1,2}|\?)\s+(.+?)(?:\s*\((.+)\))?$/u';
        if (! preg_match($re, $affiche, $m)) {
            self::erreur($r, $n, 'Match non compris : attendu « Équipe 1 2-1 Équipe 2 | 12/08/2025 16:00 ».');
            $match = null;

            return;
        }
        $x = ['ligne' => $n, 'a' => self::nom($m[1]), 'b' => self::nom($m[4]),
            'sd' => $m[2] === '?' ? null : (int) $m[2], 'se' => $m[3] === '?' ? null : (int) $m[3],
            'td' => null, 'te' => null, 'forfait' => null, 'date' => null, 'buts' => null, 'cartons' => null];
        if (($m[2] === '?') !== ($m[3] === '?')) {
            self::erreur($r, $n, 'Score à moitié connu : écrivez les deux buts, ou « ?-? ».');
        }
        if ($x['a'] === $x['b']) {
            self::erreur($r, $n, 'Une équipe ne peut pas jouer contre elle-même.');
        }
        if (! empty($m[5])) {
            $note = trim($m[5]);
            if (preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})\s*(?:tab|t\.a\.b\.?|pen\w*|tirs au but)$/iu', $note, $t)) {
                [$x['td'], $x['te']] = [(int) $t[1], (int) $t[2]];
                if ($x['sd'] !== $x['se'] || $x['td'] === $x['te']) {
                    self::erreur($r, $n, 'Tirs au but : seulement après un match nul, et avec un vainqueur.');
                }
            } elseif (preg_match('/^forfait\s+(.+)$/iu', $note, $f)) {
                $qui = self::nom($f[1]);
                $x['forfait'] = self::cle($qui) === self::cle($x['a']) ? 'domicile' : (self::cle($qui) === self::cle($x['b']) ? 'exterieur' : null);
                if (! $x['forfait']) {
                    self::erreur($r, $n, 'Forfait : « (forfait '.$x['a'].') » ou « (forfait '.$x['b'].') ».');
                }
            } else {
                self::erreur($r, $n, 'Parenthèse non comprise « ('.$note.') » : « (4-3 tab) » ou « (forfait Équipe) ».');
            }
        }
        if ($quand) {
            ($d = self::dateHeure($quand)) ? $x['date'] = $d : self::erreur($r, $n, 'Date non comprise « '.$quand.' » : JJ/MM/AAAA HH:MM.');
        }
        $r['blocs'][$bloc]['matchs'][] = $x;
        $match = array_key_last($r['blocs'][$bloc]['matchs']);
    }

    private static function lireEvenements(array &$r, int $n, int $bloc, int $match, string $quoi, string $equipe, string $liste): void
    {
        $x = &$r['blocs'][$bloc]['matchs'][$match];
        $cote = self::cle($equipe) === self::cle($x['a']) ? 'a' : (self::cle($equipe) === self::cle($x['b']) ? 'b' : null);
        if (! $cote) {
            self::erreur($r, $n, '« '.$equipe.' » ne joue pas ce match ('.$x['a'].' - '.$x['b'].').');

            return;
        }
        $cle = str_starts_with($quoi, 'but') ? 'buts' : 'cartons';
        $x[$cle] ??= [];
        $x[$cle.'Inconnus'][$cote] = false;
        foreach (self::liste($liste, false) as $item) {
            if ($item === '?') {
                $x[$cle.'Inconnus'][$cote] = true;

                continue;
            }
            $type = 'normal';
            if (preg_match('/\((csc|contre son camp)\)|\bcsc\b/iu', $item)) {
                $type = 'csc';
            } elseif (preg_match('/\((?:penalty|pen|sp|penalt\w*)\)|\bpenalty\b/iu', $item)) {
                $type = 'penalty';
            }
            $carton = null;
            if ($cle === 'cartons') {
                $plat = Str::lower(Str::ascii($item));
                $carton = str_contains($plat, '2e jaune') || str_contains($plat, 'jaune_rouge') || str_contains($plat, 'deuxieme jaune') ? 'jaune_rouge'
                    : (str_contains($plat, 'rouge') ? 'rouge' : (str_contains($plat, 'jaune') ? 'jaune' : null));
                if (! $carton) {
                    self::erreur($r, $n, 'Carton de « '.$item.' » : précisez jaune, 2e jaune ou rouge.');

                    continue;
                }
            }
            preg_match_all("/\b(\d{1,3})\s*(?:'|’|e\b|min\b|mn\b)/u", $item, $minutes);
            $fois = preg_match('/\bx\s*(\d)\b|\((\d)\)/iu', $item, $mult) ? (int) ($mult[1] ?: $mult[2]) : 1;
            $nomJoueur = trim(preg_replace([
                '/\((?:csc|contre son camp|penalty|pen|sp|penalt\w*|\d)\)/iu', "/\b\d{1,3}\s*(?:'|’|e\b|min\b|mn\b)/u", '/\bx\s*\d\b/iu',
                '/\b(?:2e jaune|deuxieme jaune|deuxième jaune|jaune_rouge|jaune|rouge)\b/iu', '/\b(?:csc|penalty)\b/iu', '/\s+/u',
            ], ['', '', '', '', '', ' '], $item), " ,-'");
            if ($nomJoueur === '' || ! preg_match('/\p{L}{2}/u', $nomJoueur)) {
                self::erreur($r, $n, 'Nom de joueur manquant dans « '.$item.' ».');

                continue;
            }
            $mins = array_map('intval', $minutes[1]);
            $total = max($fois, count($mins));
            for ($k = 0; $k < $total; $k++) {
                $minute = $mins[$k] ?? null;
                if ($minute !== null && ($minute < 1 || $minute > 150)) {
                    self::erreur($r, $n, 'Minute impossible : '.$minute.'.');
                    $minute = null;
                }
                $x[$cle][] = ['cote' => $cote, 'joueur' => $nomJoueur, 'minute' => $minute, 'type' => $cle === 'buts' ? $type : $carton, 'ligne' => $n];
            }
        }
    }

    /** Contrôles d'ensemble : buts / score, équipes connues, poules cohérentes. */
    private static function verifier(array &$r): void
    {
        $declarees = collect($r['poules'])->flatten()->merge($r['sansPoule'])->map(fn ($e) => self::cle($e));
        $vues = [];
        $nbMatchs = 0;
        $complets = 0;
        $aCompleter = 0;
        foreach ($r['blocs'] as $b) {
            if ($b['poule'] && $r['poules'] && ! isset($r['poules'][$b['poule']])) {
                $r['avertissements'][$b['matchs'][0]['ligne'] ?? 0] = $b['poule'].' : absente de la section ÉQUIPES (elle sera créée).';
            }
            foreach ($b['matchs'] as $x) {
                $nbMatchs++;
                foreach (['a', 'b'] as $c) {
                    $vues[self::cle($x[$c])] = $x[$c];
                    if ($b['poule'] && ($p = self::pouleDe($r, $x[$c])) && $p !== $b['poule']) {
                        self::erreur($r, $x['ligne'], '« '.$x[$c].' » est dans la '.$p.', pas dans la '.$b['poule'].'.');
                    }
                }
                if ($x['sd'] === null) {
                    continue;
                }
                if ($b['type'] && $b['type'] !== 'groupes' && $x['sd'] === $x['se'] && $x['td'] === null && ! $x['forfait']) {
                    $r['avertissements'][$x['ligne']] = 'Match nul en '.$b['titre'].' sans tirs au but : vainqueur inconnu.';
                }
                if ($x['forfait']) {
                    $complets++;

                    continue;
                }
                $pour = ['a' => 0, 'b' => 0];
                foreach ($x['buts'] ?? [] as $but) {
                    $pour[$but['cote']]++;
                }
                foreach (['a' => 'sd', 'b' => 'se'] as $c => $s) {
                    if ($pour[$c] > $x[$s]) {
                        self::erreur($r, $x['ligne'], $x[$c].' : '.$pour[$c].' buteur(s) pour '.$x[$s].' but(s) marqué(s).');
                    }
                }
                $pour['a'] === $x['sd'] && $pour['b'] === $x['se'] ? $complets++ : $aCompleter++;
            }
        }
        if ($declarees->isNotEmpty()) {
            foreach ($vues as $cle => $nom) {
                if (! $declarees->contains($cle)) {
                    $r['avertissements'][] = '« '.$nom.' » joue un match mais n’est pas dans la section ÉQUIPES : vérifiez l’orthographe (elle sera créée).';
                }
            }
        }
        foreach ($r['joueurs'] as $equipe => $liste) {
            if (! isset($vues[self::cle($equipe)]) && ! $declarees->contains(self::cle($equipe))) {
                self::erreur($r, $liste[0]['ligne'], 'Effectif de « '.$equipe.' » : cette équipe n’existe pas dans la fiche.');
            }
        }
        if (empty($r['tournoi']['nom'])) {
            $r['manque'][] = 'nom';
        }
        if (empty($r['tournoi']['date_debut'])) {
            $r['manque'][] = 'date_debut';
        }
        ksort($r['erreurs']);
        $r['stats'] = ['poules' => count($r['poules']), 'equipes' => collect($r['poules'])->flatten()->merge($r['sansPoule'])->merge(array_values($vues))->map(fn ($e) => self::cle($e))->unique()->count(),
            'joueurs' => collect($r['joueurs'])->flatten(1)->count(), 'matchs' => $nbMatchs, 'complets' => $complets, 'aCompleter' => $aCompleter,
            'buts' => collect($r['blocs'])->flatMap(fn ($b) => $b['matchs'])->sum(fn ($x) => count($x['buts'] ?? [])),
            'sansScore' => collect($r['blocs'])->flatMap(fn ($b) => $b['matchs'])->whereNull('sd')->count()];
    }

    /**
     * Crée l'édition (ou complète $tournoi) à partir d'une analyse sans erreur.
     *
     * @param  array<string, mixed>  $analyse
     *
     * @throws InvalidArgumentException si la fiche contient des erreurs, ou s'il manque le nom ou la date d'une nouvelle édition
     */
    public static function importer(array $analyse, ?Tournoi $tournoi = null): Tournoi
    {
        if ($analyse['erreurs'] !== []) {
            throw new InvalidArgumentException('La fiche contient '.count($analyse['erreurs']).' erreur(s) à corriger avant l’import.');
        }

        if (! $tournoi && $analyse['manque'] !== []) {
            throw new InvalidArgumentException('Pour créer une édition, la fiche doit donner son nom et sa date de début (section TOURNOI).');
        }

        abort_if($tournoi !== null && ! $tournoi->est_archive, 403);

        return DB::transaction(function () use ($analyse, $tournoi): Tournoi {
            $info = $analyse['tournoi'];
            $tournoi ??= EditionsPassees::creer($info);
            $tournoi->forceFill(array_filter([
                'nom' => $info['nom'] ?? null, 'numero_edition' => $info['numero_edition'] ?? null, 'lieu' => $info['lieu'] ?? null,
                'date_debut' => $info['date_debut'] ?? null, 'date_fin' => $info['date_fin'] ?? null, 'qualifies_par_poule' => $info['qualifies_par_poule'] ?? null,
                'format' => isset($info['format']) ? ($info['format'] === 'elimination' ? FormatTournoi::EliminationDirecte : FormatTournoi::PoulesEtPhaseFinale) : null,
            ], fn (mixed $valeur): bool => $valeur !== null))->save();

            foreach ($analyse['poules'] as $nom => $equipes) {
                $poule = EditionsPassees::poule($tournoi, $nom);

                foreach ($equipes as $equipe) {
                    EditionsPassees::equipe($tournoi, $equipe, $poule);
                }
            }

            foreach ($analyse['sansPoule'] as $equipe) {
                EditionsPassees::equipe($tournoi, $equipe);
            }

            foreach ($analyse['joueurs'] as $nom => $liste) {
                $equipe = EditionsPassees::equipe($tournoi, $nom);

                foreach ($liste as $ligne) {
                    $joueur = EditionsPassees::joueur($equipe, $ligne['nom']);

                    if ($ligne['numero'] !== null && $joueur->numero !== $ligne['numero']) {
                        $joueur->forceFill(['numero' => $ligne['numero']])->save();
                    }
                }
            }

            foreach ($analyse['blocs'] as $bloc) {
                $poule = $bloc['poule'] ? EditionsPassees::poule($tournoi, $bloc['poule']) : null;

                foreach ($bloc['matchs'] as $match) {
                    self::importerLeMatch($tournoi, $bloc['type'], $poule, $match);
                }
            }

            EditionsPassees::finaliser($tournoi);

            return $tournoi->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $match
     */
    private static function importerLeMatch(Tournoi $tournoi, string $type, ?Poule $poule, array $match): void
    {
        $equipes = ['a' => EditionsPassees::equipe($tournoi, $match['a'], $poule)->id, 'b' => EditionsPassees::equipe($tournoi, $match['b'], $poule)->id];
        $rencontre = EditionsPassees::match($tournoi, ['phase' => $type, 'poule_id' => $poule?->id, 'equipe_domicile_id' => $equipes['a'], 'equipe_exterieur_id' => $equipes['b'],
            'score_domicile' => $match['sd'], 'score_exterieur' => $match['se'], 'tab_domicile' => $match['td'], 'tab_exterieur' => $match['te'], 'date' => $match['date']]);

        if ($match['forfait']) {
            $rencontre->forceFill(['forfait' => $match['forfait']])->saveQuietly();
        }

        // Buts et cartons : ceux de la fiche remplacent ; absents de la fiche, ceux déjà saisis à la main sont gardés.
        if ($match['buts'] === null && $match['cartons'] === null) {
            return;
        }

        $saisie = fn (array $ligne): array => ['equipe_id' => $equipes[$ligne['cote']], 'joueur' => $ligne['joueur'], 'minute' => $ligne['minute'], 'type' => $ligne['type']];
        $buts = $match['buts'] !== null ? array_map($saisie, $match['buts'])
            : $rencontre->buts()->with('joueur')->get()->reject(fn (But $but): bool => (bool) $but->joueur?->inconnu)->map(fn (But $but): array => [
                'equipe_id' => $but->type === TypeBut::ContreSonCamp ? array_sum($equipes) - $but->equipe_id : $but->equipe_id,
                'joueur' => $but->joueur?->nomComplet(), 'minute' => $but->minute, 'type' => $but->type->value])->values()->all();
        $cartons = $match['cartons'] !== null ? array_map($saisie, $match['cartons'])
            : $rencontre->cartons()->with('joueur')->get()->map(fn (Carton $carton): array => [
                'equipe_id' => $carton->equipe_id, 'joueur' => $carton->joueur?->nomComplet(), 'minute' => $carton->minute, 'type' => $carton->type->value])->all();
        EditionsPassees::evenements($rencontre, $buts, $cartons);
    }

    /**
     * Fiche d'une édition passée, au même format : à télécharger, compléter, puis réimporter. Ce qui manque est listé
     * dans « À VÉRIFIER ».
     */
    public static function exporter(Tournoi $tournoi): string
    {
        abort_unless($tournoi->est_archive, 403);
        $lignes = ['# Fiche tournoi exportée de '.Marque::nom().' le '.now()->format('d/m/Y à H:i').' (modèle version 1)', '',
            '=== TOURNOI ===',
            'Nom : '.$tournoi->nom,
            'Édition : '.($tournoi->numero_edition ?: '?'),
            'Lieu : '.($tournoi->lieu ?: '?'),
            'Début : '.($tournoi->date_debut?->format('d/m/Y') ?? '?'),
            'Fin : '.($tournoi->date_fin?->format('d/m/Y') ?? '?'),
            'Format : '.($tournoi->format === FormatTournoi::EliminationDirecte ? 'elimination' : 'poules'),
            'Qualifiés par poule : '.($tournoi->qualifies_par_poule ?: '?'), '', '=== ÉQUIPES ==='];
        $equipes = $tournoi->equipes()->with(['poule', 'joueurs' => fn ($query) => $query->where('inconnu', false)->orderBy('nom')])->orderBy('nom')->get();

        foreach ($equipes->whereNotNull('poule_id')->groupBy(fn (Equipe $equipe): string => $equipe->poule->nom)->sortKeys() as $poule => $liste) {
            $lignes[] = $poule.' : '.$liste->pluck('nom')->implode(', ');
        }

        if (($sansPoule = $equipes->whereNull('poule_id'))->isNotEmpty()) {
            $lignes[] = 'Phase finale seulement : '.$sansPoule->pluck('nom')->implode(', ');
        }

        array_push($lignes, '', '=== JOUEURS ===');

        foreach ($equipes->filter(fn (Equipe $equipe): bool => $equipe->joueurs->isNotEmpty()) as $equipe) {
            $lignes[] = $equipe->nom.' : '.$equipe->joueurs->map(fn (Joueur $joueur): string => $joueur->nomComplet().($joueur->numero ? ' ('.$joueur->numero.')' : ''))->implode(', ');
        }

        array_push($lignes, '', '=== MATCHS ===');
        $questions = [];
        $groupes = $tournoi->rencontres()->with(['equipeDomicile', 'equipeExterieur', 'poule', 'buts.joueur', 'cartons.joueur'])->reorder()->get()
            ->sortBy(fn (Rencontre $match): array => [self::rang($match), $match->poule?->nom ?? '', $match->date_heure?->timestamp ?? PHP_INT_MAX, $match->id])
            ->groupBy(fn (Rencontre $match): string => $match->estDePoule() ? ($match->poule?->nom ?? 'Poule A') : self::TITRES[EditionsPassees::phaseDe($match)]);

        foreach ($groupes as $titre => $matchs) {
            array_push($lignes, '', '['.$titre.']');

            foreach ($matchs as $match) {
                self::ecrireLeMatch($match, $titre, $lignes, $questions);
            }
        }

        array_push($lignes, '', '=== À VÉRIFIER ===', ...($questions === [] ? ['# Rien à vérifier : la fiche est complète.'] : array_map(fn (string $question): string => '- '.$question, $questions)));

        return implode("\n", $lignes)."\n";
    }

    private static function rang(Rencontre $match): int
    {
        return $match->estDePoule() ? 0 : ($match->estDuBarrage() ? 1 : 1 + 2 * (int) $match->tour + ($match->est_petite_finale ? 0 : 1));
    }

    /**
     * @param  list<string>  $lignes
     * @param  list<string>  $questions
     */
    private static function ecrireLeMatch(Rencontre $match, string $titre, array &$lignes, array &$questions): void
    {
        [$a, $b] = [$match->equipeDomicile->nom, $match->equipeExterieur->nom];
        $connu = $match->score() !== null;
        $note = match (true) {
            $match->forfait === 'domicile' => ' (forfait '.$a.')',
            $match->forfait === 'exterieur' => ' (forfait '.$b.')',
            $match->tab_domicile !== null && $match->tab_exterieur !== null => ' ('.$match->tab_domicile.'-'.$match->tab_exterieur.' tab)',
            default => '',
        };
        $lignes[] = $a.' '.($connu ? $match->score_domicile.'-'.$match->score_exterieur : '?-?').' '.$b.$note
            .($match->date_heure ? ' | '.$match->date_heure->format($match->date_heure->format('H:i') === '00:00' ? 'd/m/Y' : 'd/m/Y H:i') : '');

        if (! $connu) {
            $questions[] = 'Score de '.$a.' - '.$b.' ('.$titre.') inconnu.';

            return;
        }

        foreach ([[$match->equipe_domicile_id, $a, $b, (int) $match->score_domicile], [$match->equipe_exterieur_id, $b, $a, (int) $match->score_exterieur]] as [$id, $nom, $adversaire, $score]) {
            // Buts comptés pour cette équipe ; contre son camp : marqué par un joueur adverse.
            $buts = $match->buts->filter(fn (But $but): bool => ! $but->joueur?->inconnu && (((int) $but->equipe_id === (int) $id) xor ($but->type === TypeBut::ContreSonCamp)));
            $textes = $buts->sortBy('minute')->map(fn (But $but): string => $but->joueur?->nomComplet().($but->type === TypeBut::ContreSonCamp ? ' (csc)' : '')
                .($but->minute ? ' '.$but->minute."'" : '').($but->type === TypeBut::Penalty ? ' (penalty)' : ''))->values();

            if (! $match->forfait && $buts->count() < $score) {
                $textes->push('?');
                $questions[] = $nom.' : '.($score - $buts->count()).' buteur(s) inconnu(s) contre '.$adversaire.' ('.$titre.').';
            }

            if ($textes->isNotEmpty()) {
                $lignes[] = '    Buts '.$nom.' : '.$textes->implode(', ');
            }

            $cartons = $match->cartons->where('equipe_id', $id)->sortBy('minute');

            if ($cartons->isNotEmpty()) {
                $lignes[] = '    Cartons '.$nom.' : '.$cartons->map(fn (Carton $carton): string => $carton->joueur?->nomComplet().' '
                    .['jaune' => 'jaune', 'jaune_rouge' => '2e jaune', 'rouge' => 'rouge'][$carton->type->value].($carton->minute ? ' '.$carton->minute."'" : ''))->implode(', ');
            }
        }
    }

    /** Ajoute une erreur à la ligne $n (plusieurs erreurs sur une même ligne sont gardées). */
    private static function erreur(array &$r, int $n, string $message): void
    {
        $r['erreurs'][$n] = isset($r['erreurs'][$n]) && ! str_contains($r['erreurs'][$n], $message) ? $r['erreurs'][$n].' · '.$message : $message;
    }

    /** @return array<int, string> */
    private static function liste(string $texte, bool $noms = true): array
    {
        return collect(preg_split('/\s*[,;]\s*/u', trim($texte)))->map(fn ($e) => $noms ? self::nom($e) : trim($e))->filter(fn ($e) => $e !== '')->values()->all();
    }

    private static function nom(string $nom): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', $nom), " .\t"), 80, '');
    }

    private static function cle(string $nom): string
    {
        return Effectif::normaliser($nom);
    }

    private static function pouleDe(array $r, string $equipe): ?string
    {
        foreach ($r['poules'] as $p => $liste) {
            if (in_array(self::cle($equipe), array_map(fn ($e) => self::cle($e), $liste), true)) {
                return $p;
            }
        }

        return null;
    }

    private static function date(string $v): ?string
    {
        if (! preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', trim($v), $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
    }

    private static function dateHeure(string $v): ?string
    {
        if (! preg_match('/^(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4})(?:\s+(?:à\s+)?([01]?\d|2[0-3])\s*[:hH]\s*([0-5]\d)?)?$/u', trim($v), $m) || ! ($d = self::date($m[1]))) {
            return null;
        }

        return isset($m[2]) && $m[2] !== '' ? $d.' '.sprintf('%02d:%02d', (int) $m[2], (int) ($m[3] ?? 0)).':00' : $d;
    }
}
