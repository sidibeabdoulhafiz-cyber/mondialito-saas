<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Tournoi;
use App\Support\Tournois\Classement;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Notifications;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Regles;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Poules et tirage au sort d'un tournoi « poules puis phase finale ».
 *
 * @property-read Tournoi $record
 */
class PoulesDuTournoi extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TournoiResource::class;

    protected static ?string $breadcrumb = 'Poules et tirage';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $tournoi = $parameters['record'] ?? null;

        return $tournoi instanceof Tournoi
            && $tournoi->format?->aDesPoules()
            && (Filament::auth()->user()?->can('view', $tournoi) ?? false);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Poules et tirage';
    }

    public function getSubheading(): ?string
    {
        return $this->record->nom.' : créez les poules, faites le tirage au sort ou placez les équipes à la main.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('creerPoules')
                ->label('Créer les poules')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->peutModifier())
                ->schema([
                    TextInput::make('nombre')->label('Nombre de poules à ajouter')->integer()->required()
                        ->minValue(1)->maxValue(Poules::MAXIMUM)
                        ->default(fn (): int => max(1, Poules::nombreConseille($this->record) - $this->record->poules()->count()))
                        ->helperText(fn (): string => 'Conseillé : '.Poules::nombreConseille($this->record).' poules de '
                            .$this->record->equipes_par_poule.' équipes pour '.$this->record->max_equipes.' équipes.'),
                ])
                ->action(fn (array $data) => $this->appliquer(
                    fn () => Poules::creer($this->record, (int) $data['nombre']),
                    'Poules créées.',
                )),
            TournoiResource::actionRappelTirage()->record(fn (): Tournoi => $this->record),
            Action::make('tirage')
                ->label('Tirage au sort')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('success')
                ->visible(fn (): bool => $this->peutModifier() && $this->record->poules()->exists())
                ->requiresConfirmation()
                ->modalHeading('Tirage au sort des poules')
                ->modalDescription(fn (): string => 'Les '.$this->record->equipes()->where('statut', 'inscrite')->count()
                    .' équipes inscrites sont tirées au sort et réparties à tour de rôle dans les poules.'
                    .($this->record->tirageFait() ? ' Les placements actuels seront remplacés.' : '')
                    .' Les équipes encore à valider ne sont pas tirées.')
                ->modalSubmitActionLabel('Lancer le tirage')
                ->action(fn () => $this->appliquer(
                    fn () => Poules::tirer($this->record, Filament::auth()->user()),
                    'Tirage au sort fait.',
                )),
            Action::make('genererMatchs')
                ->label('Générer les matchs')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('success')
                ->visible(fn (): bool => $this->peutPreparerLesMatchs() && $this->record->tirageFait() && ! MatchsDePoule::existent($this->record))
                ->requiresConfirmation()
                ->modalDescription('Dans chaque poule, chaque équipe rencontre une fois chacune des autres, journée par journée. Les poules ne pourront plus changer, sauf en supprimant ces matchs.')
                ->action(fn () => $this->appliquer(
                    fn () => MatchsDePoule::generer($this->record),
                    fn (int $nombre): string => $nombre.' matchs de poule créés : programmez-les dans « Matchs ».',
                )),
            Action::make('phaseFinale')
                ->label('Phase finale')
                ->icon(Heroicon::OutlinedTrophy)
                ->color('gray')
                ->visible(fn (): bool => MatchsDePoule::existent($this->record))
                ->url(fn (): string => PhaseFinaleDuTournoi::getUrl(['record' => $this->record])),
            Action::make('voirMatchs')
                ->label('Voir les matchs')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->visible(fn (): bool => MatchsDePoule::existent($this->record))
                ->url(fn (): string => RencontreResource::getUrl('index', ['filters' => ['tournoi' => ['value' => $this->record->getKey()]]])),
            Action::make('calendrier')
                ->label('Calendrier à imprimer')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => MatchsDePoule::existent($this->record) && $this->record->statut->estPublic())
                ->modalHeading('Calendrier des matchs de poules')
                ->modalDescription('Seuls les matchs publiés y figurent. Il se met à jour tout seul.')
                ->modalContent(fn () => new HtmlString('<p><a class="underline" target="_blank" href="'.e($this->lienCalendrier('pdf')).'">Ouvrir le PDF</a> · <a class="underline" href="'.e($this->lienCalendrier('jpg').'?telecharger=1').'">Télécharger l’image</a></p>'))
                ->modalSubmitActionLabel('Envoyer aux présidents')
                ->action(fn () => Notification::make()->success()->title(Notifications::bilan(Notifications::calendrier($this->record)))->send()),
            Action::make('supprimerMatchs')
                ->label('Supprimer les matchs de poule')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => $this->peutPreparerLesMatchs() && MatchsDePoule::existent($this->record) && ! MatchsDePoule::ontCommence($this->record))
                ->requiresConfirmation()
                ->modalDescription('Aucun match n’a encore été joué. Les matchs sont supprimés, et les poules peuvent de nouveau changer.')
                ->action(fn () => $this->appliquer(fn () => MatchsDePoule::supprimer($this->record), 'Matchs de poule supprimés.')),
            Action::make('vider')
                ->label('Vider les poules')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => $this->peutModifier() && $this->record->tirageFait())
                ->requiresConfirmation()
                ->modalDescription('Les poules restent, mais plus aucune équipe n’y est placée.')
                ->action(fn () => $this->appliquer(fn () => Poules::vider($this->record), 'Poules vidées.')),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $this->record->unsetRelation('poules');
        $poules = $this->record->poules()->with('equipes')->get();
        $nonPlacees = Poules::equipesNonPlacees($this->record);

        return $schema->components([
            ...$this->bandeau($poules->count(), $nonPlacees->count()),
            Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema($poules->map(fn (Poule $poule): Component => $this->carteDeLaPoule($poule, $nonPlacees->isNotEmpty()))->all()),
            ...($nonPlacees->isNotEmpty() && $poules->isNotEmpty() ? [
                Section::make('Équipes sans poule ('.$nonPlacees->count().')')
                    ->description('Équipes inscrites pas encore placées.')
                    ->schema([Text::make($nonPlacees->pluck('nom')->implode(' · '))]),
            ] : []),
        ]);
    }

    /**
     * @return list<Component>
     */
    private function bandeau(int $nombreDePoules, int $nombreNonPlacees): array
    {
        if ($motif = Poules::motifFige($this->record)) {
            return [MatchsDePoule::existent($this->record) ? Callout::make($motif)->info() : Callout::make($motif)->warning()];
        }

        if ($nombreDePoules === 0) {
            return [Callout::make('Aucune poule pour le moment')
                ->description('Commencez par « Créer les poules » : '.Poules::nombreConseille($this->record).' sont conseillées pour ce tournoi.')
                ->info()];
        }

        $tirage = $this->record->tirage_poules;

        if ($tirage && $this->record->tirageFait()) {
            return [Callout::make('Tirage fait le '.Carbon::parse($tirage['fait_le'])->translatedFormat('j F Y à H\hi').' par '.$tirage['par'])
                ->description($tirage['methode'].'.'.($nombreNonPlacees > 0 ? ' Des équipes inscrites depuis n’ont pas de poule : placez-les ou refaites le tirage.' : ''))
                ->success()];
        }

        return [];
    }

    private function carteDeLaPoule(Poule $poule, bool $resteDesEquipes): Component
    {
        if (MatchsDePoule::existent($this->record)) {
            return $this->classementDeLaPoule($poule);
        }

        $parPoule = (int) $this->record->equipes_par_poule;

        $lignes = $poule->equipes->map(fn (Equipe $equipe): Component => Flex::make([
            Text::make($equipe->nom)->weight('medium'),
            Actions::make([
                Action::make('retirer'.$equipe->id)
                    ->label('Retirer')
                    ->tooltip('Retirer '.$equipe->nom.' de la poule')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (): bool => $this->peutModifier())
                    ->action(fn () => $this->appliquer(fn () => Poules::retirer($equipe), $equipe->nom.' n’est plus dans la '.$poule->nom.'.')),
            ])->key('equipe'.$equipe->id)->grow(false),
        ])->verticallyAlignCenter())->all();

        return Section::make($poule->nom)
            ->key('poule'.$poule->id)
            ->description($poule->equipes->count().' / '.$parPoule.' équipes')
            ->compact()
            ->schema($lignes ?: [Text::make('Aucune équipe')->color('gray')])
            ->footerActions([
                Action::make('placer'.$poule->id)
                    ->label('Ajouter une équipe')
                    ->icon(Heroicon::OutlinedPlus)
                    ->link()
                    ->visible(fn (): bool => $this->peutModifier() && $resteDesEquipes && $poule->equipes->count() < $parPoule)
                    ->schema([
                        Select::make('equipe')->label('Équipe')->required()
                            ->options(fn (): array => Poules::equipesNonPlacees($this->record)->pluck('nom', 'id')->all()),
                    ])
                    ->action(function (array $data) use ($poule): void {
                        $equipe = $this->record->equipes()->findOrFail($data['equipe']);
                        $this->appliquer(fn () => Poules::placer($equipe, $poule), $equipe->nom.' est dans la '.$poule->nom.'.');
                    }),
                Action::make('supprimer'.$poule->id)
                    ->label('Supprimer')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->link()
                    ->visible(fn (): bool => $this->peutModifier())
                    ->requiresConfirmation()
                    ->modalHeading('Supprimer la '.$poule->nom.' ?')
                    ->modalDescription('Ses équipes ne seront plus placées dans une poule.')
                    ->action(fn () => $this->appliquer(fn () => Poules::supprimer($poule), $poule->nom.' supprimée.')),
            ]);
    }

    /**
     * Une fois les matchs créés, la carte de la poule montre son classement, chaque place expliquée.
     */
    private function classementDeLaPoule(Poule $poule): Component
    {
        $lignes = collect(Classement::dePoule($poule))->map(fn (array $ligne): Component => Text::make(new HtmlString(
            '<strong>'.$ligne['rang'].'. '.e($ligne['equipe']->nom).'</strong> · '.$ligne['points'].' pts · '
            .$ligne['joues'].' j. · '.sprintf('%+d', $ligne['difference_buts'])
            .($ligne['explication'] ? '<br><span class="text-xs text-gray-500">'.e($ligne['explication']).'</span>' : ''),
        )))->all();

        return Section::make($poule->nom)
            ->key('poule'.$poule->id)
            ->description('Départage : points, puis '.mb_strtolower(Regles::texte(Regles::pour($this->record, Regles::cles('groupes'))['criteres'])))
            ->compact()
            ->schema($lignes);
    }

    private function peutPreparerLesMatchs(): bool
    {
        return in_array($this->record->statut, [StatutTournoi::Ouvert, StatutTournoi::EnCours], true)
            && (Filament::auth()->user()?->can('update', $this->record) ?? false);
    }

    private function peutModifier(): bool
    {
        return Poules::motifFige($this->record) === null
            && (Filament::auth()->user()?->can('update', $this->record) ?? false);
    }

    private function appliquer(callable $traitement, string|\Closure $succes): void
    {
        abort_unless(Filament::auth()->user()?->can('update', $this->record), 403);

        try {
            $resultat = $traitement();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $this->record->refresh();
        // Le contenu de la page est reconstruit avec les nouvelles poules.
        unset($this->cachedSchemas['content']);
        Notification::make()->success()->title($succes instanceof \Closure ? $succes($resultat) : $succes)->send();
    }

    private function lienCalendrier(string $extension): string
    {
        return route($extension === 'pdf' ? 'organisation.calendrier.pdf' : 'organisation.calendrier.image', ['organisation' => $this->record->organisation->slug, 'tournoi' => $this->record->slug]);
    }
}
