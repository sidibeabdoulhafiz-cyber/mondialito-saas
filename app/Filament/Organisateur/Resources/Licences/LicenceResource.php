<?php

namespace App\Filament\Organisateur\Resources\Licences;

use App\Enums\StatutLicence;
use App\Filament\Organisateur\Resources\Licences\Pages\ManageLicences;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Licence;
use App\Models\Tournoi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Licences des joueurs (reprises de Mondialito Sports) : créées pour les équipes inscrites, vérifiables en ligne.
 */
class LicenceResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Licence::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Equipes;

    protected static ?string $navigationParentItem = 'Équipes';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'licence';

    protected static ?string $pluralModelLabel = 'licences';

    public static function canCreate(): bool
    {
        return false;
    }

    private static function changer(string $nom, string $label, StatutLicence $statut, Heroicon $icone, string $couleur, string $fait): Action
    {
        return Action::make($nom)->label($label)->icon($icone)->color($couleur)
            ->visible(fn (Licence $record): bool => $record->statut !== $statut && auth()->user()->can('update', $record))
            ->action(function (Licence $record) use ($statut, $fait): void {
                $record->update(['statut' => $statut]);
                Notification::make()->success()->title('Licence '.$record->numero_licence.' '.$fait.'.')->send();
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('statut')->options(StatutLicence::class)->required()->native(false),
            DatePicker::make('expire_at')->label('Valable jusqu’au')->native(false)->displayFormat('d/m/Y'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['joueur', 'equipe', 'tournoi']))
            ->defaultSort('numero_licence')
            ->columns([
                TextColumn::make('joueur.nom')->label('Joueur')->weight('bold')
                    ->state(fn (Licence $record): string => $record->joueur?->nomComplet() ?? '-')
                    ->description(fn (Licence $record): string => $record->numero_licence.' · '.($record->equipe?->nom ?? '-'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('numero_licence', 'like', "%{$search}%")
                        ->orWhereHas('joueur', fn (Builder $joueur) => $joueur->where('nom', 'like', "%{$search}%")->orWhere('prenom', 'like', "%{$search}%"))),
                TextColumn::make('equipe.nom')->label('Équipe')->visibleFrom('md'),
                TextColumn::make('est_gratuit')->label('Origine')->formatStateUsing(fn (bool $state): string => $state ? 'Offerte' : 'Payée')->visibleFrom('md'),
                TextColumn::make('expire_at')->label('Expire le')->date('d/m/Y')->placeholder('-')->visibleFrom('md'),
                TextColumn::make('statut')->label('État')->badge(),
            ])
            ->filters([
                SelectFilter::make('tournoi_id')->label('Tournoi')->relationship('tournoi', 'nom'),
                SelectFilter::make('statut')->label('État')->options(StatutLicence::class),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir la carte')->icon(Heroicon::OutlinedEye)->color('gray')->iconButton()
                    ->url(fn (Licence $record): string => static::urlPublique($record), shouldOpenInNewTab: true),
                ActionGroup::make([
                    EditAction::make()->label('Modifier'),
                    static::changer('activer', 'Réactiver', StatutLicence::Active, Heroicon::OutlinedCheckCircle, 'success', 'réactivée'),
                    static::changer('suspendre', 'Suspendre', StatutLicence::Suspendue, Heroicon::OutlinedPauseCircle, 'warning', 'suspendue'),
                    static::changer('expirer', 'Marquer expirée', StatutLicence::Expiree, Heroicon::OutlinedClock, 'gray', 'expirée'),
                ]),
            ])
            ->emptyStateHeading('Aucune licence')
            ->emptyStateDescription('Utilisez « Créer les licences offertes » : chaque joueur des équipes inscrites reçoit la sienne.');
    }

    /**
     * Carte publique de la licence, sur l'espace public de l'organisation (lien du QR code).
     */
    public static function urlPublique(Licence $licence): string
    {
        return route('organisation.licence', ['organisation' => $licence->organisation->slug, 'numero' => $licence->numero_licence]);
    }

    /**
     * @return array<int|string, string>
     */
    public static function tournois(): array
    {
        return Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLicences::route('/'),
        ];
    }
}
