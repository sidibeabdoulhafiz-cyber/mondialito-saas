<?php

namespace App\Filament\Organisateur\Resources\Rencontres\Pages;

use App\Enums\StatutRencontre;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\But;
use App\Models\Carton;
use App\Models\EvenementRencontre;
use App\Models\Rencontre;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\PriseDeMain;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\Suspensions;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Feuille de match, pensée pour le bord du terrain : coup d'envoi, buts, cartons, fin du match, puis validation
 * officielle par l'administration. Chaque action est inscrite au journal.
 *
 * @property-read Rencontre $record
 */
class FeuilleDuMatch extends Page
{
    use InteractsWithRecord;

    protected static string $resource = RencontreResource::class;

    protected static ?string $breadcrumb = 'Feuille de match';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $rencontre = $parameters['record'] ?? null;

        return $rencontre instanceof Rencontre && (Filament::auth()->user()?->can('view', $rencontre) ?? false);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->affiche();
    }

    public function getSubheading(): ?string
    {
        return collect([
            $this->record->libellePhase(),
            $this->record->texteForfait() ?? $this->record->statut->getLabel(),
            $this->record->score(),
            $this->record->arbitre ? 'Arbitre : '.$this->record->arbitre->nomComplet() : null,
        ])->filter()->implode(' · ');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rendreLaMain')
                ->label('Rendre la main')
                ->icon(Heroicon::OutlinedHandRaised)
                ->color('gray')
                ->visible(fn (): bool => PriseDeMain::operateur($this->record)?->is(Filament::auth()->user()) ?? false)
                ->action(function (): void {
                    PriseDeMain::rendre($this->record, Filament::auth()->user());
                    unset($this->cachedSchemas['content']);
                    Notification::make()->success()->title('Main rendue : un autre opérateur peut tenir la feuille.')->send();
                }),
            Action::make('reprendreLaMain')
                ->label('Reprendre la main')
                ->icon(Heroicon::OutlinedHandRaised)
                ->color('warning')
                ->visible(fn (): bool => ($operateur = PriseDeMain::operateur($this->record)) !== null
                    && ! $operateur->is(Filament::auth()->user()) && PriseDeMain::peutReprendre(Filament::auth()->user(), $this->record))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => PriseDeMain::operateur($this->record)?->name.' ne pourra plus saisir sur cette feuille. La reprise est notée au journal.')
                ->action(function (Action $action): void {
                    try {
                        PriseDeMain::prendre($this->record, Filament::auth()->user(), reprise: true);
                    } catch (RegleTournoiEnfreinte $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();
                    }

                    unset($this->cachedSchemas['content']);
                    Notification::make()->success()->title('Vous avez la main sur cette feuille.')->send();
                }),
            Action::make('demarrer')
                ->label('Coup d’envoi')
                ->icon(Heroicon::OutlinedPlay)
                ->color('success')
                ->visible(fn (): bool => $this->peutSaisir() && in_array($this->record->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true))
                ->requiresConfirmation()
                ->action(fn () => $this->appliquer(fn () => Resultats::demarrer($this->record), 'Coup d’envoi donné.')),
            Action::make('but')
                ->label('But')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->color('success')
                ->visible(fn (): bool => $this->peutSaisirEnJeu())
                ->modalHeading('But')
                ->modalDescription(fn (): ?string => ! FeuilleDeMatch::aDesSaisies($this->record) && ($this->record->score_domicile + $this->record->score_exterieur) > 0
                    ? 'Le score actuel ('.$this->record->score().') a été saisi à la main : dès ce premier but, le score suivra les buts de la feuille.'
                    : null)
                ->schema([
                    $this->choixDuJoueur()
                        ->options(fn (): array => FeuilleDeMatch::buteursPossibles($this->record))
                        ->helperText('Joueur absent de la liste ? Choisissez « Buteur inconnu » dans son équipe.'),
                    ToggleButtons::make('type')->label('Type')->options(TypeBut::class)->default(TypeBut::Normal->value)->inline()->required(),
                    $this->champMinute(),
                    Hidden::make('uuid')->default(fn (): string => (string) Str::uuid()),
                ])
                ->modalSubmitActionLabel('Enregistrer le but')
                ->action(fn (array $data, Action $action) => $this->appliquer(
                    fn () => FeuilleDeMatch::ajouterBut($this->record, (int) $data['joueur'], $this->minute($data), $data['type'] instanceof TypeBut ? $data['type'] : TypeBut::from($data['type']), $data['uuid'] ?? null),
                    'But enregistré.',
                    $action,
                )),
            Action::make('carton')
                ->label('Carton')
                ->icon(Heroicon::OutlinedRectangleStack)
                ->color('warning')
                ->visible(fn (): bool => $this->peutSaisirEnJeu())
                ->modalHeading('Carton')
                ->schema([
                    $this->choixDuJoueur(),
                    ToggleButtons::make('type')->label('Carton')->options(TypeCarton::class)->default(TypeCarton::Jaune->value)->required(),
                    $this->champMinute(),
                    TextInput::make('raison')->label('Raison (facultatif)')->maxLength(200),
                    Hidden::make('uuid')->default(fn (): string => (string) Str::uuid()),
                ])
                ->modalSubmitActionLabel('Enregistrer le carton')
                ->action(fn (array $data, Action $action) => $this->appliquer(
                    fn () => FeuilleDeMatch::ajouterCarton($this->record, (int) $data['joueur'], $this->minute($data), $data['type'] instanceof TypeCarton ? $data['type'] : TypeCarton::from($data['type']), $data['raison'] ?? null, $data['uuid'] ?? null),
                    'Carton enregistré.',
                    $action,
                )),
            Action::make('remplacement')
                ->label('Remplacement')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('gray')
                ->visible(fn (): bool => $this->peutSaisirEnJeu())
                ->schema([
                    Select::make('sortant')->label('Joueur qui sort')->required()->searchable()->options(fn (): array => FeuilleDeMatch::joueursDuMatch($this->record)),
                    Select::make('entrant')->label('Joueur qui entre')->required()->searchable()->different('sortant')->options(fn (): array => FeuilleDeMatch::joueursDuMatch($this->record)),
                    $this->champMinute(),
                    Hidden::make('uuid')->default(fn (): string => (string) Str::uuid()),
                ])
                ->modalSubmitActionLabel('Enregistrer le remplacement')
                ->action(fn (array $data, Action $action) => $this->appliquer(
                    fn () => FeuilleDeMatch::remplacement($this->record, (int) $data['sortant'], (int) $data['entrant'], $this->minute($data), $data['uuid'] ?? null),
                    'Remplacement enregistré.',
                    $action,
                )),
            Action::make('incident')
                ->label('Incident')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('gray')
                ->visible(fn (): bool => $this->peutSaisir() && ! $this->record->forfait)
                ->schema([
                    Textarea::make('details')->label('Que s’est-il passé ?')->required()->minLength(3)->maxLength(500)->rows(3),
                    Select::make('equipe')->label('Équipe concernée (facultatif)')
                        ->options(fn (): array => [$this->record->equipe_domicile_id => $this->record->equipeDomicile->nom, $this->record->equipe_exterieur_id => $this->record->equipeExterieur->nom]),
                    $this->champMinute(),
                    Hidden::make('uuid')->default(fn (): string => (string) Str::uuid()),
                ])
                ->modalSubmitActionLabel('Inscrire l’incident')
                ->action(fn (array $data, Action $action) => $this->appliquer(
                    fn () => FeuilleDeMatch::incident($this->record, $data['details'], $this->minute($data), filled($data['equipe'] ?? null) ? (int) $data['equipe'] : null, $data['uuid'] ?? null),
                    'Incident inscrit.',
                    $action,
                )),
            Action::make('fin')
                ->label('Fin du match')
                ->icon(Heroicon::OutlinedFlag)
                ->color('gray')
                ->visible(fn (): bool => $this->peutSaisir() && $this->record->statut === StatutRencontre::EnCours && ! $this->record->forfait)
                ->modalHeading(fn (): string => 'Fin du match : '.$this->record->score())
                ->modalDescription(fn (): ?string => $this->record->exigeVainqueur() ? 'En cas de nul, indiquez les tirs au but.' : null)
                ->schema(fn (): array => $this->record->exigeVainqueur() ? [
                    Grid::make(2)->schema([
                        TextInput::make('tab_domicile')->label('Tirs au but : '.$this->record->equipeDomicile->nom)->integer()->minValue(0)->maxValue(30),
                        TextInput::make('tab_exterieur')->label('Tirs au but : '.$this->record->equipeExterieur->nom)->integer()->minValue(0)->maxValue(30),
                    ]),
                ] : [])
                ->modalSubmitActionLabel('Siffler la fin')
                ->action(fn (array $data, Action $action) => $this->appliquer(
                    fn () => Resultats::enregistrerScore($this->record, (int) $this->record->score_domicile, (int) $this->record->score_exterieur, true,
                        filled($data['tab_domicile'] ?? null) ? (int) $data['tab_domicile'] : null,
                        filled($data['tab_exterieur'] ?? null) ? (int) $data['tab_exterieur'] : null),
                    'Fin du match.',
                    $action,
                )),
            Action::make('valider')
                ->label('Valider la feuille')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn (): bool => $this->peutValider() && $this->record->statut === StatutRencontre::Termine && ! FeuilleDeMatch::estValidee($this->record))
                ->modalDescription('Validation officielle : la feuille est ensuite verrouillée. Une correction demandera de la rouvrir, avec un motif.')
                ->modalSubmitActionLabel('Valider')
                ->schema([Textarea::make('rapport')->label('Rapport (facultatif)')->rows(3)->maxLength(5000)])
                ->action(fn (array $data) => $this->appliquer(fn () => FeuilleDeMatch::valider($this->record, $data['rapport'] ?? null), 'Feuille validée.', prendreLaMain: false)),
            Action::make('rouvrir')
                ->label('Rouvrir la feuille')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => $this->peutValider() && FeuilleDeMatch::estValidee($this->record))
                ->modalSubmitActionLabel('Rouvrir')
                ->schema([TextInput::make('motif')->label('Motif de la réouverture')->required()->minLength(5)->maxLength(250)])
                ->action(fn (array $data, Action $action) => $this->appliquer(fn () => FeuilleDeMatch::rouvrir($this->record, $data['motif']), 'Feuille rouverte.', $action)),
            Action::make('imprimer')
                ->label('Feuille à imprimer')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('rencontre.feuille.pdf', ['organisation' => $this->record->tournoi->organisation, 'rencontre' => $this->record]), shouldOpenInNewTab: true),
            Action::make('ficheACocher')
                ->label('Fiche à cocher')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('gray')
                ->url(fn (): string => route('rencontre.fiche.pdf', ['organisation' => $this->record->tournoi->organisation, 'rencontre' => $this->record]), shouldOpenInNewTab: true),
            Action::make('verifierFiche')
                ->label('Vérifier la fiche (photo)')
                ->icon(Heroicon::OutlinedCamera)
                ->color('gray')
                ->visible(fn (): bool => Resultats::peutGerer(Filament::auth()->user(), $this->record))
                ->url(fn (): string => RencontreResource::getUrl('verifierFiche', ['record' => $this->record])),
            Action::make('matchs')
                ->label('Tous les matchs')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => RencontreResource::getUrl('index')),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $rencontre = $this->record;
        $saisies = $this->saisies();

        return $schema->components([
            ...$this->bandeau(),
            Section::make('Déroulé')
                ->key('deroule')
                ->compact()
                ->schema($saisies->isEmpty()
                    ? [Text::make($rencontre->statut->aCommence() ? 'Aucun but ni carton pour l’instant.' : 'Buts et cartons se saisissent après le coup d’envoi.')->color('gray')]
                    : $saisies->map(fn (But|Carton|EvenementRencontre $saisie): Component => $this->ligneDeSaisie($saisie))->all()),
            Section::make('Journal')
                ->key('journal')
                ->collapsible()
                ->collapsed()
                ->compact()
                ->schema(($journal = $rencontre->evenements()->with(['auteur', 'joueur'])->latest('id')->get())->isEmpty()
                    ? [Text::make('Rien pour l’instant.')->color('gray')]
                    : $journal->map(fn (EvenementRencontre $evenement): Component => Text::make(
                        $evenement->created_at->format('d/m H:i').' · '.$evenement->libelle()
                        .($evenement->details ? ' · '.$evenement->details : '')
                        .($evenement->motif ? ' (motif : '.$evenement->motif.')' : '')
                        .($evenement->auteur ? ' · '.$evenement->auteur->name : ''),
                    ))->all()),
        ]);
    }

    /**
     * @return list<Component>
     */
    private function bandeau(): array
    {
        $rencontre = $this->record;

        if ($rencontre->forfait) {
            return [Callout::make($rencontre->texteForfait())->description('Le match est perdu par forfait : pas de feuille de match à remplir.')->warning()];
        }

        if (FeuilleDeMatch::estValidee($rencontre)) {
            return [Callout::make('Feuille validée le '.$rencontre->feuille_validee_at->format('d/m/Y à H\hi'))
                ->description($rencontre->rapport ? 'Rapport : '.$rencontre->rapport : 'Une correction demande de rouvrir la feuille, avec un motif.')
                ->success()];
        }

        if (! $rencontre->est_publie) {
            return [Callout::make('Ce match fait partie d’un tableau en brouillon : il se jouera une fois le tableau publié.')->info()];
        }

        $bandeaux = [];
        $operateur = PriseDeMain::operateur($rencontre);

        if ($operateur && ! $operateur->is(Filament::auth()->user())) {
            $bandeaux[] = Callout::make($operateur->name.' tient cette feuille')
                ->description('Jusqu’à '.$rencontre->operateur_jusqu_au->format('H\hi').' (renouvelé à chaque saisie). Vous ne pouvez rien saisir tant que la main n’est pas rendue.')
                ->warning();
        }

        $suspendus = Suspensions::pour($rencontre);

        if ($suspendus->isNotEmpty()) {
            $bandeaux[] = Callout::make('Suspendus pour ce match')
                ->description($suspendus->map(fn (array $suspension): string => $suspension['joueur']->nomComplet()
                    .' ('.$suspension['joueur']->equipe->nom.'), '.$suspension['raison'])->implode(' ; ').'.')
                ->warning();
        }

        return $bandeaux;
    }

    /**
     * Buts, cartons, remplacements et incidents en vigueur, dans l'ordre du match.
     *
     * @return Collection<int, But|Carton|EvenementRencontre>
     */
    private function saisies(): Collection
    {
        return $this->record->buts()->with('joueur')->get()
            ->concat($this->record->cartons()->with('joueur')->get())
            ->concat($this->record->evenements()->whereIn('type', ['remplacement', 'incident'])->whereNull('annule_at')->with('equipe')->get())
            ->sortBy(fn (But|Carton|EvenementRencontre $saisie): array => [$saisie->minute ?? 999, $saisie->created_at->timestamp])
            ->values();
    }

    private function ligneDeSaisie(But|Carton|EvenementRencontre $saisie): Component
    {
        $rencontre = $this->record;
        $equipe = match ((int) $saisie->equipe_id) {
            (int) $rencontre->equipe_domicile_id => $rencontre->equipeDomicile,
            (int) $rencontre->equipe_exterieur_id => $rencontre->equipeExterieur,
            default => null,
        };

        [$libelle, $texte, $couleur, $cle] = match (true) {
            $saisie instanceof But => [$saisie->type === TypeBut::Normal ? 'But' : $saisie->type->getLabel(), $saisie->joueur->inconnu ? 'Buteur inconnu' : $saisie->joueur->nomComplet(), null, 'but'.$saisie->id],
            $saisie instanceof Carton => [$saisie->type->getLabel(), $saisie->joueur->nomComplet().($saisie->raison ? ' · '.$saisie->raison : ''), $saisie->type->getColor(), 'carton'.$saisie->id],
            default => [$saisie->libelle(), (string) $saisie->details, 'gray', 'evenement'.$saisie->id],
        };

        return Flex::make([
            Text::make(($saisie->minute !== null ? $saisie->minute.'’ · ' : '').$libelle.' · '.$texte.($equipe ? ' ('.$equipe->nom.')' : ''))
                ->color($couleur),
            Actions::make([
                Action::make('annuler'.$cle)
                    ->label('Annuler')
                    ->tooltip('Annuler cette saisie')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (): bool => $this->peutSaisir())
                    ->modalHeading('Annuler : '.mb_strtolower($libelle))
                    ->modalDescription($texte)
                    ->schema([
                        TextInput::make('motif')->label('Motif')->maxLength(250)
                            ->required($rencontre->statut === StatutRencontre::Termine)
                            ->placeholder('Erreur de saisie'),
                    ])
                    ->modalSubmitActionLabel('Annuler la saisie')
                    ->action(fn (array $data, Action $action) => $this->appliquer(
                        fn () => $saisie instanceof EvenementRencontre ? FeuilleDeMatch::annulerEvenement($saisie, $data['motif'] ?? null) : FeuilleDeMatch::annuler($saisie, $data['motif'] ?? null),
                        'Saisie annulée.',
                        $action,
                    )),
            ])->key($cle)->grow(false),
        ])->verticallyAlignCenter();
    }

    private function choixDuJoueur(): Select
    {
        return Select::make('joueur')->label('Joueur')->required()->searchable()
            ->options(fn (): array => FeuilleDeMatch::joueursDuMatch($this->record))
            ->helperText('Joueurs actifs des deux effectifs. Liste vide : ajoutez d’abord les joueurs dans « Équipes ».');
    }

    private function champMinute(): TextInput
    {
        return TextInput::make('minute')->label('Minute (facultatif)')->integer()->minValue(0)->maxValue(FeuilleDeMatch::MINUTE_MAX)->suffix('’');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function minute(array $data): ?int
    {
        return filled($data['minute'] ?? null) ? (int) $data['minute'] : null;
    }

    private function peutSaisir(): bool
    {
        return FeuilleDeMatch::peutSaisir(Filament::auth()->user(), $this->record) && ! FeuilleDeMatch::estValidee($this->record);
    }

    private function peutSaisirEnJeu(): bool
    {
        return $this->peutSaisir() && $this->record->statut->aCommence() && ! $this->record->forfait;
    }

    private function peutValider(): bool
    {
        return FeuilleDeMatch::peutValider(Filament::auth()->user(), $this->record);
    }

    /**
     * Toute saisie prend (ou renouvelle) la main ; la validation, réservée à l'administration, la libère sans la prendre.
     */
    private function appliquer(callable $traitement, string $succes, ?Action $fenetre = null, bool $prendreLaMain = true): void
    {
        abort_unless(Filament::auth()->user()?->can('update', $this->record), 403);

        try {
            if ($prendreLaMain) {
                PriseDeMain::prendre($this->record, Filament::auth()->user());
            }

            $traitement();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $fenetre?->halt();

            return;
        }

        $this->record->refresh();
        unset($this->cachedSchemas['content']);
        Notification::make()->success()->title($succes)->send();
    }
}
