<?php

namespace App\Filament\Organisateur\Resources\EmailsJournal;

use App\Filament\Organisateur\Resources\EmailsJournal\Pages\ListEmailsJournal;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\EmailJournal;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Journal des e-mails de l'organisation (repris de Mondialito Sports) : consultation seulement.
 */
class EmailJournalResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = EmailJournal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $navigationParentItem = 'Journal des actions';

    protected static ?string $navigationLabel = 'Journal des e-mails';

    protected static ?string $modelLabel = 'e-mail';

    protected static ?string $pluralModelLabel = 'journal des e-mails';

    protected static ?string $slug = 'journal-des-emails';

    protected static ?int $navigationSort = 99;

    public static function canViewAny(): bool
    {
        return Filament::getTenant()?->roleDe(auth()->user())?->peutAdministrer() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('destinataire')->weight('bold')->searchable()
                    ->description(fn (EmailJournal $record): ?string => $record->sujet),
                TextColumn::make('statut')->label('État')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'echec' ? 'Échec' : 'Envoyé')
                    ->color(fn (string $state): string => $state === 'echec' ? 'danger' : 'success')
                    ->description(fn (EmailJournal $record): ?string => $record->erreur ? mb_strimwidth($record->erreur, 0, 120, '…') : null),
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->visibleFrom('md'),
            ])
            ->filters([SelectFilter::make('statut')->label('État')->options(['envoye' => 'Envoyé', 'echec' => 'Échec'])])
            ->emptyStateHeading('Aucun e-mail envoyé');
    }

    public static function getPages(): array
    {
        return ['index' => ListEmailsJournal::route('/')];
    }
}
