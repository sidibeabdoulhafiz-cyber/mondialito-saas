<?php

namespace App\Filament\Organisateur\Resources\Affilies;

use App\Filament\Organisateur\Resources\Affilies\Pages\ManageAffilies;
use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Affilie;
use App\Models\Paiement;
use App\Support\Ventes\Affiliation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Affiliés : ils vendent les billets avec leur lien, contre une part de chaque vente.
 */
class AffilieResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Affilie::class;

    protected static ?string $slug = 'affilies';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $navigationParentItem = 'Billetterie';

    protected static ?string $navigationLabel = 'Affiliés';

    protected static ?string $modelLabel = 'affilié';

    protected static ?int $navigationSort = 62;

    public static function canViewAny(): bool
    {
        return OffreBilletResource::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny() && ! $record->commandes()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('nom')->required()->maxLength(120),
            TextInput::make('taux')->label('Sa part de chaque vente (%)')->numeric()->required()->minValue(1)->maxValue(80)->helperText('Un changement ne touche que les prochaines ventes.'),
            TextInput::make('email')->label('E-mail')->email()->maxLength(255)->helperText('Pour lui envoyer son lien.'),
            TextInput::make('telephone')->label('Téléphone')->tel()->maxLength(30),
            Toggle::make('est_actif')->label('Lien ouvert')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('organisation')->withCount(['gains as ventes' => fn (Builder $query) => $query->where('statut', '!=', 'annule')])
                ->withSum(['gains as du' => fn (Builder $query) => $query->where('statut', 'a_verser')], 'montant')
                ->withSum(['gains as verse' => fn (Builder $query) => $query->where('statut', 'verse')], 'montant'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable()->wrap()->description(fn (Affilie $record): string => Affiliation::taux($record).($record->est_actif ? '' : ' · lien arrêté')),
                TextColumn::make('ventes')->alignCenter(),
                TextColumn::make('du')->label('À lui verser')->numeric(thousandsSeparator: ' ')->suffix(' F')->default(0)->weight('bold'),
                TextColumn::make('verse')->label('Déjà versé')->numeric(thousandsSeparator: ' ')->suffix(' F')->default(0)->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('verser')->label('Noter versé')->icon(Heroicon::OutlinedBanknotes)->color('success')->visible(fn (Affilie $record): bool => (int) $record->du > 0)
                    ->requiresConfirmation()->modalDescription(fn (Affilie $record): string => 'À confirmer une fois '.Paiement::francs((int) $record->du).' envoyés à '.$record->nom.($record->telephone ? ' ('.$record->telephone.')' : '').'.')
                    // Montant affiché à l'ouverture : une vente arrivée entre-temps ne doit pas passer pour versée.
                    ->schema(fn (Affilie $record): array => [Hidden::make('du')->default((int) $record->du)])
                    ->action(function (Affilie $record, array $data): void {
                        Affiliation::noterVerse($record, auth()->user(), (int) $data['du'])
                            ? Notification::make()->success()->title('Gains notés versés.')->send()
                            : Notification::make()->warning()->title('Le montant vient de changer : vérifiez-le à nouveau.')->send();
                    }),
                ActionGroup::make([
                    Action::make('lien')->label('Voir son lien')->icon(Heroicon::OutlinedLink)->modalHeading('Lien à partager')->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                        ->schema(fn (Affilie $record): array => [TextInput::make('lien')->label('À partager avec le public')->default($record->lienDePartage())->readOnly()->copyable()]),
                    Action::make('envoyer')->label('Lui envoyer ses liens')->icon(Heroicon::OutlinedEnvelope)->visible(fn (Affilie $record): bool => filled($record->email))->requiresConfirmation()
                        ->action(fn (Affilie $record) => Affiliation::inviter($record)
                            ? Notification::make()->success()->title('Message envoyé.')->send() : Notification::make()->danger()->title('Le message n’est pas parti.')->send()),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Aucun affilié');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAffilies::route('/')];
    }
}
