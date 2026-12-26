<?php

namespace App\Filament\Plateforme\Resources\Erreurs;

use App\Filament\Plateforme\Resources\Erreurs\Pages\ManageErreurs;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\ErreurApplication;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Erreurs du site, regroupées par endroit du code. Une erreur réglée qui revient se rouvre et prévient de nouveau.
 */
class ErreurResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = ErreurApplication::class;

    protected static ?string $slug = 'erreurs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBugAnt;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $modelLabel = 'erreur';

    protected static ?int $navigationSort = 92;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('derniere_at', 'desc')
            ->columns([
                TextColumn::make('message')->wrap()->searchable()->description(fn (ErreurApplication $record): string => class_basename($record->classe).' · '.$record->endroit),
                TextColumn::make('nombre')->label('Fois')->alignCenter()->sortable(),
                TextColumn::make('derniere_at')->label('Dernière')->dateTime('d/m/Y H:i')->sortable()->description(fn (ErreurApplication $record): ?string => $record->page)->wrap(),
            ])
            ->filters([TernaryFilter::make('resolue_at')->label('Réglées')->nullable()->default(false)])
            ->recordActions([
                Action::make('regler')->label('Réglée')->icon(Heroicon::OutlinedCheckCircle)->color('success')->visible(fn (ErreurApplication $record): bool => $record->resolue_at === null)
                    ->action(fn (ErreurApplication $record) => $record->forceFill(['resolue_at' => now()])->save()),
            ])
            ->emptyStateHeading('Aucune erreur');
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = ErreurApplication::query()->whereNull('resolue_at')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageErreurs::route('/')];
    }
}
