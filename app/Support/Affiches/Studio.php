<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\Marque;
use App\Support\Organisations\Staff;
use App\Support\PdfImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Studio d'affiches : l'organisateur choisit un match et une photo, la plateforme fait l'affiche. Ce qui est ouvert
 * dépend du forfait, réglé dans la console.
 */
final class Studio
{
    /**
     * L'A4 a 3 mm de fond perdu de chaque côté, à 300 points par pouce.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const FORMATS = ['portrait' => [1080, 1350], 'story' => [1080, 1920], 'carre' => [1080, 1080], 'a4' => [2551, 3579]];

    public const LIBELLES = ['portrait' => 'Publication', 'story' => 'Story et statut WhatsApp', 'carre' => 'Carré'];

    /**
     * @return array<string, string>
     */
    public static function types(Organisation $organisation): array
    {
        $ouverts = $organisation->forfait?->affiches_types;

        return $organisation->forfait === null ? TypeAffiche::options() : array_intersect_key(TypeAffiche::options(), array_flip($ouverts ?? []));
    }

    public static function maxPartenaires(Organisation $organisation): int
    {
        return $organisation->forfait === null ? 20 : $organisation->forfait->affiches_partenaires;
    }

    public static function peutImprimer(Organisation $organisation): bool
    {
        return $organisation->forfait === null || $organisation->forfait->affiches_impression;
    }

    /**
     * Affiches encore possibles ce mois-ci ; null = sans limite.
     */
    public static function restantes(Organisation $organisation): ?int
    {
        $limite = $organisation->forfait?->affiches_par_mois;

        return $limite === null ? null : max(0, $limite - Affiche::query()->where('created_at', '>=', now()->startOfMonth())->count());
    }

    /**
     * @param  array{type: string, rencontre_id?: int|string|null, tournoi_id?: int|string|null, jour?: ?string, poule_id?: int|string|null, modele_affiche_id?: int|string|null, cadrage?: ?string, titre?: ?string, message?: ?string, places?: ?string, partenaires?: list<int|string>|null}  $donnees
     * @param  list<UploadedFile>  $photos
     *
     * @throws ValidationException
     */
    public static function creer(Organisation $organisation, User $par, array $donnees, array $photos = []): Affiche
    {
        abort_unless(Staff::peutGerer($par, $organisation), 403);
        $type = TypeAffiche::tryFrom((string) $donnees['type']);

        if (! $type || ! isset(self::types($organisation)[$type->value])) {
            throw ValidationException::withMessages(['type' => 'Cette affiche n’est pas comprise dans votre forfait.']);
        }

        if (self::restantes($organisation) === 0) {
            throw ValidationException::withMessages(['type' => 'Vous avez utilisé toutes les affiches de ce mois.']);
        }

        $rencontre = $type->demandeUnMatch() ? Rencontre::query()->findOrFail($donnees['rencontre_id'] ?? 0) : null;

        if ($type === TypeAffiche::Resultat && $rencontre?->score() === null) {
            throw ValidationException::withMessages(['rencontre_id' => 'Ce match n’a pas encore de score.']);
        }

        $tournoi = $rencontre ? $rencontre->tournoi : Tournoi::query()->findOrFail($donnees['tournoi_id'] ?? 0);
        $partenaires = Partenaire::query()->whereIn('id', $donnees['partenaires'] ?? [])->pourTournoi($tournoi->id)->reorder()->orderBy('ordre')->orderBy('id')->pluck('id')->all();
        $max = self::maxPartenaires($organisation);

        if (count($partenaires) > $max) {
            throw ValidationException::withMessages(['partenaires' => 'Votre forfait permet '.$max.' partenaire(s) par affiche.']);
        }

        if ($type === TypeAffiche::Partenaires && $partenaires === []) {
            throw ValidationException::withMessages(['partenaires' => 'Choisissez au moins un partenaire.']);
        }

        $affiche = new Affiche;
        $affiche->forceFill(['tournoi_id' => $tournoi->id, 'jour' => $type === TypeAffiche::Programme ? ($donnees['jour'] ?? null) : null,
            'poule_id' => $type->accepteUnePoule() && filled($donnees['poule_id'] ?? null) ? $tournoi->poules()->findOrFail($donnees['poule_id'])->id : null,
            'modele_affiche_id' => self::modele($organisation, $type, $donnees['modele_affiche_id'] ?? null),
            'cadrage' => in_array($donnees['cadrage'] ?? null, ['gauche', 'droite'], true) ? $donnees['cadrage'] : 'centre',
            'rencontre_id' => $rencontre?->id, 'user_id' => $par->id, 'type' => $type,
            'titre' => self::texte($donnees['titre'] ?? null), 'message' => self::texte($donnees['message'] ?? null), 'places' => self::texte($donnees['places'] ?? null),
            'partenaires' => $partenaires]);

        if ($manque = Contenu::manque($affiche)) {
            throw ValidationException::withMessages(['type' => $manque]);
        }

        $affiche->forceFill(['photos' => $type->estUneListe() ? [] : array_map(PhotoAffiche::ranger(...), array_slice(array_values($photos), 0, 2))])->save();

        return $affiche;
    }

    /**
     * Image JPEG de l'affiche, refaite quand un détail du match ou du tournoi change. Null sans GD.
     */
    public static function image(Affiche $affiche, string $format): ?string
    {
        abort_unless(isset(self::FORMATS[$format]), 404);

        if (! Gd::disponible()) {
            return null;
        }

        $affiche->loadMissing(['organisation', 'tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'rencontre.poule', 'modele']);
        // Le logo et la couleur du tournoi passent avant ceux de l'organisation.
        $affiche = (clone $affiche)->setRelation('organisation', Marque::pour($affiche->organisation, $affiche->tournoi));
        $partenaires = Partenaire::query()->whereIn('id', $affiche->partenaires ?? [])->orderBy('ordre')->orderBy('id')->get();
        $rencontre = $affiche->rencontre;
        $empreinte = substr(md5((string) json_encode([Dessin::VERSION, $affiche->updated_at, $affiche->modele?->updated_at, Filigrane::pour($affiche->organisation), $affiche->organisation->only(['nom', 'logo', 'couleur', 'slug']),
            $affiche->tournoi->only(['nom', 'lieu', 'date_debut', 'date_fin']), $rencontre?->only(['date_heure', 'terrain', 'statut']), $rencontre?->score(),
            $rencontre?->equipeDomicile?->only(['nom', 'logo']), $rencontre?->equipeExterieur?->only(['nom', 'logo']), $partenaires->map->only(['nom', 'logo'])->all(), self::etatDuTournoi($affiche)])), 0, 12);
        $dossier = Storage::disk('local')->path('visuels');
        $base = $dossier.'/affiche-'.$affiche->ulid.'-'.$format.'-';
        $chemin = $base.$empreinte.'.jpg';

        if (! is_file($chemin)) {
            Memoire::prevoir();
            File::ensureDirectoryExists($dossier);
            array_map(unlink(...), glob($base.'*.jpg') ?: []);
            file_put_contents($chemin, Gd::jpeg(Dessin::pour($affiche, $partenaires, self::FORMATS[$format]), $format === 'a4' ? 92 : 90));
        }

        return $chemin;
    }

    /**
     * Fichier A4 à 300 points par pouce, pour l'imprimeur.
     */
    public static function pdf(Affiche $affiche): ?string
    {
        $image = self::image($affiche, 'a4');

        return $image ? PdfImages::depuisJpegs([(string) file_get_contents($image)], 612.28, 858.9, $affiche->type->libelle()) : null;
    }

    /**
     * Ce qui change une affiche en liste : matchs, scores, poules, noms et logos des équipes.
     *
     * @return array<int, mixed>
     */
    private static function etatDuTournoi(Affiche $affiche): array
    {
        if (! $affiche->type->estUneListe()) {
            return [];
        }

        $rencontres = $affiche->tournoi->rencontres();
        $equipes = $affiche->tournoi->equipes();

        return [$affiche->tournoi->champion_id, $rencontres->count(), $rencontres->max('rencontres.updated_at'), $equipes->count(), $equipes->max('equipes.updated_at'), $affiche->poule?->nom];
    }

    /**
     * Le modèle choisi s'il est ouvert à ce forfait, sinon le premier du catalogue.
     */
    private static function modele(Organisation $organisation, TypeAffiche $type, int|string|null $choix): ?int
    {
        $ouverts = ModeleAffiche::ouverts($organisation, $type);

        return ($ouverts->firstWhere('id', (int) $choix) ?? $ouverts->first())?->id;
    }

    /**
     * Change le modèle ou les textes ; le match et les photos restent.
     *
     * @param  array<string, mixed>  $donnees
     */
    public static function modifier(Affiche $affiche, User $par, array $donnees): void
    {
        abort_unless(Staff::peutGerer($par, $affiche->organisation), 403);
        $affiche->forceFill(['modele_affiche_id' => self::modele($affiche->organisation, $affiche->type, $donnees['modele_affiche_id'] ?? null),
            ...array_map(self::texte(...), array_intersect_key($donnees, array_flip(['titre', 'message', 'places'])))])->save();
    }

    private static function texte(?string $texte): ?string
    {
        $texte = trim((string) preg_replace('/\s+/u', ' ', (string) $texte));

        return $texte === '' ? null : $texte;
    }
}
