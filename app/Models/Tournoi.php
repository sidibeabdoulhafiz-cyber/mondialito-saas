<?php

namespace App\Models;

use App\Enums\ChoixRepechage;
use App\Enums\Fonction;
use App\Enums\FormatTournoi;
use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Equipes\ListeAttente;
use App\Support\Equipes\SuiviInscriptions;
use App\Support\Facturation\Avantages;
use App\Support\Filigrane;
use App\Support\Marque;
use App\Support\Paiements\Paiements;
use App\Support\Push\AlertesPush;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\FormatDuTableau;
use App\Support\Tournois\TableauPersonnalise;
use Database\Factories\TournoiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable([
    'nom', 'slug', 'logo', 'couleur', 'photo_couverture', 'theme_tournoi_id', 'description', 'lieu', 'parrain', 'date_debut', 'date_fin', 'motif_report', 'numero_edition',
    'format', 'max_equipes', 'equipes_par_poule', 'qualifies_par_poule', 'choix_repechage',
    'systeme_croisement', 'tableau_final', 'etapes', 'petite_finale', 'regles_elimination',
    'regle_impair', 'regle_nul', 'criteres', 'bareme_fair_play', 'jaunes_avant_suspension', 'regles_phases',
    'tirage_at', 'tirage_lieu', 'tirage_infos', 'tirage_rappel_auto',
    'montant_inscription', 'max_joueurs_equipe', 'licences_gratuites', 'prix_licence',
    'licences_supplementaires_max', 'score_forfait',
    'est_epingle', 'ordre_epingle', 'mis_en_avant',
])]
class Tournoi extends Model
{
    /** @use HasFactory<TournoiFactory> */
    use ADesImages, AppartientAOrganisation, HasFactory, HasUlids;

    private const COLONNES_IMAGES = ['logo', 'photo_couverture'];

    /**
     * Champs du format, figés dès l'ouverture des inscriptions.
     *
     * @var list<string>
     */
    public const CHAMPS_DU_FORMAT = [
        'format', 'max_equipes', 'equipes_par_poule', 'qualifies_par_poule',
        'choix_repechage', 'systeme_croisement', 'tableau_final', 'etapes', 'petite_finale', 'regle_impair',
    ];

    /**
     * Règlement publié avant le premier match : modifiable jusqu'au démarrage du tournoi.
     *
     * @var list<string>
     */
    public const CHAMPS_DU_REGLEMENT = [
        'regle_nul', 'criteres', 'bareme_fair_play', 'jaunes_avant_suspension', 'regles_phases', 'regles_elimination',
    ];

    protected $table = 'tournois';

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'brouillon',
    ];

    /**
     * Les adresses du back-office utilisent l'identifiant ULID, pas l'identifiant séquentiel.
     */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutTournoi::class,
            'est_archive' => 'boolean',
            'format' => FormatTournoi::class,
            'choix_repechage' => ChoixRepechage::class,
            'systeme_croisement' => SystemeCroisement::class,
            'date_debut' => 'date',
            'date_fin' => 'date',
            'date_debut_initiale' => 'date',
            'date_fin_initiale' => 'date',
            'date_changee_at' => 'datetime',
            'petite_finale' => 'boolean',
            'tableau_final' => 'array',
            'etapes' => 'array',
            'criteres' => 'array',
            'bareme_fair_play' => 'array',
            'jaunes_avant_suspension' => 'integer',
            'regles_phases' => 'array',
            'tirage_at' => 'datetime',
            'tirage_rappel_auto' => 'boolean',
            'tirage_rappel_envoye_at' => 'datetime',
            'tirage_poules' => 'array',
            'ordre_tirage' => 'array',
            'qualification' => 'array',
            'est_epingle' => 'boolean',
            'mis_en_avant' => 'boolean',
            'ouvert_at' => 'datetime',
        ];
    }

    /**
     * La couleur du tournoi est tirée de son logo, sauf si l'organisateur en choisit une.
     */
    private function suivreLaCouleurDuLogo(): void
    {
        $couleurChoisie = $this->isDirty('couleur') && filled($this->couleur);

        if (! $couleurChoisie && $this->isDirty(['logo', 'couleur'])) {
            $this->couleur = $this->logo ? Marque::couleurDominante(Storage::disk('public')->path($this->logo)) : null;
        }
    }

    protected static function booted(): void
    {
        static::saving(function (Tournoi $tournoi): void {
            $tournoi->empecherLaModificationDuFormatFige();
            $tournoi->attribuerUnSlugUnique();
            $tournoi->garderLesDatesDOrigine();
            $tournoi->suivreLaCouleurDuLogo();
        });

        static::saved(function (Tournoi $tournoi): void {
            AlertesPush::tournoi($tournoi);

            if ($tournoi->wasChanged('statut')) {
                ListeAttente::avancer($tournoi);
            }

            if ($tournoi->mis_en_avant && $tournoi->wasChanged('mis_en_avant')) {
                static::query()
                    ->where('organisation_id', $tournoi->organisation_id)
                    ->whereKeyNot($tournoi->getKey())
                    ->where('mis_en_avant', true)
                    ->update(['mis_en_avant' => false]);
            }
        });
    }

    /**
     * Pages publiques : ni les brouillons ni les tournois annulés.
     *
     * @param  Builder<Tournoi>  $query
     */
    public function scopePublics(Builder $query): void
    {
        $query->whereNotIn('statut', [StatutTournoi::Brouillon->value, StatutTournoi::Annule->value]);
    }

    /**
     * Thème graphique de l'édition (cadres, symbole entre les équipes, décors).
     *
     * @return BelongsTo<ThemeTournoi, $this>
     */
    public function theme(): BelongsTo
    {
        return $this->belongsTo(ThemeTournoi::class, 'theme_tournoi_id');
    }

    /**
     * @return HasMany<Equipe, $this>
     */
    public function equipes(): HasMany
    {
        return $this->hasMany(Equipe::class);
    }

    /**
     * Palmarès de l'édition.
     *
     * @return HasMany<Distinction, $this>
     */
    public function distinctions(): HasMany
    {
        return $this->hasMany(Distinction::class);
    }

    /**
     * @return HasMany<Poule, $this>
     */
    public function poules(): HasMany
    {
        return $this->hasMany(Poule::class)->orderBy('ordre');
    }

    /**
     * @return HasMany<Rencontre, $this>
     */
    public function rencontres(): HasMany
    {
        return $this->hasMany(Rencontre::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function champion(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'champion_id');
    }

    /**
     * Le tirage des poules est fait dès qu'une équipe est placée dans une poule.
     */
    public function tirageFait(): bool
    {
        return $this->equipes()->whereNotNull('poule_id')->exists();
    }

    /**
     * Tirage annoncé, pas encore fait (encore 3 h après l'heure prévue, en cas de retard).
     */
    public function tirageAVenir(): bool
    {
        return $this->tirage_at !== null && $this->tirage_at->greaterThan(now()->subHours(3)) && ! $this->tirageFait();
    }

    /**
     * « Aujourd'hui », « Demain » ou « Dans 3 jours ».
     */
    public function compteTirage(): ?string
    {
        if (! $this->tirage_at) {
            return null;
        }

        $jours = (int) now()->startOfDay()->diffInDays($this->tirage_at->copy()->startOfDay(), false);

        return match (true) {
            $jours <= 0 => 'Aujourd’hui',
            $jours === 1 => 'Demain',
            default => 'Dans '.$jours.' jours',
        };
    }

    /**
     * Places encore libres : les équipes en attente de validation comptent, comme les inscrites.
     */
    public function placesRestantes(): int
    {
        $occupees = $this->equipes()
            ->whereIn('statut', [StatutEquipe::EnAttente, StatutEquipe::Inscrite])
            ->count();

        return max(0, (int) $this->max_equipes - $occupees);
    }

    /**
     * Les frais d'inscription se paient en ligne ; sinon l'organisation les encaisse et valide elle-même.
     */
    public function fraisEnLigne(): bool
    {
        return $this->montant_inscription >= config('paiements.minimum') && $this->organisation->aLaFonction(Fonction::PaiementEnLigne) && Paiements::estOuvert();
    }

    /**
     * Inscription d'une équipe par son président ; l'organisation la valide ensuite. Tournoi complet : elle entre en
     * liste d'attente. Un compte sans rôle devient président d'équipe avec cette inscription : une seule validation.
     *
     * @param  array{nom: string, ville?: ?string, telephone: string}  $donnees
     *
     * @throws RegleTournoiEnfreinte
     */
    public function inscrireUneEquipe(User $president, array $donnees): Equipe
    {
        if ($this->statut !== StatutTournoi::Ouvert) {
            throw new RegleTournoiEnfreinte('Les inscriptions ne sont pas ouvertes pour ce tournoi.');
        }

        if (! $this->organisation->aLaFonction(Fonction::InscriptionEquipes)) {
            throw new RegleTournoiEnfreinte('Cette organisation ne prend pas d’inscriptions en ligne pour le moment.');
        }

        if (! DemandePresidence::peutInscrire($president, $this->organisation)) {
            throw new RegleTournoiEnfreinte($this->organisation->roleDe($president) === null
                ? 'L’organisation a refusé votre demande : faites-en une nouvelle depuis votre espace.'
                : 'Vous faites partie de l’équipe d’organisation : inscrivez vos équipes depuis l’espace organisateur.');
        }

        if ($this->equipes()->where('president_id', $president->getKey())->exists()) {
            throw new RegleTournoiEnfreinte('Vous avez déjà inscrit une équipe à ce tournoi.');
        }

        $equipe = new Equipe([
            'nom' => trim($donnees['nom']),
            'ville' => filled($donnees['ville'] ?? null) ? trim($donnees['ville']) : null,
            'telephone' => trim($donnees['telephone']),
            'logo' => $donnees['logo'] ?? null,
        ]);
        $equipe->tournoi()->associate($this);
        $equipe->president()->associate($president);

        try {
            DB::transaction(function () use ($equipe, $president): void {
                static::query()->whereKey($this->id)->lockForUpdate()->first();   // deux présidents, une dernière place
                $equipe->statut = $this->placesRestantes() > 0 ? StatutEquipe::EnAttente : StatutEquipe::ListeAttente;
                $equipe->save();
                DemandePresidence::reconnaitre($president, $this->organisation);
            });
        } catch (UniqueConstraintViolationException) {
            throw new RegleTournoiEnfreinte('Une équipe porte déjà ce nom dans ce tournoi, ou votre inscription a déjà été envoyée.');
        }

        SuiviInscriptions::nouvelleEquipe($equipe);

        return $equipe;
    }

    /**
     * Message WhatsApp prêt à envoyer : le nom du tournoi, l'appel aux équipes si les inscriptions sont ouvertes, le lien.
     */
    public function lienWhatsapp(): string
    {
        $texte = $this->nom.($this->statut === StatutTournoi::Ouvert ? ' : les inscriptions sont ouvertes, inscrivez votre équipe !' : '')
            ."\n".route('organisation.tournoi', ['organisation' => $this->organisation->slug, 'tournoi' => $this->slug]);

        return 'https://wa.me/?text='.rawurlencode(Filigrane::message($texte, $this->organisation));
    }

    public function formatDuTableau(): FormatDuTableau
    {
        return FormatDuTableau::calculer(
            $this->format ?? FormatTournoi::PoulesEtPhaseFinale,
            $this->max_equipes,
            $this->equipes_par_poule,
            $this->qualifies_par_poule,
            $this->choix_repechage,
        );
    }

    /**
     * Report ou avance des dates, tel qu'affiché sur le site (hors tournoi terminé).
     *
     * @return array{texte: string, motif: ?string}|null
     */
    public function changementDate(): ?array
    {
        if ($this->date_debut_initiale === null || $this->date_debut === null || $this->statut === StatutTournoi::Termine
            || $this->date_debut->isSameDay($this->date_debut_initiale)) {
            return null;
        }

        $sens = $this->date_debut->greaterThan($this->date_debut_initiale) ? 'Reporté' : 'Avancé';

        return [
            'texte' => $sens.' au '.$this->date_debut->translatedFormat('j F Y').' (prévu le '.$this->date_debut_initiale->translatedFormat('j F Y').')'
                .(filled($this->motif_report) ? ' : '.$this->motif_report : ''),
            'motif' => $this->motif_report,
        ];
    }

    /**
     * Ce qui empêche d'ouvrir les inscriptions ; liste vide si tout est prêt.
     *
     * @return list<string>
     */
    public function manquesPourOuvrir(): array
    {
        $format = $this->formatDuTableau();
        $manques = $format->erreurs;

        if ($this->date_debut === null) {
            $manques[] = 'Indiquez la date de début.';
        }

        if ($format->estValide() && $this->format?->aDesPoules()) {
            if ($this->systeme_croisement === null) {
                $manques[] = 'Choisissez le système de croisement après les poules.';
            }

            if ($format->demandeUnRepechage() && $this->choix_repechage === null) {
                $manques[] = 'Choisissez comment repêcher les équipes qui complètent le tableau.';
            }

            if ($this->systeme_croisement === SystemeCroisement::Personnalise) {
                array_push($manques, ...TableauPersonnalise::erreurs(
                    TableauPersonnalise::config($this->tableau_final),
                    TableauPersonnalise::codesPossibles($this),
                ));
            }
        }

        if ($format->estValide() && $this->format?->estParEtapes()) {
            $validation = Etapes::valider((array) ($this->etapes ?? []), (int) $this->max_equipes, (bool) $this->petite_finale);

            if (! $validation['ok']) {
                $manques[] = 'Configuration incohérente pour '.(int) $this->max_equipes.' équipes : '.implode(' ', $validation['erreurs']);
            }
        }

        return $manques;
    }

    /**
     * Fait avancer le tournoi dans son cycle de vie.
     *
     * @throws RegleTournoiEnfreinte
     */
    public function changerStatut(StatutTournoi $nouveau): void
    {
        if (! $this->statut->peutPasserA($nouveau)) {
            throw new RegleTournoiEnfreinte(sprintf(
                'Un tournoi « %s » ne peut pas passer à « %s ».',
                $this->statut->getLabel(),
                $nouveau->getLabel(),
            ));
        }

        $quitteLeBrouillon = $this->statut === StatutTournoi::Brouillon && $nouveau !== StatutTournoi::Annule;

        if ($quitteLeBrouillon) {
            $manques = $this->manquesPourOuvrir();

            if ($manques !== []) {
                throw new RegleTournoiEnfreinte('Le tournoi n\'est pas prêt : son format doit être complet avant de le lancer.', $manques);
            }

            if ($this->format?->aDesPoules() && ! $this->formatDuTableau()->demandeUnRepechage()) {
                $this->choix_repechage = null;
            }

            $this->ouvert_at = now();
            $this->verifierLaLimiteDuForfait();
        }

        $this->statut = $nouveau;
        $this->save();
        JournalAction::noter((int) $this->organisation_id, 'tournoi', $this->nom.' : '.mb_strtolower($nouveau->getLabel()));

        if ($quitteLeBrouillon) {
            Avantages::recompenserLeParrainage($this->organisation, 'tournoi');
        }
    }

    /**
     * Forfait : nombre de tournois actifs (inscriptions ouvertes ou en cours) à la fois.
     *
     * @throws RegleTournoiEnfreinte
     */
    private function verifierLaLimiteDuForfait(): void
    {
        $limite = $this->organisation?->forfait?->max_tournois_actifs;

        if ($limite === null) {
            return;
        }

        $actifs = static::query()->where('organisation_id', $this->organisation_id)->whereKeyNot($this->getKey())
            ->whereIn('statut', [StatutTournoi::Ouvert->value, StatutTournoi::EnCours->value])->count();

        if ($actifs >= $limite) {
            throw new RegleTournoiEnfreinte(sprintf(
                'Votre forfait %s permet %d tournoi%s actif%s à la fois. Terminez un tournoi ou changez de forfait.',
                $this->organisation->forfait->nom, $limite, $limite > 1 ? 's' : '', $limite > 1 ? 's' : '',
            ));
        }
    }

    private function empecherLaModificationDuFormatFige(): void
    {
        if (! $this->exists) {
            return;
        }

        $statutInitial = StatutTournoi::from($this->getRawOriginal('statut'));

        if (! $statutInitial->formatModifiable() && $this->isDirty(self::CHAMPS_DU_FORMAT)) {
            throw new RegleTournoiEnfreinte('Le format du tournoi est figé depuis l\'ouverture des inscriptions.');
        }

        if (! $statutInitial->reglementModifiable() && $this->isDirty(self::CHAMPS_DU_REGLEMENT)) {
            throw new RegleTournoiEnfreinte('Le règlement de la compétition est figé depuis le démarrage du tournoi.');
        }
    }

    /**
     * Au premier changement de la date de début, les dates d'origine sont gardées pour afficher « Reporté » ou
     * « Avancé ». Revenir au jour d'origine efface tout, motif compris.
     */
    private function garderLesDatesDOrigine(): void
    {
        if (! $this->exists || ! $this->isDirty('date_debut')) {
            return;
        }

        $origine = $this->date_debut_initiale ?? ($this->getRawOriginal('date_debut') !== null ? Carbon::parse($this->getRawOriginal('date_debut')) : null);

        if ($origine === null) {
            return;
        }

        if ($this->date_debut !== null && $this->date_debut->isSameDay($origine)) {
            $this->date_debut_initiale = $this->date_fin_initiale = $this->date_changee_at = null;
            $this->motif_report = null;

            return;
        }

        if ($this->date_debut_initiale === null) {
            $this->date_debut_initiale = $origine;
            $this->date_fin_initiale = $this->getRawOriginal('date_fin');
        }

        $this->date_changee_at = now();
    }

    private function attribuerUnSlugUnique(): void
    {
        if (filled($this->slug) && ! $this->isDirty(['slug', 'nom'])) {
            return;
        }

        $base = Str::slug($this->slug ?: $this->nom) ?: 'tournoi';
        $slug = $base;
        $suffixe = 2;

        while (static::query()
            ->where('organisation_id', $this->organisation_id)
            ->where('slug', $slug)
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()))
            ->exists()) {
            $slug = $base.'-'.$suffixe++;
        }

        $this->slug = $slug;
    }
}
