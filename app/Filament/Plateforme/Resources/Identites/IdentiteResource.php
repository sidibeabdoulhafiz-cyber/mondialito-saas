<?php

namespace App\Filament\Plateforme\Resources\Identites;

use App\Filament\Plateforme\Resources\Identites\Pages\ManageIdentites;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Scopes\ScopeOrganisation;
use App\Models\VerificationIdentite;
use App\Support\Ventes\Identite;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pièces d'identité à vérifier avant un premier retrait.
 */
class IdentiteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = VerificationIdentite::class;

    protected static ?string $slug = 'identites';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $navigationLabel = 'Identités';

    protected static ?string $modelLabel = 'identité';

    protected static ?int $navigationSort = 24;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(ScopeOrganisation::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'user']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case when statut = 'en_attente' then 0 else 1 end")->orderByDesc('id'))
            ->columns([
                TextColumn::make('nom')->weight('bold')->wrap()->searchable()->description(fn (VerificationIdentite $record): string => VerificationIdentite::PIECES[$record->piece]),
                TextColumn::make('organisation.nom')->label('Organisation')->wrap()->searchable()->description(fn (VerificationIdentite $record): string => $record->user->name),
                TextColumn::make('statut')->label('État')->badge()->formatStateUsing(fn (string $state): string => VerificationIdentite::STATUTS[$state])
                    ->color(fn (string $state): string => ['acceptee' => 'success', 'refusee' => 'danger'][$state] ?? 'warning')->description(fn (VerificationIdentite $record): string => ($record->decide_at ?? $record->created_at)->format('d/m/Y H:i')),
            ])
            ->filters([SelectFilter::make('statut')->label('État')->options(VerificationIdentite::STATUTS)])
            ->recordActions([
                Action::make('verifier')->label('Voir et accepter')->icon(Heroicon::OutlinedCheckBadge)->color('success')->visible(fn (VerificationIdentite $record): bool => $record->statut === 'en_attente')
                    ->modalDescription('Le nom et le visage doivent se lire. Les photos sont effacées après votre décision.')
                    ->schema([
                        TextEntry::make('nom')->label('Nom donné')->weight('bold'),
                        TextEntry::make('user.name')->label('Nom du compte'),
                        self::photo('recto', 'Côté visage'),
                        self::photo('verso', 'Autre côté'),
                    ])
                    ->modalSubmitActionLabel('Accepter')
                    ->action(function (VerificationIdentite $record): void {
                        Identite::decider($record, auth()->user(), true);
                        Notification::make()->success()->title('Identité acceptée.')->send();
                    }),
                Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')->visible(fn (VerificationIdentite $record): bool => $record->statut === 'en_attente')
                    ->schema([Textarea::make('motif')->label('Motif, envoyé à l’organisateur')->required()->maxLength(400)->rows(3)->placeholder('Ex. : la photo est floue, le nom ne se lit pas.')])
                    ->action(function (VerificationIdentite $record, array $data): void {
                        Identite::decider($record, auth()->user(), false, $data['motif']);
                        Notification::make()->success()->title('Pièce refusée.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucune pièce à vérifier');
    }

    private static function photo(string $face, string $libelle): ImageEntry
    {
        $adresse = fn (VerificationIdentite $record): string => route('identite.photo', ['verification' => $record->id, 'face' => $face]);

        return ImageEntry::make($face)->label($libelle)->visible(fn (VerificationIdentite $record): bool => $record->{$face} !== null)->state($adresse)->url($adresse, shouldOpenInNewTab: true)->imageHeight(320);
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = static::getEloquentQuery()->where('statut', 'en_attente')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageIdentites::route('/')];
    }
}
