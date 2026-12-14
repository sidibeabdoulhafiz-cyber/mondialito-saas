<?php

namespace App\Filament\Organisateur\Resources\Rencontres;

use App\Enums\StatutRencontre;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Models\Rencontre;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\Resultats;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Matchs et résultats : programmer, coup d'envoi, score, report, forfait.
 */
class RencontreResource extends Resource
{
    protected static ?string $model = Rencontre::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'poule', 'equipeDomicile', 'equipeExterieur']))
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
                    ->description(fn (Rencontre $record): ?string => $record->terrain ?? $record->motif_report)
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
                    static::actionDesignerVainqueur(),
                    static::actionProgrammer(),
                    static::action('demarrer', 'Coup d’envoi', Heroicon::OutlinedPlay)
                        ->visible(fn (Rencontre $record): bool => static::peutJouer($record) && in_array($record->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true))
                        ->action(fn (Rencontre $record) => static::appliquer(fn () => Resultats::demarrer($record), 'Coup d’envoi : '.$record->affiche().'.')),
                    static::actionForfait(),
                    static::action('reporter', 'Reporter', Heroicon::OutlinedClock)
                        ->visible(fn (Rencontre $record): bool => static::peutGerer($record) && in_array($record->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true))
                        ->schema([TextInput::make('motif')->label('Motif (affiché)')->maxLength(200)])
                        ->action(fn (Rencontre $record, array $data) => static::appliquer(fn () => Resultats::reporter($record, $data['motif'] ?? null), 'Match reporté.')),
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
            ->fillForm(fn (Rencontre $record): array => ['date_heure' => $record->date_heure, 'terrain' => $record->terrain])
            ->schema([
                DateTimePicker::make('date_heure')->label('Date et heure')->seconds(false)->required(),
                TextInput::make('terrain')->label('Terrain')->maxLength(120),
            ])
            ->action(fn (Rencontre $record, array $data) => static::appliquer(
                fn () => Resultats::programmer($record, $data['date_heure'], $data['terrain'] ?? null),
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
    private static function appliquer(callable $traitement, string $succes, ?Action $fenetre = null): void
    {
        try {
            $traitement();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            $fenetre?->halt();

            return;
        }

        Notification::make()->success()->title($succes)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRencontres::route('/'),
            'feuille' => FeuilleDuMatch::route('/{record}/feuille'),
        ];
    }
}
