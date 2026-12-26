<?php

namespace App\Filament\Organisateur\Resources\OffresBillets\RelationManagers;

use App\Enums\StatutPaiement;
use App\Models\CommandeBillet;
use App\Models\Paiement;
use App\Support\Billetterie\Billetterie;
use App\Support\Paiements\Paiements;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Commandes d'une offre de billets (reprises de Mondialito Sports).
 */
class CommandesRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'commandes';

    protected static ?string $title = 'Commandes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'paiements', 'codeVente', 'affilie'])->withCount(['billets as entres' => fn (Builder $query) => $query->where('statut', 'utilise')]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('client')->label('Client')->state(fn (CommandeBillet $record): string => $record->nomDuClient())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->where('client_nom', 'like', '%'.$search.'%')->orWhere('client_email', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))))->description(fn (CommandeBillet $record): string => collect([implode(', ', $record->titulaires), $record->client_telephone, $record->codeVente ? 'Code '.$record->codeVente->code : null, $record->affilie ? 'Par '.$record->affilie->nom : null])->filter()->implode(' · '))->wrap(),
                TextColumn::make('quantite')->label('Billets')->alignCenter(),
                TextColumn::make('entres')->label('Entrés')->alignCenter(),
                TextColumn::make('montant')->formatStateUsing(fn (int $state): string => $state === 0 ? 'Gratuit' : Paiement::francs($state))
                    ->description(fn (CommandeBillet $record): ?string => ($paiement = $this->paiement($record)) ? $paiement->reference.' · '.$paiement->statut->getLabel().($paiement->est_test ? ' (test)' : '') : null),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (CommandeBillet $record): string => $record->libelleStatut())
                    ->color(fn (string $state): string => ['payee' => 'success', 'en_attente' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->visibleFrom('md'),
            ])
            ->filters([SelectFilter::make('statut')->options(CommandeBillet::STATUTS)])
            ->recordActions([
                Action::make('annuler')->label('Annuler')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (CommandeBillet $record): bool => $record->statut !== 'annulee')
                    ->requiresConfirmation()
                    ->modalDescription('Les billets de cette commande ne passeront plus au contrôle et ses places sont libérées. Le remboursement se fait hors du site.')
                    ->schema(fn (CommandeBillet $record): array => $this->paiement($record)?->statut === StatutPaiement::Valide
                        ? [Toggle::make('rembourse')->label('J’ai déjà remboursé le client')->helperText('Le registre des ventes reçoit l’écriture inverse. Vous pourrez aussi le noter plus tard.')] : [])
                    ->action(function (CommandeBillet $record, array $data): void {
                        try {
                            Billetterie::annuler($record, auth()->user(), (bool) ($data['rembourse'] ?? false));
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                            return;
                        }

                        Notification::make()->success()->title('Commande annulée.')->send();
                    }),
                Action::make('rembourse')->label('Noter remboursé')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (CommandeBillet $record): bool => $record->statut === 'annulee' && $this->paiement($record)?->statut === StatutPaiement::Valide)
                    ->requiresConfirmation()->modalDescription('À confirmer seulement une fois l’argent rendu au client : le registre des ventes reçoit l’écriture inverse.')
                    ->action(function (CommandeBillet $record): void {
                        Paiements::noterRemboursement($this->paiement($record), auth()->user());
                        Notification::make()->success()->title('Remboursement noté dans le registre des ventes.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucune commande pour l’instant');
    }

    private function paiement(CommandeBillet $commande): ?Paiement
    {
        return $commande->paiements->sortByDesc('id')->first();
    }
}
