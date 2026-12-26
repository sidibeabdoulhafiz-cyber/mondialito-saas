<?php

namespace App\Filament\Plateforme\Resources\Sms;

use App\Filament\Plateforme\Resources\Sms\Pages\ManageSms;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Scopes\ScopeOrganisation;
use App\Models\SmsJournal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * SMS envoyés par le site, toutes organisations confondues.
 */
class SmsResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = SmsJournal::class;

    protected static ?string $slug = 'sms';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $navigationLabel = 'SMS';

    protected static ?string $modelLabel = 'SMS';

    protected static ?string $pluralModelLabel = 'SMS';

    protected static ?int $navigationSort = 80;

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
            ->modifyQueryUsing(fn (Builder $query) => $query->with('organisation'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->description(fn (SmsJournal $record): string => $record->destinataire),
                TextColumn::make('organisation.nom')->label('Organisation')->wrap()->searchable()->description(fn (SmsJournal $record): string => SmsJournal::OBJETS[$record->objet] ?? $record->objet),
                TextColumn::make('parties')->label('SMS comptés')->alignCenter(),
                TextColumn::make('statut')->label('État')->badge()->formatStateUsing(fn (SmsJournal $record): string => SmsJournal::STATUTS[$record->statut].($record->est_test ? ' (test)' : ''))
                    ->color(fn (string $state): string => ['envoye' => 'success', 'echec' => 'danger'][$state] ?? 'warning'),
            ])
            ->filters([SelectFilter::make('statut')->label('État')->options(SmsJournal::STATUTS), SelectFilter::make('objet')->label('Pour')->options(SmsJournal::OBJETS)])
            ->emptyStateHeading('Aucun SMS');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSms::route('/')];
    }
}
