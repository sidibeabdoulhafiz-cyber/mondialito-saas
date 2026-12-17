<?php

namespace App\Support\Equipes;

use App\Enums\PosteJoueur;
use App\Enums\StatutEquipe;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Equipe;
use App\Models\Tournoi;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as OptionsCsv;
use OpenSpout\Reader\CSV\Reader as LecteurCsv;
use OpenSpout\Reader\XLSX\Reader as LecteurXlsx;
use OpenSpout\Writer\XLSX\Writer as EcrivainXlsx;
use Throwable;

/**
 * Import des équipes et de leurs joueurs depuis un fichier Excel (.xlsx) ou CSV (cahier des charges, section 23).
 * Une ligne par joueur ; une ligne avec seulement le nom de l'équipe crée l'équipe sans joueur. Chaque joueur passe
 * par les règles de l'effectif (plafond, âge, numéro, joueur déjà en lice ailleurs) : une ligne refusée est signalée,
 * les autres sont importées.
 */
final class ImportEquipes
{
    /**
     * Colonnes du modèle, dans l'ordre. Les en-têtes sont reconnus sans tenir compte des accents ni des majuscules.
     *
     * @var array<string, string>
     */
    public const COLONNES = [
        'equipe' => 'Équipe',
        'ville' => 'Ville',
        'telephone' => 'Téléphone',
        'prenom' => 'Prénom',
        'nom' => 'Nom',
        'poste' => 'Poste',
        'numero' => 'Numéro',
        'date_naissance' => 'Date de naissance',
    ];

    public const LIGNES_MAX = 2000;

    /**
     * Lignes du fichier, indexées par numéro de ligne (2 = première ligne après les en-têtes).
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function lire(string $fichier, string $extension): array
    {
        $lecteur = strtolower($extension) === 'xlsx' ? new LecteurXlsx : new LecteurCsv($this->optionsCsv($fichier));
        $lignes = [];
        $entetes = null;

        try {
            $lecteur->open($fichier);

            foreach ($lecteur->getSheetIterator() as $feuille) {
                foreach ($feuille->getRowIterator() as $numero => $ligne) {
                    /** @var Row $ligne */
                    $valeurs = $ligne->toArray();

                    if ($entetes === null) {
                        $entetes = array_map(fn (mixed $entete): ?string => $this->cle((string) $entete), $valeurs);

                        continue;
                    }

                    if (count($lignes) >= self::LIGNES_MAX) {
                        throw ValidationException::withMessages(['fichier' => 'Le fichier dépasse '.self::LIGNES_MAX.' lignes : découpez-le.']);
                    }

                    $donnees = [];

                    foreach ($entetes as $i => $cle) {
                        if ($cle !== null) {
                            $donnees[$cle] = is_string($valeurs[$i] ?? null) ? trim($valeurs[$i]) : ($valeurs[$i] ?? null);
                        }
                    }

                    if (array_filter($donnees, fn (mixed $valeur): bool => filled($valeur)) !== []) {
                        $lignes[(int) $numero] = $donnees;
                    }
                }

                break;   // première feuille seulement
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['fichier' => 'Ce fichier est illisible : enregistrez-le au format Excel (.xlsx) ou CSV.']);
        } finally {
            $lecteur->close();
        }

        if ($entetes === null || ! in_array('equipe', $entetes, true)) {
            throw ValidationException::withMessages(['fichier' => 'La colonne « Équipe » est introuvable : partez du modèle à télécharger.']);
        }

        return $lignes;
    }

    /**
     * Crée les équipes (ou complète celles du même nom) et ajoute leurs joueurs.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array{equipes: int, joueurs: int, erreurs: list<string>}
     */
    public function importer(Tournoi $tournoi, User $par, array $lignes, bool $inscrire = true): array
    {
        $rapport = ['equipes' => 0, 'joueurs' => 0, 'erreurs' => []];
        $equipes = [];

        foreach ($lignes as $numero => $ligne) {
            $nomEquipe = mb_substr(trim((string) ($ligne['equipe'] ?? '')), 0, 60);

            if ($nomEquipe === '') {
                $rapport['erreurs'][] = 'Ligne '.$numero.' : nom de l’équipe manquant.';

                continue;
            }

            try {
                $cle = mb_strtolower($nomEquipe);
                $equipes[$cle] ??= $this->equipe($tournoi, $nomEquipe, $ligne, $inscrire, $rapport, $numero);

                if (filled($ligne['nom'] ?? null) || filled($ligne['prenom'] ?? null)) {
                    Effectif::ajouter($par, $equipes[$cle], $this->joueur($ligne));
                    $rapport['joueurs']++;
                }
            } catch (ValidationException $exception) {
                $rapport['erreurs'][] = 'Ligne '.$numero.' : '.collect($exception->errors())->flatten()->first();
            } catch (RegleTournoiEnfreinte $exception) {
                $rapport['erreurs'][] = 'Ligne '.$numero.' : '.$exception->getMessage();
            }
        }

        return $rapport;
    }

    /**
     * Modèle à remplir : les en-têtes et un exemple. Retourne le chemin du fichier temporaire.
     */
    public function modele(): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'modele').'.xlsx';
        $ecrivain = new EcrivainXlsx;
        $ecrivain->openToFile($fichier);
        $ecrivain->addRow(Row::fromValues(array_values(self::COLONNES)));
        $ecrivain->addRow(Row::fromValues(['AS Exemple', 'Toumodi', '07 00 00 00 00', 'Koffi', 'Yao', 'Gardien', 1, '15/03/2004']));
        $ecrivain->addRow(Row::fromValues(['AS Exemple', '', '', 'Awa', 'Konan', 'Attaquant', 9, '']));
        $ecrivain->close();

        return $fichier;
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @param  array{equipes: int, joueurs: int, erreurs: list<string>}  $rapport
     */
    private function equipe(Tournoi $tournoi, string $nom, array $ligne, bool $inscrire, array &$rapport, int $numero): Equipe
    {
        $existante = $tournoi->equipes()->whereRaw('lower(nom) = ?', [mb_strtolower($nom)])->first();

        if ($existante) {
            return $existante;
        }

        $equipe = new Equipe([
            'nom' => $nom,
            'ville' => filled($ligne['ville'] ?? null) ? mb_substr((string) $ligne['ville'], 0, 80) : null,
            'telephone' => filled($ligne['telephone'] ?? null) ? mb_substr((string) $ligne['telephone'], 0, 20) : null,
        ]);
        $equipe->tournoi()->associate($tournoi);
        $equipe->statut = StatutEquipe::EnAttente;
        $equipe->save();
        $rapport['equipes']++;

        if ($inscrire) {
            try {
                $equipe->changerStatut(StatutEquipe::Inscrite);
            } catch (RegleTournoiEnfreinte $exception) {
                $rapport['erreurs'][] = 'Ligne '.$numero.' : « '.$nom.' » créée mais laissée à valider : '.$exception->getMessage();
            }
        }

        return $equipe;
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    private function joueur(array $ligne): array
    {
        return [
            'prenom' => mb_substr((string) ($ligne['prenom'] ?? ''), 0, 80),
            'nom' => mb_substr((string) ($ligne['nom'] ?? ''), 0, 80),
            'poste' => $this->poste($ligne['poste'] ?? null),
            'numero' => is_numeric($ligne['numero'] ?? null) ? (int) $ligne['numero'] : null,
            'date_naissance' => $this->date($ligne['date_naissance'] ?? null),
        ];
    }

    private function poste(mixed $valeur): ?PosteJoueur
    {
        $texte = Effectif::normaliser(is_string($valeur) ? $valeur : null);

        if ($texte === '') {
            return null;
        }

        foreach (PosteJoueur::cases() as $poste) {
            if ($texte === Effectif::normaliser($poste->getLabel()) || $texte === Effectif::normaliser($poste->value)) {
                return $poste;
            }
        }

        // Mots courts : « gardien », « défenseur », « milieu », « ailier », « attaquant ».
        foreach (PosteJoueur::cases() as $poste) {
            if (str_starts_with(Effectif::normaliser($poste->getLabel()), $texte)) {
                return $poste;
            }
        }

        return null;
    }

    /**
     * @throws ValidationException
     */
    private function date(mixed $valeur): ?string
    {
        if ($valeur instanceof DateTimeInterface) {
            return Carbon::instance($valeur)->toDateString();
        }

        $texte = trim((string) $valeur);

        if ($texte === '') {
            return null;
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $texte);
            } catch (Throwable) {
                continue;
            }

            if ($date && $date->format($format) === $texte) {
                return $date->toDateString();
            }
        }

        throw ValidationException::withMessages(['date_naissance' => 'Date de naissance « '.$texte.' » illisible : écrivez-la jj/mm/aaaa.']);
    }

    private function cle(string $entete): ?string
    {
        $texte = Effectif::normaliser($entete);

        foreach (self::COLONNES as $cle => $libelle) {
            if ($texte === Effectif::normaliser($libelle) || $texte === Effectif::normaliser($cle)) {
                return $cle;
            }
        }

        return match ($texte) {
            'nom de l equipe', 'club' => 'equipe',
            'tel' => 'telephone',
            'n', 'no', 'maillot', 'dossard' => 'numero',
            'naissance', 'ne le' => 'date_naissance',
            default => null,
        };
    }

    /**
     * Excel en français enregistre ses CSV avec des points-virgules : le séparateur est deviné sur la première ligne.
     *
     * @throws ValidationException
     */
    private function optionsCsv(string $fichier): OptionsCsv
    {
        $flux = @fopen($fichier, 'r');

        if (! $flux) {
            throw ValidationException::withMessages(['fichier' => 'Ce fichier est illisible.']);
        }

        $premiere = (string) fgets($flux);
        fclose($flux);

        $options = new OptionsCsv;
        $options->FIELD_DELIMITER = substr_count($premiere, ';') > substr_count($premiere, ',') ? ';' : ',';

        return $options;
    }
}
