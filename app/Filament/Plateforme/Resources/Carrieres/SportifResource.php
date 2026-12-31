<?php

namespace App\Filament\Plateforme\Resources\Carrieres;

use App\Filament\Plateforme\Resources\Carrieres\Pages\ManageSportifs;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Sportif;
use App\Support\Carrieres\Carrieres;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Carrières des sportifs (reprise de Mondialito Sports) : fusion d'un doublon, détachement d'une fiche.
 */
class SportifResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Sportif::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $modelLabel = 'carrière';

    protected static ?string $slug = 'carrieres';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('nom')
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect(['fiches' => DB::table('joueurs')->selectRaw('count(*)')->whereColumn('joueurs.sportif_id', 'sportifs.id')]))
            ->columns([
                TextColumn::make('nom')->weight('bold')->state(fn (Sportif $record): string => $record->nomComplet())->searchable(['nom', 'prenom'])->sortable()
                    ->description(fn (Sportif $record): string => implode(' · ', Carrieres::fiches($record))),
                TextColumn::make('date_naissance')->label('Naissance')->date('d/m/Y')->placeholder('-')->visibleFrom('md'),
                TextColumn::make('fiches')->label('Fiches')->alignCenter(),
            ])
            ->recordActions([
                Action::make('fusionner')->label('Fusionner un doublon')->icon(Heroicon::OutlinedArrowsPointingIn)->iconButton()
                    ->modalDescription('La carrière choisie rejoint celle-ci avec toutes ses fiches, puis disparaît. Refusé si les deux ont une fiche dans un même tournoi.')
                    ->schema([Select::make('doublon')->label('Carrière en double')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search, Sportif $record): array => Sportif::query()->whereKeyNot($record->id)
                            ->where(fn (Builder $query) => $query->where('nom', 'like', "%{$search}%")->orWhere('prenom', 'like', "%{$search}%"))->limit(30)->get()
                            ->mapWithKeys(fn (Sportif $sportif): array => [$sportif->id => $sportif->nomComplet().($sportif->date_naissance ? ' · '.$sportif->date_naissance->format('d/m/Y') : '').' · n° '.$sportif->id])->all())
                        ->getOptionLabelUsing(fn ($value): ?string => Sportif::query()->find($value)?->nomComplet())])
                    ->action(function (Sportif $record, array $data): void {
                        try {
                            Carrieres::fusionner($record, Sportif::query()->findOrFail($data['doublon']));
                            Notification::make()->success()->title('Carrières fusionnées.')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                        }
                    }),
                Action::make('detacher')->label('Détacher une fiche')->icon(Heroicon::OutlinedScissors)->color('gray')->iconButton()
                    ->visible(fn (Sportif $record): bool => (int) $record->fiches > 1)
                    ->modalDescription('La fiche choisie quitte cette carrière et reçoit la sienne (homonyme rattaché par erreur).')
                    ->schema([Select::make('joueur')->label('Fiche')->required()->options(fn (Sportif $record): array => Carrieres::fiches($record))])
                    ->action(function (array $data): void {
                        Carrieres::detacher((int) $data['joueur']);
                        Notification::make()->success()->title('Fiche détachée.')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSportifs::route('/')];
    }
}
