<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\Joueur;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\Marque;
use App\Support\Organisations\Staff;
use App\Support\PdfImages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /** Choix « une affiche pour chaque poule ». */
    public const CHAQUE_POULE = 'chacune';

    /** Aperçu montré pendant la conception. */
    private const APERCU = [540, 675];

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
     * @param  array{type: string, rencontre_id?: int|string|null, tournoi_id?: int|string|null, jour?: ?string, tour?: ?string, poule_id?: int|string|null, modele_affiche_id?: int|string|null, cadrage?: ?string, titre?: ?string, message?: ?string, places?: ?string, partenaires?: list<int|string>|null}  $donnees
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

        if ($type->demandeUnScore() && $rencontre?->score() === null) {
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
            'tour' => $type === TypeAffiche::Tour ? ($donnees['tour'] ?? null) : null,
            'poule_id' => $type->accepteUnePoule() && filled($donnees['poule_id'] ?? null) ? $tournoi->poules()->findOrFail($donnees['poule_id'])->id : null,
            'modele_affiche_id' => self::modele($organisation, $type, $donnees['modele_affiche_id'] ?? null),
            'cadrage' => in_array($donnees['cadrage'] ?? null, ['gauche', 'droite'], true) ? $donnees['cadrage'] : 'centre',
            ...self::joueur($type, $rencontre, $donnees),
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
     * Une affiche pour chaque poule du tournoi, avec les mêmes réglages. Toutes ou aucune.
     *
     * @param  array<string, mixed>  $donnees
     * @return Collection<int, Affiche>
     *
     * @throws ValidationException
     */
    public static function creerParPoule(Organisation $organisation, User $par, array $donnees): Collection
    {
        $poules = Poule::query()->where('tournoi_id', $donnees['tournoi_id'] ?? 0)->whereHas('equipes')->orderBy('ordre')->pluck('id');

        if ($poules->isEmpty()) {
            throw ValidationException::withMessages(['poule_id' => 'Les équipes ne sont pas encore placées dans les poules.']);
        }

        if (($restent = self::restantes($organisation)) !== null && $restent < $poules->count()) {
            throw ValidationException::withMessages(['poule_id' => 'Il faut '.$poules->count().' affiches et il vous en reste '.$restent.' ce mois-ci.']);
        }

        return DB::transaction(fn (): Collection => new Collection($poules->map(fn (int $poule): Affiche => self::creer($organisation, $par, [...$donnees, 'poule_id' => $poule]))->all()));
    }

    /**
     * L'homme du match : un joueur des deux équipes, sinon un nom écrit et l'une des deux équipes.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{joueur_id: ?int, joueur_nom: ?string, equipe_id: ?int}
     */
    private static function joueur(TypeAffiche $type, ?Rencontre $rencontre, array $donnees): array
    {
        $vide = ['joueur_id' => null, 'joueur_nom' => null, 'equipe_id' => null];

        if ($type !== TypeAffiche::HommeDuMatch || ! $rencontre) {
            return $vide;
        }

        $equipes = array_filter([$rencontre->equipe_domicile_id, $rencontre->equipe_exterieur_id]);

        if (filled($donnees['joueur_id'] ?? null)) {
            return [...$vide, 'joueur_id' => Joueur::query()->whereKey($donnees['joueur_id'])->whereIn('equipe_id', $equipes)->value('id')];
        }

        return [...$vide, 'joueur_nom' => self::texte(mb_substr((string) ($donnees['joueur_nom'] ?? ''), 0, 60)), 'equipe_id' => in_array((int) ($donnees['equipe_id'] ?? 0), $equipes, true) ? (int) $donnees['equipe_id'] : null];
    }

    /**
     * « Une affiche par poule » se montre avec la première.
     */
    private static function pouleDuBrouillon(TypeAffiche $type, int $tournoi, int|string|null $poule): ?int
    {
        if (blank($poule) || ! $type->accepteUnePoule()) {
            return null;
        }

        return $poule === self::CHAQUE_POULE ? Poule::query()->where('tournoi_id', $tournoi)->whereHas('equipes')->orderBy('ordre')->value('id') : (int) $poule;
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

        $affiche->loadMissing(['organisation', 'tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'rencontre.poule', 'modele', 'joueur.equipe', 'equipe']);
        // Le logo et la couleur du tournoi passent avant ceux de l'organisation.
        $affiche = (clone $affiche)->setRelation('organisation', Marque::pour($affiche->organisation, $affiche->tournoi));
        self::poserLeChampion($affiche);
        $partenaires = self::partenaires($affiche);
        $rencontre = $affiche->rencontre;
        $empreinte = substr(md5((string) json_encode([Dessin::VERSION, $affiche->updated_at, $affiche->modele?->updated_at, Filigrane::pour($affiche->organisation), $affiche->organisation->only(['nom', 'logo', 'couleur', 'slug']),
            $affiche->tournoi->only(['nom', 'lieu', 'date_debut', 'date_fin']), $rencontre?->only(['date_heure', 'terrain', 'statut']), $rencontre?->score(),
            $rencontre?->equipeDomicile?->only(['nom', 'logo']), $rencontre?->equipeExterieur?->only(['nom', 'logo']), $partenaires->map->only(['nom', 'logo'])->all(), $affiche->tournoi->champion?->only(['id', 'nom', 'logo']),
            [$affiche->nomDuJoueur(), $affiche->joueur?->numero, $affiche->equipeDuJoueur()?->only(['nom', 'logo']), $affiche->butsDuJoueur()], self::etatDuTournoi($affiche)])), 0, 12);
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
     * Le champion se lit dans la finale quand il n'est pas encore enregistré. Copie : le tournoi lui-même ne change pas.
     */
    private static function poserLeChampion(Affiche $affiche): void
    {
        if (in_array($affiche->type, [TypeAffiche::Champion, TypeAffiche::Tableau], true)) {
            $affiche->setRelation('tournoi', (clone $affiche->tournoi)->setRelation('champion', Contenu::champion($affiche->tournoi)));
        }
    }

    /**
     * @return Collection<int, Partenaire>
     */
    private static function partenaires(Affiche $affiche): Collection
    {
        return Partenaire::query()->whereIn('id', $affiche->partenaires ?? [])->orderBy('ordre')->orderBy('id')->get();
    }

    /**
     * Garde ce que l'organisateur est en train de choisir, pour le montrer dans chaque modèle avant de créer l'affiche.
     * Rien n'est enregistré et rien n'est décompté du forfait. Null tant qu'il manque un match, un tournoi ou des équipes.
     *
     * @param  array<string, mixed>  $donnees
     * @param  list<string>  $photos  Adresses complètes, ou chemins du disque privé.
     */
    public static function brouillon(Organisation $organisation, array $donnees, array $photos = []): ?string
    {
        $type = TypeAffiche::tryFrom((string) ($donnees['type'] ?? ''));

        if (! $type) {
            return null;
        }

        $rencontre = $type->demandeUnMatch() ? Rencontre::query()->find($donnees['rencontre_id'] ?? null) : null;
        $tournoi = $rencontre ? $rencontre->tournoi_id : ($type->demandeUnMatch() ? null : Tournoi::query()->whereKey($donnees['tournoi_id'] ?? null)->value('id'));

        if (! $tournoi || ($type->demandeUnScore() && $rencontre?->score() === null)) {
            return null;
        }

        $attributs = ['type' => $type->value, 'tournoi_id' => $tournoi, 'rencontre_id' => $rencontre?->id, 'cadrage' => $donnees['cadrage'] ?? 'centre',
            'jour' => $type === TypeAffiche::Programme ? ($donnees['jour'] ?? null) : null, 'tour' => $type === TypeAffiche::Tour ? ($donnees['tour'] ?? null) : null,
            'poule_id' => self::pouleDuBrouillon($type, $tournoi, $donnees['poule_id'] ?? null), ...self::joueur($type, $rencontre, $donnees),
            ...array_map(fn (mixed $texte): ?string => self::texte(mb_substr((string) $texte, 0, 110)), array_intersect_key($donnees, array_flip(['titre', 'message', 'places']))),
            'partenaires' => array_slice(array_map(intval(...), array_values($donnees['partenaires'] ?? [])), 0, self::maxPartenaires($organisation)),
            'photos' => $type->estUneListe() ? [] : array_slice(array_values($photos), 0, 2)];

        if (Contenu::manque((new Affiche)->forceFill($attributs)) || ($type === TypeAffiche::Partenaires && $attributs['partenaires'] === [])) {
            return null;
        }

        $cle = md5((string) json_encode($attributs));
        Cache::put(self::cleDuBrouillon($organisation, $cle), $attributs, now()->addHours(3));

        return $cle;
    }

    /**
     * Aperçu d'un modèle : le brouillon s'il existe encore, sinon l'exemple. JPEG, ou null sans GD.
     */
    public static function apercu(Organisation $organisation, ModeleAffiche $modele, TypeAffiche $type, ?string $brouillon = null): ?string
    {
        $attributs = $brouillon ? Cache::get(self::cleDuBrouillon($organisation, $brouillon)) : null;

        if (! is_array($attributs) || ! Gd::disponible()) {
            return Dessin::exemple($modele, $type, $organisation);
        }

        $affiche = (new Affiche)->forceFill($attributs)->load(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'rencontre.poule', 'poule', 'joueur.equipe', 'equipe']);

        if (! $affiche->tournoi) {
            return Dessin::exemple($modele, $type, $organisation);
        }

        Memoire::prevoir();
        self::poserLeChampion($affiche);
        $affiche->setRelation('modele', $modele)->setRelation('organisation', Marque::pour($organisation, $affiche->tournoi));

        return Gd::jpeg(Dessin::pour($affiche, self::partenaires($affiche), self::APERCU), 84);
    }

    private static function cleDuBrouillon(Organisation $organisation, string $cle): string
    {
        return 'brouillon-affiche:'.$organisation->id.':'.$cle;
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

        return [$rencontres->count(), $rencontres->max('rencontres.updated_at'), $equipes->count(), $equipes->max('equipes.updated_at'), $affiche->poule?->nom, $rencontres->sum('score_domicile'), $rencontres->sum('score_exterieur')];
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
