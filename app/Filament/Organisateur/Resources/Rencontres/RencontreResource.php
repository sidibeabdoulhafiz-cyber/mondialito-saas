<?php

namespace App\Filament\Organisateur\Resources\Rencontres;

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutRencontre;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Filament\Organisateur\Resources\Rencontres\Pages\VerifierLaFiche;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Arbitre;
use App\Models\Rencontre;
use App\Support\Filigrane;
use App\Support\Tournois\AnnonceChangement;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\Notifications;
use App\Support\Tournois\Programmation;
use App\Support\Tournois\Resultats;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Matchs et résultats : programmer, coup d'envoi, score, report, forfait.
 */
class RencontreResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Rencontre::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Matchs';

    protected static ?string $modelLabel = 'match';

    protected static ?string $pluralModelLabel = 'matchs';

    protected static ?string $slug = 'matchs';

    public static function getNavigationBadge(): ?string
    {
        $enCours = Rencontre::query()->where('statut', StatutRencontre::EnCours)->count();

        return $enCours > 0 ? (string) $enCours : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Matchs en cours';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'poule', 'equipeDomicile', 'equipeExterieur', 'arbitre']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("case statut when 'en_cours' then 0 when 'planifie' then 1 when 'reporte' then 2 else 3 end")
                ->orderBy('journee')
                ->orderBy('numero'))
            ->columns([
                TextColumn::make('numero')->label('N°')
                    ->description(fn (Rencontre $record): string => $record->libellePhase())
                    ->visibleFrom('md'),
                TextColumn::make('affiche')->label('Match')->weight('bold')
                    ->state(fn (Rencontre $record): string => $record->affiche())
                    ->description(fn (Rencontre $record): string => $record->texteForfait()
                        ?? collect([
                            $record->est_publie ? null : 'Brouillon',
                            ! $record->estDePoule() ? $record->libellePhase() : $record->numero,
                            $record->poule?->nom,
                            $record->journee ? 'J'.$record->journee : null,
                        ])->filter()->implode(' · '))
                    ->wrap(),
                TextColumn::make('score')->label('Score')->placeholder('-')
                    ->state(fn (Rencontre $record): ?string => $record->score())
                    ->weight('bold'),
                TextColumn::make('date_heure')->label('Date')->placeholder('À programmer')
                    ->dateTime('D d/m à H\hi')
                    ->description(fn (Rencontre $record): ?string => collect([$record->terrain ?? $record->motif_report,
                        $record->arbitre ? 'Arbitre : '.$record->arbitre->nomComplet() : null])->filter()->implode(' · ') ?: null)
                    ->visibleFrom('md'),
                TextColumn::make('statut')->label('Statut')->badge()->visibleFrom('sm'),
                TextColumn::make('tournoi.nom')->label('Tournoi')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tournoi')->label('Tournoi')->relationship('tournoi', 'nom'),
                SelectFilter::make('poule')->label('Poule')->relationship('poule', 'nom'),
                SelectFilter::make('statut')->label('Statut')->options(StatutRencontre::class),
            ])
            ->recordActions([
                static::actionScore(),
                ActionGroup::make([
                    static::action('feuille', 'Feuille de match', Heroicon::OutlinedClipboardDocumentList)
                        ->visible(fn (Rencontre $record): bool => $record->est_publie)
                        ->url(fn (Rencontre $record): string => FeuilleDuMatch::getUrl(['record' => $record])),
                    static::actionPartager(),
                    static::actionDesignerVainqueur(),
                    static::actionProgrammer(),
                    static::action('demarrer', 'Coup d’envoi', Heroicon::OutlinedPlay)
                        ->visible(fn (Rencontre $record): bool => static::peutJouer($record) && in_array($record->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true))
                        ->action(fn (Rencontre $record) => static::appliquer(fn () => Resultats::demarrer($record), 'Coup d’envoi : '.$record->affiche().'.')),
                    static::actionForfait(),
                    static::action('reporter', 'Reporter', Heroicon::OutlinedClock)
                        ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && in_array($record->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true))
                        ->schema([TextInput::make('motif')->label('Motif (affiché)')->maxLength(200)])
                        ->action(fn (Rencontre $record, array $data, $livewire) => static::appliquerEtAnnoncer($record, $livewire,
                            fn () => Resultats::reporter($record, $data['motif'] ?? null), 'Match reporté.')),
                    static::action('remettreAVenir', 'Remettre à venir (effacer le score)', Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && ($record->statut->aCommence() || $record->statut === StatutRencontre::Annule))
                        ->requiresConfirmation()
                        ->modalDescription('Le score et le forfait éventuel sont effacés ; le classement est mis à jour.')
                        ->action(fn (Rencontre $record) => static::appliquer(fn () => Resultats::remettreAVenir($record), 'Le match est de nouveau à venir.')),
                    static::action('annuler', 'Annuler le match', Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && $record->statut !== StatutRencontre::Annule && ! $record->exigeVainqueur())
                        ->requiresConfirmation()
                        ->modalDescription('Le match ne comptera pas au classement.')
                        ->action(fn (Rencontre $record) => static::appliquer(fn () => Resultats::annuler($record), 'Match annulé.')),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('programmerLaSelection')->label('Programmer la sélection')->icon(Heroicon::OutlinedCalendarDays)
                    ->schema(fn (): array => static::champsDeProgrammation())
                    ->modalDescription('Les matchs choisis qui sont à venir reçoivent une date, dans leur ordre, sur les jours, heures et terrains choisis.')
                    ->action(fn (Collection $records, array $data, BulkAction $action) => static::programmerEnMasse(
                        $records->filter(fn (Rencontre $rencontre): bool => static::peutGerer($rencontre)), $data, $action))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('prevenir')->label('Envoyer le programme aux présidents')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn (): bool => static::peutProgrammer() && (Filament::getTenant()?->aLaFonction(Fonction::Notifications) ?? false))
                    ->requiresConfirmation()
                    ->modalDescription('Chaque président des équipes concernées reçoit par e-mail les matchs cochés de son équipe (adversaire, date, heure, terrain).')
                    ->action(function (Collection $records): void {
                        $resultat = Notifications::matchs($records, 'Programme de vos matchs');
                        Notification::make()->{$resultat['echecs'] ? 'warning' : 'success'}()->title(Notifications::bilan($resultat))->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->poll('60s')
            ->emptyStateHeading('Aucun match')
            ->emptyStateDescription('Les matchs de poule se créent en une fois depuis « Poules et tirage » → « Générer les matchs ».');
    }

    public static function actionScore(): Action
    {
        return static::action('score', 'Score', Heroicon::OutlinedPencilSquare)
            ->button()
            ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && ! $record->forfait && $record->statut !== StatutRencontre::Annule && $record->est_publie)
            ->modalHeading(fn (Rencontre $record): string => $record->affiche())
            ->modalDescription(fn (Rencontre $record): ?string => collect([
                FeuilleDeMatch::aDesSaisies($record) ? 'Le score suit les buts de la feuille de match.' : null,
                $record->exigeVainqueur() ? $record->libellePhase().' : remplissez les tirs au but seulement en cas de nul.' : null,
            ])->filter()->implode(' ') ?: null)
            ->fillForm(fn (Rencontre $record): array => [
                'domicile' => $record->score_domicile ?? 0,
                'exterieur' => $record->score_exterieur ?? 0,
                'tab_domicile' => $record->tab_domicile,
                'tab_exterieur' => $record->tab_exterieur,
            ])
            ->schema(fn (Rencontre $record): array => [
                Grid::make(2)->schema([
                    TextInput::make('domicile')->label($record->equipeDomicile->nom)->integer()->required()->minValue(0)->maxValue(99),
                    TextInput::make('exterieur')->label($record->equipeExterieur->nom)->integer()->required()->minValue(0)->maxValue(99),
                ]),
                Grid::make(2)
                    ->visible($record->exigeVainqueur())
                    ->schema([
                        TextInput::make('tab_domicile')->label('Tirs au but : '.$record->equipeDomicile->nom)->integer()->minValue(0)->maxValue(30),
                        TextInput::make('tab_exterieur')->label('Tirs au but : '.$record->equipeExterieur->nom)->integer()->minValue(0)->maxValue(30),
                    ])
                    ->columnSpanFull(),
            ])
            ->modalSubmitActionLabel(fn (Rencontre $record): string => $record->statut === StatutRencontre::Termine ? 'Corriger le score' : 'Fin du match')
            ->extraModalFooterActions(fn (Rencontre $record, Action $action): array => $record->statut === StatutRencontre::Termine ? [] : [
                $action->makeModalSubmitAction('enDirect', arguments: ['enDirect' => true])->label('Score en direct')->color('gray'),
            ])
            ->action(function (Rencontre $record, array $data, array $arguments, Action $action): void {
                $terminer = ! ($arguments['enDirect'] ?? false);
                static::appliquer(
                    fn () => Resultats::enregistrerScore($record, (int) $data['domicile'], (int) $data['exterieur'], $terminer,
                        filled($data['tab_domicile'] ?? null) ? (int) $data['tab_domicile'] : null,
                        filled($data['tab_exterieur'] ?? null) ? (int) $data['tab_exterieur'] : null),
                    $record->affiche().' : '.$data['domicile'].' – '.$data['exterieur'].($terminer ? ' (fin du match)' : ' (en direct)'),
                    $action,
                );
            });
    }

    private static function actionDesignerVainqueur(): Action
    {
        return static::action('designerVainqueur', 'Désigner le vainqueur', Heroicon::OutlinedTrophy)
            ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && $record->exigeVainqueur() && $record->statut === StatutRencontre::Termine)
            ->modalDescription('Pour un match resté nul sans tirs au but, ou pour corriger : l’équipe désignée passe au tour suivant.')
            ->schema(fn (Rencontre $record): array => [
                Radio::make('equipe')->label('Équipe qualifiée')->required()
                    ->options([$record->equipe_domicile_id => $record->equipeDomicile->nom, $record->equipe_exterieur_id => $record->equipeExterieur->nom]),
            ])
            ->action(fn (Rencontre $record, array $data, Action $action) => static::appliquer(
                fn () => Resultats::designerVainqueur($record, (int) $data['equipe']),
                'Vainqueur désigné.',
                $action,
            ));
    }

    private static function actionProgrammer(): Action
    {
        return static::action('programmer', 'Programmer (date, terrain)', Heroicon::OutlinedCalendarDays)
            ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && ! $record->statut->aCommence() && $record->statut !== StatutRencontre::Annule)
            ->fillForm(fn (Rencontre $record): array => ['date_heure' => $record->date_heure, 'terrain' => $record->terrain, 'arbitre_id' => $record->arbitre_id])
            ->schema([
                DateTimePicker::make('date_heure')->label('Date et heure')->seconds(false)->required(),
                TextInput::make('terrain')->label('Terrain')->maxLength(120),
                Select::make('arbitre_id')->label('Arbitre')->searchable()->placeholder('Pas encore désigné')
                    ->options(fn (): array => Arbitre::query()->actifs()->orderBy('nom')->get()->mapWithKeys(fn (Arbitre $arbitre): array => [$arbitre->id => $arbitre->nomComplet()])->all()),
            ])
            ->action(fn (Rencontre $record, array $data, $livewire) => static::appliquerEtAnnoncer($record, $livewire,
                fn () => Resultats::programmer($record, $data['date_heure'], $data['terrain'] ?? null, filled($data['arbitre_id'] ?? null) ? (int) $data['arbitre_id'] : null),
                'Match programmé.',
            ));
    }

    private static function actionForfait(): Action
    {
        return static::action('forfait', 'Déclarer un forfait', Heroicon::OutlinedFlag)->color('danger')
            ->visible(fn (Rencontre $record): bool => static::peutJouer($record) && ! $record->forfait
                && in_array($record->statut, [StatutRencontre::Planifie, StatutRencontre::EnCours, StatutRencontre::Reporte], true))
            ->modalDescription(fn (Rencontre $record): string => 'Selon le règlement, l’équipe forfait perd '.($record->tournoi->score_forfait ?: 3).'-0. Le classement est mis à jour.')
            ->modalSubmitActionLabel('Enregistrer le forfait')
            ->schema(fn (Rencontre $record): array => [
                Radio::make('qui')->label('Qui déclare forfait ?')->required()->live()->options([
                    'domicile' => $record->equipeDomicile->nom,
                    'exterieur' => $record->equipeExterieur->nom,
                    'double' => 'Les deux équipes (double forfait)',
                ]),
                Select::make('vainqueur')->label($record->exigeVainqueur() ? 'Équipe qualifiée (obligatoire)' : 'Vainqueur désigné par l’organisation (facultatif)')
                    ->visible(fn (Get $get): bool => $get('qui') === 'double')
                    ->required($record->exigeVainqueur())
                    ->helperText($record->exigeVainqueur() ? 'Ce match doit avoir un vainqueur.' : 'Sans vainqueur, les deux équipes perdent (0 point).')
                    ->options([$record->equipe_domicile_id => $record->equipeDomicile->nom, $record->equipe_exterieur_id => $record->equipeExterieur->nom]),
            ])
            ->action(fn (Rencontre $record, array $data, Action $action) => static::appliquer(
                fn () => Resultats::declarerForfait($record, $data['qui'], filled($data['vainqueur'] ?? null) ? (int) $data['vainqueur'] : null),
                'Forfait enregistré.',
                $action,
            ));
    }

    /**
     * Propriétaire, administrateurs et gestionnaires de match de l'organisation courante.
     */
    public static function peutProgrammer(): bool
    {
        $role = Filament::getTenant()?->roleDe(Filament::auth()->user());

        return ($role?->peutAdministrer() ?? false) || $role === RoleOrganisation::GestionnaireMatch;
    }

    /**
     * Champs communs à la programmation en masse (liste des matchs et sélection).
     *
     * @return list<Component>
     */
    public static function champsDeProgrammation(): array
    {
        return [
            Grid::make(2)->schema([
                DatePicker::make('du')->label('Premier jour')->required()->default(now()->addDay()),
                DatePicker::make('au')->label('Dernier jour')->required()->afterOrEqual('du'),
            ]),
            CheckboxList::make('jours')->label('Jours de match')->required()->columns(4)->default([6, 7])
                ->options([1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche']),
            TagsInput::make('heures')->label('Heures des matchs')->required()->default(['15:00', '17:00'])
                ->placeholder('Ajouter une heure (16:30)')->helperText('Plusieurs heures : plusieurs matchs par jour et par terrain.'),
            TagsInput::make('terrains')->label('Terrains (facultatif)')->placeholder('Ajouter un terrain')
                ->helperText('Plusieurs terrains : plusieurs matchs à la même heure, jamais deux pour la même équipe.'),
            Toggle::make('unMatchParJour')->label('Une équipe joue au plus un match par jour')->default(true),
            Toggle::make('prevenir')->label('Envoyer à chaque président le programme de son équipe par e-mail')->default(true)
                ->visible(fn (): bool => Filament::getTenant()?->aLaFonction(Fonction::Notifications) ?? false),
        ];
    }

    /**
     * @param  Collection<int, Rencontre>  $rencontres
     * @param  array<string, mixed>  $data
     */
    public static function programmerEnMasse(Collection $rencontres, array $data, Action $fenetre): void
    {
        if ($rencontres->isEmpty()) {
            Notification::make()->warning()->title('Aucun match à venir à programmer.')->send();
            $fenetre->halt();
        }

        static::appliquer(function () use ($rencontres, $data): void {
            $resultat = Programmation::programmer($rencontres, $data['du'], $data['au'], array_map('intval', (array) $data['jours']),
                (array) $data['heures'], (array) ($data['terrains'] ?? []), (bool) ($data['unMatchParJour'] ?? true));

            $envoi = $resultat['programmes'] > 0 && ! empty($data['prevenir'])
                ? Notifications::matchs($rencontres->map->fresh()->filter(fn (Rencontre $rencontre): bool => $rencontre->date_heure !== null), 'Programme de vos matchs')
                : null;

            Notification::make()->success()
                ->title($resultat['programmes'].' match'.($resultat['programmes'] > 1 ? 's' : '').' programmé'.($resultat['programmes'] > 1 ? 's' : '').'.')
                ->body(collect([
                    $resultat['restants'] > 0 ? $resultat['restants'].' sans créneau : allongez la période, ajoutez des heures ou des terrains.' : null,
                    $envoi && $envoi['envoyes'] + $envoi['echecs'] > 0 ? Notifications::bilan($envoi) : null,
                ])->filter()->implode(' ') ?: null)
                ->send();
        }, null, $fenetre);
    }

    /**
     * Visuel prêt à publier et partage WhatsApp d'un match publié (repris de Mondialito Sports).
     */
    public static function actionPartager(): Action
    {
        return static::action('partager', 'Partager (visuel, WhatsApp)', Heroicon::OutlinedShare)
            ->visible(fn (Rencontre $record): bool => $record->est_publie && $record->tournoi->statut->estPublic()
                && (Filament::getTenant()?->aLaFonction(Fonction::PartageWhatsapp) ?? false))
            ->modalHeading(fn (Rencontre $record): string => $record->affiche())
            ->modalDescription('L’affiche est refaite à chaque changement (score, date, terrain).')
            ->modalWidth('lg')
            ->schema(function (Rencontre $record): array {
                $organisation = Filament::getTenant();
                $affiche = route('organisation.visuel.match', ['organisation' => $organisation->slug, 'rencontre' => $record->ulid, 'format' => 'affiche']);
                $page = route('organisation.tournoi', ['organisation' => $organisation->slug, 'tournoi' => $record->tournoi->slug]);
                $texte = $record->affiche().($record->score() ? ' : '.$record->score() : ($record->date_heure ? ', '.$record->date_heure->translatedFormat('l j F à H\hi') : '')).' · '.$page;

                return [Text::make(new HtmlString(
                    '<img src="'.e($affiche).'" alt="" style="width:100%;border-radius:.75rem;margin-bottom:.75rem">'
                    .'<div style="display:flex;flex-wrap:wrap;gap:.5rem">'
                    .'<a href="'.e($affiche).'?telecharger=1" style="border-radius:9999px;padding:.5rem 1rem;font-weight:600;font-size:.875rem;background:#111827;color:#fff">Télécharger l’affiche</a>'
                    .'<a href="https://wa.me/?text='.rawurlencode(Filigrane::message($texte, $organisation)).'" target="_blank" rel="noopener" style="border-radius:9999px;padding:.5rem 1rem;font-weight:600;font-size:.875rem;background:#25D366;color:#fff">WhatsApp</a>'
                    .($record->statut === StatutRencontre::Termine ? '<a href="'.e(route('organisation.visuel.resume', ['organisation' => $organisation->slug, 'rencontre' => $record->ulid])).'" target="_blank" rel="noopener" style="border-radius:9999px;padding:.5rem 1rem;font-weight:600;font-size:.875rem;background:#e5e7eb;color:#111827">Résumé PDF</a>' : '')
                    .'</div>'
                ))];
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fermer');
    }

    private static function action(string $nom, string $libelle, Heroicon $icone): Action
    {
        return Action::make($nom)->label($libelle)->icon($icone);
    }

    /**
     * Les matchs d'un tableau en brouillon se programment seulement : ils se jouent une fois publiés.
     */
    private static function peutGerer(Rencontre $rencontre): bool
    {
        return Resultats::peutGerer(Filament::auth()->user(), $rencontre);
    }

    private static function peutJouer(Rencontre $rencontre): bool
    {
        return static::peutGerer($rencontre) && $rencontre->est_publie;
    }

    /**
     * Applique une règle ; son refus s'affiche, et une fenêtre de saisie reste ouverte pour corriger.
     */
    /**
     * Applique le changement d'un match puis, si la date ou le terrain a changé, propose une annonce au public
     * (repris de Mondialito Sports : ProposeAnnonce).
     */
    private static function appliquerEtAnnoncer(Rencontre $rencontre, mixed $livewire, callable $traitement, string $succes): void
    {
        $avant = AnnonceChangement::avant($rencontre);
        static::appliquer($traitement, $succes);

        // Rien d'enregistré (règle enfreinte) : la base n'a pas changé, aucune annonce n'est proposée.
        if (method_exists($livewire, 'proposerAnnonce')) {
            $livewire->proposerAnnonce($rencontre, $avant, apresUneAction: true);
        }
    }

    private static function appliquer(callable $traitement, ?string $succes, ?Action $fenetre = null): void
    {
        try {
            $traitement();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            $fenetre?->halt();

            return;
        }

        if ($succes !== null) {
            Notification::make()->success()->title($succes)->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRencontres::route('/'),
            'feuille' => FeuilleDuMatch::route('/{record}/feuille'),
            'verifierFiche' => VerifierLaFiche::route('/{record}/verifier-fiche'),
        ];
    }
}
