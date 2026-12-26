<?php

namespace App\Filament\Organisateur\Resources\Tournois\Schemas;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\SystemeCroisement;
use App\Filament\Support\ChampImage;
use App\Models\ThemeTournoi;
use App\Models\Tournoi;
use App\Support\Paiements\Paiements;
use App\Support\Tournois\Criteres;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\FormatDuTableau;
use App\Support\Tournois\ParcoursPrevu;
use App\Support\Tournois\Regles;
use App\Support\Tournois\SchemaTournoi;
use App\Support\Tournois\TableauPersonnalise;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Fiche d'un tournoi : tout le paramétrage repris de Mondialito Sports
 * (docs/REFERENCE_PARAMETRAGE_TOURNOI.md, § 2), libellés et aides compris.
 */
final class TournoiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Grid::make(1)->columnSpan(['lg' => 2])->schema([
                self::presentation(),
                self::formatSportif(),
                self::reglement(),
                self::tirage(),
                self::inscriptions(),
            ]),
            Grid::make(1)->columnSpan(['lg' => 1])->schema([
                self::miseEnAvant(),
            ]),
        ]);
    }

    private static function presentation(): Section
    {
        return Section::make('Présentation')->schema([
            TextInput::make('nom')->label('Nom du tournoi')->required()->maxLength(255)
                ->placeholder('Ex. : Coupe de la ville 2027'),
            Textarea::make('description')->label('Description')->rows(3)->maxLength(300)
                ->helperText('Deux ou trois phrases : affichées sur la page du tournoi et partagées sur les réseaux.'),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('lieu')->label('Lieu')->maxLength(120),
                TextInput::make('parrain')->label('Parrain (facultatif)')->maxLength(120),
                DatePicker::make('date_debut')->label('Début')->native(false)->displayFormat('d/m/Y'),
                DatePicker::make('date_fin')->label('Fin')->native(false)->displayFormat('d/m/Y')
                    ->afterOrEqual('date_debut')
                    ->validationMessages(['after_or_equal' => 'La date de fin doit suivre la date de début.']),
                TextInput::make('numero_edition')->label('Édition n°')->integer()->minValue(1)->maxValue(999),
                TextInput::make('motif_report')->label('Motif du changement de dates (facultatif)')->maxLength(255)
                    ->placeholder('Ex. : report à la demande de la mairie')
                    ->helperText(fn (?Tournoi $record): string => $record?->changementDate() !== null
                        ? 'Affiché sur le site : « '.$record->changementDate()['texte'].' ».'
                        : 'Si vous changez la date de début, le site affiche « Reporté » ou « Avancé » avec ce motif.')
                    ->visible(fn (?Tournoi $record): bool => $record !== null),
            ]),
        ]);
    }

    private static function formatSportif(): Section
    {
        $estFige = fn (?Tournoi $record): bool => $record !== null && ! $record->statut->formatModifiable();

        return Section::make('Format sportif')
            ->description(fn (?Tournoi $record): string => $estFige($record)
                ? 'Figé depuis l’ouverture des inscriptions.'
                : 'Poules puis tableau final, ou élimination directe dès le premier tour. À fixer avant l’ouverture des inscriptions : il ne pourra plus changer ensuite.')
            ->disabled($estFige)
            ->schema([
                Radio::make('format')->label('Format de la compétition')
                    ->options(FormatTournoi::class)
                    ->default(FormatTournoi::PoulesEtPhaseFinale)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                        $etapesVides = collect((array) ($get('etapes') ?? []))->every(fn (mixed $etape): bool => blank($etape['nom'] ?? null));

                        if (self::enumDe($state, FormatTournoi::class) === FormatTournoi::Challenge && $etapesVides) {
                            $set('etapes', Etapes::challenge24());
                            $set('max_equipes', 24);
                        }
                    }),

                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('max_equipes')->label('Équipes au maximum')
                        ->integer()->required()->minValue(2)
                        ->maxValue(fn (Get $get): int => self::format($get)->maxEquipes())
                        ->default(16)
                        ->live(onBlur: true),
                    TextInput::make('equipes_par_poule')->label('Équipes par poule')
                        ->integer()->minValue(2)->maxValue(16)->default(4)
                        ->required(fn (Get $get): bool => self::format($get)->aDesPoules())
                        ->visible(fn (Get $get): bool => self::format($get)->aDesPoules())
                        ->live(onBlur: true),
                    TextInput::make('qualifies_par_poule')->label('Qualifiés par poule')
                        ->integer()->minValue(1)->maxValue(FormatDuTableau::MAX_QUALIFIES_PAR_POULE)->default(2)
                        ->required(fn (Get $get): bool => self::format($get)->aDesPoules())
                        ->visible(fn (Get $get): bool => self::format($get)->aDesPoules())
                        ->live(onBlur: true),
                ]),

                // Poules puis phase finale
                Select::make('choix_repechage')->label('Places libres du tableau final : comment les attribuer')
                    ->options(ChoixRepechage::class)->native(false)->live()
                    ->default(ChoixRepechage::MeilleursSuivants)
                    ->helperText(fn (Get $get): ?string => self::enumDe($get('choix_repechage'), ChoixRepechage::class)?->explication())
                    ->visible(fn (Get $get): bool => self::calculer($get)->demandeUnRepechage()),
                Select::make('systeme_croisement')->label('Affrontements après les poules (premier tour du tableau final)')
                    ->options(SystemeCroisement::class)->native(false)->live()
                    ->default(SystemeCroisement::Rotation)
                    ->helperText(fn (Get $get): ?string => self::enumDe($get('systeme_croisement'), SystemeCroisement::class)?->explication())
                    ->visible(fn (Get $get): bool => self::format($get)->aDesPoules()),
                ...self::tableauDefini(),
                Text::make(fn (Get $get): HtmlString => self::apercuPoules($get))
                    ->visible(fn (Get $get): bool => self::format($get)->aDesPoules()),

                // Élimination directe classique
                Text::make(function (Get $get): string {
                    $plan = ParcoursPrevu::elimination(max(2, (int) $get('max_equipes')));

                    return "Aperçu : tableau de {$plan['taille']} places, premier tour : {$plan['premier_tour']}, {$plan['matchs']} matchs au total."
                        .($plan['exemptions'] ? " S’il y a {$plan['equipes']} équipes, {$plan['exemptions']} tête(s) de série passent directement au 2e tour." : '');
                })->color('gray')
                    ->visible(fn (Get $get): bool => self::format($get) === FormatTournoi::EliminationDirecte),

                // Tour par tour
                Select::make('regle_impair')->label('Nombre impair d’équipes à un tour')
                    ->options(Regles::IMPAIRS)->native(false)->default('exemption_tirage')->live()
                    ->helperText('Exemple : 3 équipes restantes. Jamais d’équipe inventée ni de match impossible.')
                    ->visible(fn (Get $get): bool => self::format($get) === FormatTournoi::TourParTour),

                // Challenge et personnalisé
                self::etapes(),
                Toggle::make('petite_finale')->label('Match pour la 3e place (entre les perdants des demi-finales)')->live()
                    ->visible(fn (Get $get): bool => self::format($get)->estParTours()),
                Text::make(fn (Get $get): HtmlString => self::parcours($get))
                    ->visible(fn (Get $get): bool => self::format($get)->estParTours()),
            ]);
    }

    /**
     * Tableau final défini par l'organisation (système de croisement « personnalisé »).
     *
     * @return list<mixed>
     */
    private static function tableauDefini(): array
    {
        $visible = fn (Get $get): bool => self::format($get)->aDesPoules()
            && self::enumDe($get('systeme_croisement'), SystemeCroisement::class) === SystemeCroisement::Personnalise;

        return [
            TextInput::make('tableau_final.premier')->label('Premier tour du tableau final (duels)')
                ->placeholder('1A-2B, 1B-2A, 1C-2D, 1D-2C')
                ->helperText('Dans l’ordre des matchs : le 1er duel est QF1, le 2e QF2… « 1A » = 1er de la poule A, « 2B » = 2e de la poule B, « R1 » = 1er repêché.')
                ->visible($visible)
                ->live(onBlur: true)
                ->hintAction(Action::make('modelesTableau')->label('Charger un modèle')->icon(Heroicon::OutlinedSparkles)
                    ->schema([
                        Select::make('modele')->label('Modèle')->required()
                            ->options(array_map(fn (array $modele): string => $modele['libelle'], TableauPersonnalise::modeles())),
                    ])
                    ->action(function (array $data, Set $set): void {
                        $modele = TableauPersonnalise::modeles()[$data['modele']]['modele'];
                        $set('tableau_final.premier', $modele['premier']);
                        $set('tableau_final.suivants', array_map(fn (string $paires): array => ['paires' => $paires], $modele['suivants']));
                    }))
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if (self::enumDe($get('systeme_croisement'), SystemeCroisement::class) !== SystemeCroisement::Personnalise) {
                        return;
                    }

                    foreach (TableauPersonnalise::erreurs(['premier' => (string) $value, 'suivants' => (array) $get('tableau_final.suivants')]) as $erreur) {
                        $fail($erreur);
                    }
                }]),
            Repeater::make('tableau_final.suivants')->label('Tours suivants (vainqueurs)')
                ->schema([TextInput::make('paires')->hiddenLabel()->placeholder('1-3, 2-4')->required()])
                ->addActionLabel('Ajouter un tour')->reorderable(false)->defaultItems(0)->live()
                ->helperText('« 1-3, 2-4 » : vainqueur du match 1 contre vainqueur du match 3, vainqueur du 2 contre vainqueur du 4. Dernier tour : « 1-2 » (finale).')
                ->visible($visible),
            Text::make(function (Get $get): HtmlString {
                $config = ['premier' => (string) $get('tableau_final.premier'), 'suivants' => (array) $get('tableau_final.suivants')];
                $erreurs = TableauPersonnalise::erreurs($config);

                if ($erreurs !== []) {
                    return new HtmlString('<span class="text-danger-600 font-semibold">À corriger : '.e(implode(' ', $erreurs)).'</span>');
                }

                $lignes = collect(SchemaTournoi::toursPersonnalises($config))->map(fn (array $tour): string => '<strong>'.e($tour['nom']).'</strong> : '
                    .collect($tour['matchs'])->map(fn (array $match): string => e($match['libelle'].' '.$match['a'].' – '.$match['b']))->implode(' · '));

                return new HtmlString('<span class="text-success-600 font-semibold">Tableau valable.</span><br>'.$lignes->implode('<br>'));
            })->visible($visible),
        ];
    }

    private static function etapes(): Repeater
    {
        return Repeater::make('etapes')->label('Étapes de la compétition, dans l’ordre')
            ->visible(fn (Get $get): bool => self::format($get)->estParEtapes())
            ->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('nom')->label('Nom')->required()->maxLength(60),
                    Select::make('type')->label('Type de phase')->options(Etapes::TYPES)->default('auto')->native(false),
                    Select::make('appariement')->label('Confrontations')->options(Etapes::APPARIEMENTS)->default('tirage')->required()->native(false)->live(),
                ]),
                CheckboxList::make('entrantes')->label('Équipes qui jouent cette étape')->options(Etapes::ENTRANTES)->columns(2)->required(),
                TextInput::make('paires')->label('Paires du tableau fixe')->placeholder('1-4, 2-3')
                    ->helperText('« 1-4 » = vainqueur du match 1 contre vainqueur du match 4 de l’étape précédente.')
                    ->visible(fn (Get $get): bool => $get('appariement') === 'tableau'),
                Toggle::make('qualification_directe')->label('Après cette étape, les meilleurs vainqueurs sont qualifiés directement (protégés)')->live(),
                Grid::make(['default' => 1, 'sm' => 3])->visible(fn (Get $get): bool => (bool) $get('qualification_directe'))->schema([
                    TextInput::make('nombre_directes')->label('Combien')->integer()->minValue(1)->maxValue(32)->default(4),
                    Select::make('performances')->label('Performances prises en compte')->options(Etapes::PERFORMANCES)->default('etape')->native(false),
                    Select::make('dernier_recours')->label('Si égalité parfaite')->options(Etapes::DERNIERS_RECOURS)->default('tirage_au_sort')->native(false),
                ]),
                Select::make('criteres_directes')->label('Critères de sélection, dans l’ordre choisi')->multiple()->options(Criteres::options())
                    ->visible(fn (Get $get): bool => (bool) $get('qualification_directe')),
            ])
            ->defaultItems(0)->reorderable()->collapsible()->addActionLabel('Ajouter une étape')->maxItems(Etapes::MAX_ETAPES)->live()
            ->itemLabel(fn (array $state): ?string => $state['nom'] ?? null)
            ->hintAction(Action::make('modeleChallenge')->label('Charger le modèle Challenge (24 équipes)')->icon(Heroicon::OutlinedSparkles)
                ->requiresConfirmation()
                ->modalDescription('Remplace les étapes par le modèle Challenge prévu pour 24 équipes : 1er tour, 4 qualifiées directement, barrages, quarts protégés, demi-finales 1-4 et 2-3, finale.')
                ->action(fn (Set $set) => $set('etapes', Etapes::challenge24())))
            ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                $equipes = (int) $get('max_equipes');
                $validation = Etapes::valider((array) $value, $equipes, (bool) $get('petite_finale'));

                if (! $validation['ok']) {
                    $fail('Configuration incohérente pour '.$equipes.' équipes : '.implode(' ', $validation['erreurs']));
                }
            }]);
    }

    private static function reglement(): Section
    {
        $estFige = fn (?Tournoi $record): bool => $record !== null && ! $record->statut->reglementModifiable();

        return Section::make('Règlement de la compétition')->icon(Heroicon::OutlinedScale)->collapsible()
            ->description('Départage des égalités, matchs nuls, nombre impair d’équipes. Ces règles sont publiées sur la page « Comment se joue le tournoi » avant le premier match.')
            ->disabled($estFige)
            ->schema([
                Select::make('regle_nul')->label('Match nul en élimination directe')
                    ->options(Regles::NULS)->native(false)->default('tirs_au_but')
                    ->helperText('Les critères (attaque, défense, fair-play…) ne décident d’un match que si vous choisissez la 3e option.'),
                Repeater::make('criteres')->label('Critères de départage (règle générale), dans l’ordre')
                    ->simple(Select::make('critere')->options(Criteres::options())->required()->distinct()->native(false))
                    ->default(Criteres::DEFAUT)->reorderable()->addActionLabel('Ajouter un critère')->maxItems(count(Criteres::LISTE))
                    ->helperText('Si deux équipes sont à égalité sur le 1er critère, le 2e est examiné, et ainsi de suite. En poule, les points passent toujours d’abord. Terminez par « Tirage au sort » pour qu’il n’y ait jamais d’égalité parfaite.'),
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('bareme_fair_play.jaune')->label('Fair-play : carton jaune')->integer()->minValue(0)->maxValue(20)->default(Criteres::BAREME_DEFAUT['jaune'])->suffix('pt'),
                    TextInput::make('bareme_fair_play.jaune_rouge')->label('2e jaune (exclusion)')->integer()->minValue(0)->maxValue(20)->default(Criteres::BAREME_DEFAUT['jaune_rouge'])->suffix('pts'),
                    TextInput::make('bareme_fair_play.rouge')->label('Carton rouge direct')->integer()->minValue(0)->maxValue(20)->default(Criteres::BAREME_DEFAUT['rouge'])->suffix('pts'),
                ]),
                Select::make('jaunes_avant_suspension')->label('Suspension au cumul de cartons jaunes')
                    ->options([2 => 'Après 2 jaunes', 3 => 'Après 3 jaunes', 4 => 'Après 4 jaunes', 5 => 'Après 5 jaunes'])
                    ->placeholder('Jamais (seule l’exclusion suspend)')->native(false)
                    ->helperText('Un joueur exclu manque toujours le match suivant de son équipe. Ici, vous pouvez aussi suspendre un match le joueur qui cumule ce nombre de jaunes (puis le double, etc.).'),
                Repeater::make('regles_phases')->label('Règles particulières par phase (facultatif)')
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 2])->schema([
                            Select::make('phase')->label('Phase')->required()->native(false)->options(Regles::PHASES),
                            Select::make('mode')->label('Cette phase')->options(Regles::MODES)->default('propres')->required()->native(false)->live(),
                        ]),
                        Select::make('criteres')->label('Ses critères, dans l’ordre choisi')->multiple()->options(Criteres::options())
                            ->visible(fn (Get $get): bool => $get('mode') !== 'herite'),
                    ])
                    ->addActionLabel('Ajouter une règle de phase')->collapsible()->defaultItems(0)->maxItems(12)
                    ->itemLabel(fn (array $state): ?string => filled($state['phase'] ?? null)
                        ? (Regles::PHASES[$state['phase']] ?? $state['phase']).' · '.(Regles::MODES[$state['mode'] ?? 'herite'] ?? '')
                        : null)
                    ->helperText('Exemple : 1er tour → meilleure attaque ; 2e tour → fair-play. Ces critères servent à classer les équipes de la phase (exemption, repêchage, égalités) et remplacent ou complètent la règle générale.'),
                Textarea::make('regles_elimination')->label('Règles affichées sur le site avant le début')->rows(5)->maxLength(3000)
                    ->placeholder(fn (Get $get): string => ParcoursPrevu::reglesStandard(self::tournoiDuFormulaire($get)))
                    ->helperText('Laissez vide pour afficher les règles standard ci-dessus.')
                    ->visible(fn (Get $get): bool => ! self::format($get)->aDesPoules()),
            ]);
    }

    private static function tirage(): Section
    {
        return Section::make('Tirage au sort')->icon(Heroicon::OutlinedSparkles)->collapsible()
            ->description('Étape phare du tournoi : tant qu’il n’a pas eu lieu, sa date est rappelée en haut des pages du tournoi.')
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    DateTimePicker::make('tirage_at')->label('Date et heure du tirage')->native(false)->seconds(false)->displayFormat('d/m/Y H:i'),
                    TextInput::make('tirage_lieu')->label('Lieu')->maxLength(150)->placeholder('Ex. : Salle de la mairie'),
                    TextInput::make('tirage_infos')->label('Message aux équipes (facultatif)')->maxLength(300)->columnSpanFull()
                        ->placeholder('Ex. : Présence obligatoire d’un représentant par équipe.'),
                    Toggle::make('tirage_rappel_auto')->label('Rappel automatique par e-mail la veille (J-1) aux présidents')->default(true)->columnSpanFull()
                        ->helperText('Parti automatiquement 24 h avant le tirage.'),
                ]),
            ]);
    }

    private static function inscriptions(): Section
    {
        return Section::make('Inscriptions')->schema([
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('montant_inscription')->label('Frais d’inscription')->integer()->minValue(0)->default(0)->suffix('F CFA')
                    ->rule(fn (): Closure => Paiements::reglePrix())
                    ->helperText('Payés au moment de l’inscription en ligne. 0 = gratuit.'),
                TextInput::make('licences_gratuites')->label('Licences offertes par équipe')->integer()->minValue(0)->maxValue(500)->default(10)
                    ->helperText('Données gratuitement à chaque équipe inscrite.'),
                TextInput::make('prix_licence')->label('Prix d’une licence supplémentaire')->integer()->minValue(0)->maxValue(100000)->default(0)->suffix('F CFA')
                    ->rule(fn (): Closure => Paiements::reglePrix())
                    ->helperText('Au-delà des licences offertes, le président paie en ligne depuis l’effectif de son équipe. 0 = pas de vente.'),
                TextInput::make('licences_supplementaires_max')->label('Licences payantes au maximum par équipe')->integer()->minValue(0)->maxValue(500)->nullable()
                    ->helperText('Nombre de licences supplémentaires que chaque équipe peut acheter après les licences offertes. Vide = pas de plafond.'),
                TextInput::make('score_forfait')->label('Score d’un forfait')->integer()->minValue(1)->maxValue(20)->default(3)->required()->suffix('-0')
                    ->helperText('L’équipe qui déclare forfait perd sur ce score.'),
                TextInput::make('max_joueurs_equipe')->label('Joueurs au maximum par équipe')->integer()->minValue(1)->maxValue(500)->nullable()
                    ->helperText('Plafond de joueurs dans l’effectif (offerts et payants confondus). Vide = pas de plafond.'),
            ]),
        ]);
    }

    private static function miseEnAvant(): Section
    {
        return Section::make('Couleurs, images et mise en avant')
            ->description('Les pages, les affiches et les billets de ce tournoi prennent son logo et sa couleur, sans toucher à vos autres tournois.')
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    ChampImage::carre('logo', 'tournois')->label('Logo du tournoi'),
                    ColorPicker::make('couleur')->label('Couleur du tournoi')->regex('/^#[0-9A-Fa-f]{6}$/')
                        ->helperText('Laissez vide : elle sera tirée du logo du tournoi. Sans logo, c’est celle de votre organisation.'),
                    ChampImage::paysage('photo_couverture', 'tournois')->label('Photo de couverture'),
                ]),
                Select::make('theme_tournoi_id')->label('Thème graphique')->placeholder('Aucun')->native(false)
                    ->options(fn (): array => ThemeTournoi::query()->orderBy('nom')->pluck('nom', 'id')->all())
                    ->helperText('Cadres des écussons, symbole entre les équipes et décors : à créer dans « Thèmes des éditions ».'),
                Toggle::make('mis_en_avant')->label('Tournoi actif du site')
                    ->helperText('Prioritaire pour le bouton « Tournoi actif » quand plusieurs tournois sont en cours ou ouverts.'),
                Toggle::make('est_epingle')->label('Compétition épinglée')->live()
                    ->helperText('Toujours affichée en tête de votre site, sauf en brouillon.'),
                TextInput::make('ordre_epingle')->label('Ordre d’affichage')->integer()->minValue(0)->default(0)
                    ->visible(fn (Get $get): bool => (bool) $get('est_epingle')),
            ]);
    }

    private static function format(Get $get): FormatTournoi
    {
        return self::enumDe($get('format'), FormatTournoi::class) ?? FormatTournoi::PoulesEtPhaseFinale;
    }

    private static function calculer(Get $get): FormatDuTableau
    {
        return FormatDuTableau::calculer(
            self::format($get),
            filled($get('max_equipes')) ? (int) $get('max_equipes') : null,
            filled($get('equipes_par_poule')) ? (int) $get('equipes_par_poule') : null,
            filled($get('qualifies_par_poule')) ? (int) $get('qualifies_par_poule') : null,
            self::enumDe($get('choix_repechage'), ChoixRepechage::class),
        );
    }

    private static function apercuPoules(Get $get): HtmlString
    {
        $format = self::calculer($get);

        if (! $format->estValide()) {
            return new HtmlString('<span class="text-danger-600 font-semibold">'.e(implode(' ', $format->erreurs)).'</span>');
        }

        return new HtmlString('<strong>Aperçu : '.e($format->resume()).'</strong>');
    }

    /**
     * Parcours prévu (tour par tour) ou vérification des étapes (Challenge, personnalisé).
     */
    private static function parcours(Get $get): HtmlString
    {
        $equipes = (int) $get('max_equipes');
        $tournoi = self::tournoiDuFormulaire($get);

        if ($tournoi->format->estParEtapes()) {
            $validation = Etapes::valider((array) ($get('etapes') ?? []), $equipes, (bool) $get('petite_finale'));

            if (! $validation['ok']) {
                return new HtmlString('<span class="text-danger-600 font-semibold">À corriger pour '.$equipes.' équipes : '.e(implode(' ', $validation['erreurs'])).'</span>');
            }

            $texte = collect($validation['plan'])->map(fn (array $etape): string => $etape['nom'].' ('.$etape['equipes'].' équipes, '
                .$etape['matchs'].' match'.($etape['matchs'] > 1 ? 's' : '')
                .($etape['directes'] ? ', '.$etape['directes'].' qualifiées directement' : '').')')->implode(' → ');

            return new HtmlString('<span class="text-success-600 font-semibold">Vérifié pour '.$equipes.' équipes : '.e($texte).'.</span>');
        }

        $tours = ParcoursPrevu::pour($tournoi, max(2, $equipes));
        $texte = collect($tours)->map(fn (array $tour): string => $tour['nom'].' ('.$tour['matchs'].' match'.($tour['matchs'] > 1 ? 's' : '')
            .($tour['exemptes'] ? ', 1 exemptée' : '').($tour['repeches'] ? ', 1 repêchée' : '').')')->implode(' → ');

        return new HtmlString('<strong>Parcours prévu : '.e($texte).', '.array_sum(array_column($tours, 'matchs')).' matchs.</strong>');
    }

    /**
     * Tournoi non enregistré, rempli avec l'état du formulaire, pour les aperçus.
     */
    private static function tournoiDuFormulaire(Get $get): Tournoi
    {
        return new Tournoi([
            'format' => self::format($get),
            'max_equipes' => max(2, (int) $get('max_equipes')),
            'etapes' => array_values((array) ($get('etapes') ?? [])),
            'petite_finale' => (bool) $get('petite_finale'),
            'regle_impair' => $get('regle_impair') ?: 'exemption_tirage',
            'regle_nul' => $get('regle_nul') ?: 'tirs_au_but',
            'criteres' => array_values((array) ($get('criteres') ?? [])),
        ]);
    }

    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T|null
     */
    private static function enumDe(mixed $valeur, string $enum): ?BackedEnum
    {
        if ($valeur instanceof $enum) {
            return $valeur;
        }

        return filled($valeur) && (is_string($valeur) || is_int($valeur)) ? $enum::tryFrom($valeur) : null;
    }
}
