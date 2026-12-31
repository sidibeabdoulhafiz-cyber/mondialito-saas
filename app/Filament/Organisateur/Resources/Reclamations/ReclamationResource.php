<?php

namespace App\Filament\Organisateur\Resources\Reclamations;

use App\Filament\Organisateur\Resources\Reclamations\Pages\ListReclamations;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Organisation;
use App\Models\Reclamation;
use App\Support\Organisations\Staff;
use App\Support\Tournois\Reclamations;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Réclamations des présidents, traitées par les administrateurs de l'organisation.
 */
class ReclamationResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Reclamation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Equipes;

    protected static ?string $modelLabel = 'réclamation';

    protected static ?string $slug = 'reclamations';

    protected static ?int $navigationSort = 45;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(auth()->user(), $organisation);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $aTraiter = Reclamation::query()->where('statut', 'en_attente')->count();

        return $aTraiter > 0 ? (string) $aTraiter : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'rencontre.tournoi', 'equipe']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('equipe.nom')->label('Équipe')->weight('bold')
                    ->description(fn (Reclamation $record): string => $record->rencontre->affiche().' · '.$record->rencontre->score()),
                TextColumn::make('motif')->wrap()->description(fn (Reclamation $record): ?string => $record->reponse ? 'Réponse : '.$record->reponse : null),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (Reclamation $record): string => $record->libelleStatut())
                    ->color(fn (string $state): string => ['acceptee' => 'success', 'rejetee' => 'danger'][$state] ?? 'warning'),
                TextColumn::make('created_at')->label('Reçue le')->date('d/m/Y'),
            ])
            ->filters([SelectFilter::make('statut')->options(Reclamation::STATUTS)])
            ->recordActions([
                Action::make('repondre')->label('Répondre')->icon(Heroicon::OutlinedChatBubbleLeftRight)->button()
                    ->visible(fn (Reclamation $record): bool => $record->statut === 'en_attente')
                    ->modalDescription('Accepter ne change pas le résultat : corrigez-le ensuite sur le match.')
                    ->schema([
                        Radio::make('decision')->label('Décision')->required()->options(['oui' => 'Accepter', 'non' => 'Rejeter']),
                        Textarea::make('reponse')->label('Réponse au président')->required()->maxLength(1000)->rows(4),
                    ])
                    ->action(function (Reclamation $record, array $data): void {
                        try {
                            Reclamations::repondre($record, auth()->user(), $data['decision'] === 'oui', $data['reponse']);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                            return;
                        }

                        Notification::make()->success()->title('Réponse enregistrée : le président la voit dans son espace.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucune réclamation')
            ->emptyStateDescription('Les présidents contestent un match terminé depuis l’espace équipe.');
    }

    public static function getPages(): array
    {
        return ['index' => ListReclamations::route('/')];
    }
}
