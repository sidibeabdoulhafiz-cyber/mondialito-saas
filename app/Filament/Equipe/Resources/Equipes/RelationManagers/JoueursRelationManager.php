<?php

namespace App\Filament\Equipe\Resources\Equipes\RelationManagers;

use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Partage\JoueursDeLEquipe;
use App\Models\CommandeLicence;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\Paiement;
use App\Support\Licences\VenteLicences;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Effectif vu par le président : il ajoute et corrige ses joueurs, demande leur retrait, obtient leurs licences
 * offertes et achète les suivantes (repris de Mondialito Sports).
 */
class JoueursRelationManager extends JoueursDeLEquipe
{
    /** @var array{ouvert: bool, vente: bool, disponibles: ?int, enAttente: list<int>}|null */
    private ?array $etatDesLicences = null;

    protected function actionsDeLEspace(): array
    {
        return [
            Action::make('obtenirLicence')->icon(Heroicon::OutlinedIdentification)->color('success')
                ->label(fn (): string => $this->doitAcheter() ? 'Acheter la licence ('.$this->prix().')' : 'Obtenir la licence')
                ->visible(fn (Joueur $record): bool => $this->etat()['ouvert'] && $record->est_actif && ! $this->licences()->has($record->id) && ! $this->attendUnPaiement($record))
                ->action(fn (Joueur $record) => $this->obtenir([$record->id])),
            $this->actionDemanderLeRetrait(),
            $this->actionAnnulerLaDemande(),
        ];
    }

    protected function actionsDEnTete(): array
    {
        return [
            Action::make('obtenirLicences')->label('Licences pour tous')->icon(Heroicon::OutlinedIdentification)->color('gray')
                ->visible(fn (): bool => $this->etat()['ouvert'])
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Les joueurs actifs sans licence reçoivent une licence offerte ou déjà achetée'
                    .(($restantes = $this->etat()['disponibles']) !== null ? ', dans la limite de '.$restantes.' restante'.($restantes > 1 ? 's' : '') : '').'.')
                ->action(fn () => $this->obtenir(VenteLicences::joueursSansLicence($this->ownerRecord, Filament::auth()->user())->modelKeys(), acheter: false)),
            Action::make('acheterLicences')->label('Acheter des licences')->icon(Heroicon::OutlinedShoppingCart)->color('gray')
                ->visible(fn (): bool => $this->etat()['ouvert'] && $this->etat()['vente'])
                ->modalDescription(fn (): string => $this->prix().' la licence. Si vous choisissez des joueurs, ils reçoivent d’abord vos licences offertes ou déjà achetées : vous ne payez que le reste.')
                ->schema([
                    Select::make('joueurs')->label('Pour quels joueurs ?')->multiple()->native(false)->live()
                        ->options(fn (): array => VenteLicences::joueursSansLicence($this->ownerRecord, Filament::auth()->user())->mapWithKeys(fn (Joueur $joueur): array => [$joueur->id => $joueur->nomComplet()])->all())
                        ->helperText('Laissez vide pour acheter des licences d’avance et les attribuer plus tard.'),
                    TextInput::make('quantite')->label('Nombre de licences à garder d’avance')->integer()->required()->default(1)->minValue(1)->maxValue(VenteLicences::MAX_PAR_ACHAT)->live(debounce: 400)
                        ->visible(fn (Get $get): bool => blank($get('joueurs'))),
                    Text::make(fn (Get $get): string => 'Total à payer, tout compris : '.Paiement::francs($this->ownerRecord->tournoi->prix_licence * (filled($get('joueurs'))
                        ? max(0, count($get('joueurs')) - ($this->etat()['disponibles'] ?? PHP_INT_MAX))
                        : max(0, min(VenteLicences::MAX_PAR_ACHAT, (int) $get('quantite')))))),
                ])
                ->modalSubmitActionLabel('Continuer')
                ->action(fn (array $data) => filled($data['joueurs'] ?? null)
                    ? $this->obtenir($data['joueurs'])
                    : $this->tenter(fn () => $this->payer(VenteLicences::acheter($this->ownerRecord, Filament::auth()->user(), (int) $data['quantite'])))),
            Action::make('payerLicences')->icon(Heroicon::OutlinedCreditCard)->color('warning')
                ->label(fn (): string => 'Payer ou annuler : '.($this->commandeEnAttente()?->quantite ?? 0).' licence(s)')
                ->visible(fn (): bool => $this->commandeEnAttente() !== null)
                ->url(fn (): ?string => ($commande = $this->commandeEnAttente()) ? $this->urlDePaiement($commande) : null),
        ];
    }

    protected function sansLicence(Joueur $joueur): string
    {
        return $this->attendUnPaiement($joueur) ? 'Paiement en cours' : parent::sansLicence($joueur);
    }

    protected function resumeDesLicences(): array
    {
        if (! $this->etat()['ouvert']) {
            return [];
        }

        $offertes = Licence::gratuitesRestantes($this->ownerRecord, $this->ownerRecord->tournoi);
        $reserve = Licence::reserve($this->ownerRecord, $this->ownerRecord->tournoi);

        return [implode(' · ', array_filter([
            'Licences offertes restantes : '.($offertes ?? 'sans limite'),
            $reserve ? 'achetées à attribuer : '.$reserve : null,
            $this->etat()['vente'] ? 'licence supplémentaire : '.$this->prix() : null,
        ]))];
    }

    /**
     * @param  array<int, int|string>  $joueurIds
     */
    private function obtenir(array $joueurIds, bool $acheter = true): void
    {
        $this->tenter(function () use ($joueurIds, $acheter): void {
            $resultat = VenteLicences::obtenir($this->ownerRecord, Filament::auth()->user(), $joueurIds, $acheter);
            $this->licencesDuTournoi = null;
            $this->etatDesLicences = null;
            $creees = $resultat['creees'];

            if ($creees->isNotEmpty()) {
                Notification::make()->success()->title($creees->count() === 1
                    ? 'Licence '.$creees->first()->numero_licence.' attribuée à '.$creees->first()->joueur->nomComplet().'.'
                    : $creees->count().' licences attribuées.')
                    ->body($resultat['sans'] ? 'Joueurs encore sans licence : '.$resultat['sans'].'.' : null)->send();
            }

            if ($resultat['commande']) {
                $this->payer($resultat['commande']);
            } elseif ($creees->isEmpty()) {
                Notification::make()->warning()->title('Plus de licence offerte pour votre équipe : '.($this->etat()['vente'] ? 'achetez-en avec « Acheter des licences ».' : 'contactez l’organisation.'))->send();
            }
        });
    }

    private function tenter(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }
    }

    private function payer(CommandeLicence $commande): void
    {
        $this->redirect($this->urlDePaiement($commande));
    }

    private function urlDePaiement(CommandeLicence $commande): string
    {
        return PagePaiement::urlDe($commande->paiements()->latest('id')->firstOrFail());
    }

    private function commandeEnAttente(): ?CommandeLicence
    {
        return VenteLicences::commandesEnAttente($this->ownerRecord, Filament::auth()->user())->first();
    }

    private function attendUnPaiement(Joueur $joueur): bool
    {
        return in_array($joueur->id, $this->etat()['enAttente'], true);
    }

    private function doitAcheter(): bool
    {
        return $this->etat()['vente'] && $this->etat()['disponibles'] === 0;
    }

    private function prix(): string
    {
        return Paiement::francs($this->ownerRecord->tournoi->prix_licence);
    }

    /**
     * Lu une fois par affichage : la même réponse sert à chaque joueur.
     *
     * @return array{ouvert: bool, vente: bool, disponibles: ?int, enAttente: list<int>}
     */
    private function etat(): array
    {
        $compte = Filament::auth()->user();

        return $this->etatDesLicences ??= [
            'ouvert' => VenteLicences::peutObtenir($this->ownerRecord, $compte),
            'vente' => VenteLicences::enVente($this->ownerRecord),
            'disponibles' => VenteLicences::disponibles($this->ownerRecord),
            'enAttente' => VenteLicences::joueursEnAttente($this->ownerRecord, $compte),
        ];
    }
}
