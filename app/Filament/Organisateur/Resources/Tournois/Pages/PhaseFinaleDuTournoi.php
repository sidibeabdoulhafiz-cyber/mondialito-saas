<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Tournois\Barrages;
use App\Support\Tournois\Notifications;
use App\Support\Tournois\PhaseFinale;
use App\Support\Tournois\Qualification;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Phase finale d'un tournoi à poules : 1. qualifiés, 2. croisements (brouillon puis publication),
 * 3. matchs de chaque tour, 4. vainqueurs et tour suivant, jusqu'au champion.
 *
 * @property-read Tournoi $record
 */
class PhaseFinaleDuTournoi extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TournoiResource::class;

    protected static ?string $breadcrumb = 'Phase finale';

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
        return 'Phase finale';
    }

    public function getSubheading(): ?string
    {
        return $this->record->nom.' : 1. qualifiés 2. croisements 3. matchs de chaque tour 4. vainqueurs et tour suivant, jusqu’au champion.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('creerBarrages')
                ->label('Créer les barrages')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('success')
                ->visible(fn (): bool => $this->peutModifier() && Barrages::necessaires($this->record) > 0 && ! Barrages::existent($this->record))
                ->requiresConfirmation()
                ->modalHeading('Matchs de barrage')
                ->modalDescription(fn (): string => ($n = Barrages::necessaires($this->record)).' place'.($n > 1 ? 's' : '').' libre'.($n > 1 ? 's' : '')
                    .' : les '.(2 * $n).' meilleures équipes classées juste après les qualifiés s’affrontent, la meilleure contre la moins bonne. Les vainqueurs prennent les places.')
                ->action(fn () => $this->appliquer(
                    fn () => Barrages::creer($this->record),
                    fn (int $nombre): string => $nombre.' barrage'.($nombre > 1 ? 's' : '').' créé'.($nombre > 1 ? 's' : '').' : programmez-'.($nombre > 1 ? 'les' : 'le').' dans les matchs.',
                )),
            Action::make('preparer')
                ->label('Générer les croisements')
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('success')
                ->visible(fn (): bool => $this->peutModifier() && PhaseFinale::tours($this->record)->isEmpty()
                    && (Barrages::necessaires($this->record) === 0 || Barrages::existent($this->record)))
                ->modalHeading('Croisements du premier tour')
                ->modalDescription(fn (): string => ($this->record->systeme_croisement ?? SystemeCroisement::Rotation)->getLabel()
                    .'. Le tableau est préparé en brouillon : vérifiez-le, puis publiez-le.')
                ->schema(fn (): array => $this->systemeLibre() ? [$this->champDesDuels()] : [])
                ->modalSubmitActionLabel('Préparer le brouillon')
                ->action(fn (array $data) => $this->appliquer(
                    fn () => PhaseFinale::preparer($this->record, $this->systemeLibre() ? array_map(
                        fn (array $duel): array => [(int) $duel['equipe_1'], (int) $duel['equipe_2']],
                        array_values($data['duels'] ?? []),
                    ) : null),
                    fn (int $nombre): string => 'Brouillon prêt : '.$nombre.' match'.($nombre > 1 ? 's' : '').' au premier tour.',
                )),
            Action::make('publier')
                ->label('Publier le tableau final')
                ->icon(Heroicon::OutlinedEye)
                ->color('success')
                ->visible(fn (): bool => $this->peutModifier() && PhaseFinale::aUnBrouillon($this->record))
                ->requiresConfirmation()
                ->modalDescription('Le tableau devient visible sur le site et ses matchs peuvent se jouer.')
                ->action(function (): void {
                    $this->appliquer(fn () => PhaseFinale::publier($this->record), 'Tableau final publié.');
                    $this->prevenirDuDernierTour('Tableau publié');
                }),
            Action::make('tourSuivant')
                ->label(fn (): string => PhaseFinale::tours($this->record)->last()?->where('est_petite_finale', false)->count() === 1 ? 'Enregistrer le champion' : 'Tour suivant')
                ->icon(Heroicon::OutlinedForward)
                ->color('success')
                ->visible(fn (): bool => $this->peutModifier() && PhaseFinale::tours($this->record)->isNotEmpty() && ! $this->record->champion_id && ! PhaseFinale::aUnBrouillon($this->record))
                ->requiresConfirmation()
                ->modalDescription('Les vainqueurs du tour sont appariés selon le tableau. Les résultats de ce tour ne pourront plus changer.')
                ->action(function (): void {
                    $avant = PhaseFinale::tours($this->record)->count();
                    $this->appliquer(fn () => PhaseFinale::tourSuivant($this->record), fn (string $message): string => $message);

                    if (PhaseFinale::tours($this->record->fresh())->count() > $avant) {
                        $this->prevenirDuDernierTour('Tour suivant');
                    }
                }),
            Action::make('voirMatchs')
                ->label('Voir les matchs')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->visible(fn (): bool => PhaseFinale::tours($this->record)->isNotEmpty())
                ->url(fn (): string => RencontreResource::getUrl('index', ['filters' => ['tournoi' => ['value' => $this->record->getKey()]]])),
            Action::make('supprimer')
                ->label(fn (): string => PhaseFinale::aUnBrouillon($this->record) ? 'Supprimer ce brouillon' : 'Supprimer la phase finale')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => $this->peutModifier() && PhaseFinale::tours($this->record)->isNotEmpty())
                ->requiresConfirmation()
                ->modalDescription('Les matchs du tableau final sont supprimés ; les poules et leurs résultats sont conservés.')
                ->action(fn () => $this->appliquer(fn () => PhaseFinale::supprimer($this->record), 'Phase finale supprimée.')),
            Action::make('supprimerBarrages')
                ->label('Supprimer les barrages')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => $this->peutModifier() && Barrages::existent($this->record) && PhaseFinale::tours($this->record)->isEmpty())
                ->requiresConfirmation()
                ->action(fn () => $this->appliquer(fn () => Barrages::supprimer($this->record), 'Barrages supprimés.')),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $tours = PhaseFinale::tours($this->record);

        return $schema->components([
            ...$this->bandeau($tours),
            ...$this->barrages(),
            $this->qualifies(),
            ...$tours->map(fn (Collection $matchs, int $tour): Component => Section::make(PhaseFinale::nomDuTour($matchs))
                ->key('tour'.$tour)
                ->description($matchs->first()->est_publie ? null : 'Brouillon : invisible du public tant qu’il n’est pas publié.')
                ->compact()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema($matchs->map(fn (Rencontre $rencontre): Component => $this->carteDuMatch($rencontre))->all()),
                ]))->values()->all(),
        ]);
    }

    /**
     * @param  Collection<int, Collection<int, Rencontre>>  $tours
     * @return list<Component>
     */
    private function bandeau(Collection $tours): array
    {
        if ($this->record->champion_id) {
            return [Callout::make('Champion : '.$this->record->champion->nom)->success()];
        }

        if ($this->record->statut !== StatutTournoi::EnCours) {
            return [Callout::make('La phase finale se prépare pendant le tournoi (statut « En cours »).')->info()];
        }

        if ($tours->isNotEmpty() && ! PhaseFinale::aUnBrouillon($this->record) && ($motif = PhaseFinale::motifTourSuivantImpossible($this->record))) {
            return [Callout::make('Pour passer au tour suivant')->description($motif)->info()];
        }

        return [];
    }

    /**
     * @return list<Component>
     */
    private function barrages(): array
    {
        $barrages = Barrages::liste($this->record);

        if ($barrages->isEmpty()) {
            return [];
        }

        return [Section::make('Barrages')
            ->key('barrages')
            ->description('Les vainqueurs prennent les places libres du tableau final.')
            ->compact()
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema($barrages->map(fn (Rencontre $rencontre): Component => $this->carteDuMatch($rencontre))->all()),
            ])];
    }

    private function qualifies(): Component
    {
        $places = $this->record->qualification;
        $erreur = null;

        if ($places === null) {
            try {
                $places = Qualification::calculer($this->record);
            } catch (RegleTournoiEnfreinte $exception) {
                $erreur = $exception->getMessage();
            }
        }

        return Section::make('Qualifiés')
            ->key('qualifies')
            ->description($this->record->qualification ? 'Arrêtés à la préparation du tableau.' : 'Calculés d’après les classements actuels des poules.')
            ->collapsible()
            ->compact()
            ->schema($erreur ? [Text::make($erreur)->color('warning')] : [Text::make(new HtmlString(collect($places)
                ->map(fn (array $place): string => '<strong>'.e($place['code']).'</strong> · '.e($place['nom'])
                    .' <span class="text-xs text-gray-500">('.e($place['explication']).')</span>')
                ->implode('<br>')))]);
    }

    private function carteDuMatch(Rencontre $rencontre): Component
    {
        $vainqueur = $rencontre->vainqueurId();
        $ligne = fn (int $id, string $nom): string => ($vainqueur === $id ? '<strong>'.e($nom).'</strong> ✓' : e($nom));

        return Text::make(new HtmlString(
            '<span class="text-xs text-gray-500">'.e($rencontre->est_petite_finale ? 'Match pour la 3e place' : $rencontre->numero)
            .' · '.e($rencontre->texteForfait() ?? $rencontre->statut->getLabel()).'</span><br>'
            .$ligne((int) $rencontre->equipe_domicile_id, $rencontre->equipeDomicile->nom)
            .' <strong>'.e($rencontre->score() ?? 'contre').'</strong> '
            .$ligne((int) $rencontre->equipe_exterieur_id, $rencontre->equipeExterieur->nom),
        ));
    }

    private function champDesDuels(): Repeater
    {
        $options = fn (): array => collect(Qualification::calculer($this->record))
            ->mapWithKeys(fn (array $place): array => [$place['equipe_id'] => $place['code'].' · '.$place['nom']])
            ->all();

        return Repeater::make('duels')
            ->label('Duels du premier tour, dans l’ordre du tableau')
            ->helperText('Les vainqueurs des duels 1 et 2 se rencontrent ensuite, puis 3 et 4…')
            ->schema([
                Select::make('equipe_1')->label('Équipe 1')->options($options)->required(),
                Select::make('equipe_2')->label('Équipe 2')->options($options)->required()
                    ->different('equipe_1'),
            ])
            ->columns(2)
            ->minItems(1)
            ->defaultItems(fn (): int => intdiv(count(Qualification::calculer($this->record)), 2))
            ->required();
    }

    private function systemeLibre(): bool
    {
        return $this->record->systeme_croisement === SystemeCroisement::Libre;
    }

    private function peutModifier(): bool
    {
        return $this->record->statut === StatutTournoi::EnCours
            && (Filament::auth()->user()?->can('update', $this->record) ?? false);
    }

    /**
     * Chaque président reçoit par e-mail les matchs du tour publié (repris de Mondialito Sports : tirage publié).
     */
    private function prevenirDuDernierTour(string $contexte): void
    {
        $tour = PhaseFinale::tours($this->record->fresh(), publiesSeulement: true)->last();

        if ($tour === null) {
            return;
        }

        $resultat = Notifications::matchs($tour, $contexte.' : '.PhaseFinale::nomDuTour($tour));

        if ($resultat['envoyes'] + $resultat['echecs'] > 0) {
            Notification::make()->{$resultat['echecs'] ? 'warning' : 'info'}()->title(Notifications::bilan($resultat))->send();
        }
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
        unset($this->cachedSchemas['content']);
        Notification::make()->success()->title($succes instanceof \Closure ? $succes($resultat) : $succes)->send();
    }
}
