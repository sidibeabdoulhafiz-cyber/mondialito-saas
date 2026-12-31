<?php

namespace App\Filament\Organisateur\Resources\Paiements;

use App\Enums\StatutPaiement;
use App\Filament\Organisateur\Resources\Paiements\Pages\ListPaiements;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\CompteEncaissement;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Support\Organisations\Staff;
use App\Support\Paiements\Paiements;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Paiements des clients (repris de Mondialito Sports : PaiementResource) : reçus Wave à comparer avec son compte Wave,
 * puis valider ou refuser ; argent reçu trop tard à rembourser.
 */
class PaiementResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Paiement::class;

    protected static ?string $slug = 'paiements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $modelLabel = 'paiement';

    protected static ?string $pluralModelLabel = 'paiements';

    protected static ?int $navigationSort = 63;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(auth()->user(), $organisation)
            && (Paiement::query()->exists() || CompteEncaissement::query()->whereNotNull('moyen')->exists());
    }

    public static function canCreate(): bool
    {
        return false;   // un paiement naît toujours d'un achat
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'payable', 'organisation']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case when statut = 'en_verification' or (est_tardif = 1 and statut = 'valide') then 0 else 1 end")->orderByDesc('id'))
            ->columns([
                TextColumn::make('reference')->label('Référence')->searchable()->weight('bold')->description(fn (Paiement $record): string => $record->created_at->format('d/m/Y H:i')),
                TextColumn::make('achat')->label('Achat')->state(fn (Paiement $record): string => $record->libelle())->wrap()->extraAttributes(['style' => 'min-width: 11rem'])
                    ->description(fn (Paiement $record): string => $record->nomDuClient().($record->user_id === null ? ' · sans compte' : '')),
                TextColumn::make('montant')->formatStateUsing(fn (Paiement $record): string => $record->montantAffiche())->alignEnd()
                    ->description(fn (Paiement $record): ?string => $record->est_test ? 'Test, aucun argent réel' : (CompteEncaissement::MOYENS[$record->passerelle] ?? null)),
                TextColumn::make('statut')->badge()->description(fn (Paiement $record): ?string => self::aRembourser($record) ? 'Reçu après l’annulation : à rembourser' : null),
                TextColumn::make('transaction_id')->label('Transaction')->searchable()->placeholder('-')->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutPaiement::class),
                SelectFilter::make('objet')->options(Paiement::OBJETS),
                Filter::make('a_rembourser')->label('À rembourser')->query(fn (Builder $query) => $query->where('est_tardif', true)->where('statut', StatutPaiement::Valide)),
            ])
            ->recordActions([
                self::actionVerifier(), self::actionRefuser(),
                Action::make('rembourse')->label('Noter remboursé')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (Paiement $record): bool => self::aRembourser($record))
                    ->requiresConfirmation()->modalDescription('À confirmer seulement une fois l’argent rendu au client : le registre des ventes reçoit l’écriture inverse.')
                    ->action(fn (Paiement $record) => self::appliquer(fn () => Paiements::noterRemboursement($record, auth()->user()), 'Remboursement noté.')),
            ])
            ->poll('60s')
            ->emptyStateHeading('Aucun paiement');
    }

    private static function actionVerifier(): Action
    {
        return Action::make('verifier')->label('Vérifier le reçu')->icon(Heroicon::OutlinedCheckBadge)->button()
            ->visible(fn (Paiement $record): bool => $record->statut === StatutPaiement::EnVerification)
            ->modalDescription(fn (Paiement $record): string => 'Ouvrez Wave Business et cherchez un paiement de '.$record->montantAffiche().' avec le numéro '.$record->transaction_id.'. Validez seulement s’il y est.')
            ->schema([
                TextEntry::make('transaction_id')->label('Numéro de transaction')->copyable()->weight('bold'),
                TextEntry::make('recu_le')->label('Payé le, selon le client')->dateTime('d/m/Y H:i')->placeholder('Non indiqué'),
                TextEntry::make('telephone')->label('Numéro du payeur')->placeholder('Non indiqué'),
                TextEntry::make('alertes')->label('À regarder de près')->color('warning')->visible(fn (Paiement $record): bool => filled($record->alertes)),
                ImageEntry::make('capture')->label('Reçu envoyé')->state(fn (Paiement $record): string => self::adresseDuRecu($record))
                    ->url(fn (Paiement $record): string => self::adresseDuRecu($record), shouldOpenInNewTab: true)->imageHeight(420),
            ])
            ->modalSubmitActionLabel('L’argent est arrivé : valider')
            ->action(fn (Paiement $record) => self::appliquer(fn () => Paiements::validerRecu($record, auth()->user()), 'Paiement validé.'));
    }

    private static function actionRefuser(): Action
    {
        return Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')->iconButton()
            ->visible(fn (Paiement $record): bool => $record->statut === StatutPaiement::EnVerification)
            ->schema([Textarea::make('motif')->label('Motif, envoyé au client')->required()->minLength(5)->maxLength(400)->rows(3)
                ->placeholder('Ex. : aucun paiement de ce montant avec ce numéro de transaction.')])
            ->action(fn (Paiement $record, array $data) => self::appliquer(fn () => Paiements::refuserRecu($record, auth()->user(), $data['motif']), 'Reçu refusé : le client peut en renvoyer un.'));
    }

    private static function adresseDuRecu(Paiement $paiement): string
    {
        return route('paiements.recu', ['organisation' => $paiement->organisation->slug, 'reference' => $paiement->reference]);
    }

    private static function aRembourser(Paiement $paiement): bool
    {
        return $paiement->est_tardif && $paiement->statut === StatutPaiement::Valide;
    }

    private static function appliquer(callable $traitement, string $succes): void
    {
        try {
            $traitement();
            Notification::make()->success()->title($succes)->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = Paiement::query()->where(fn (Builder $query) => $query->where('statut', StatutPaiement::EnVerification)
            ->orWhere(fn (Builder $query) => $query->where('est_tardif', true)->where('statut', StatutPaiement::Valide)))->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return ['index' => ListPaiements::route('/')];
    }
}
