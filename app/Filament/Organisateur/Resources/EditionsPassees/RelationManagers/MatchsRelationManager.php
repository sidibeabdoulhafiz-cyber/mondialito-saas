<?php

namespace App\Filament\Organisateur\Resources\EditionsPassees\RelationManagers;

use App\Enums\TypeBut;
use App\Models\Rencontre;
use App\Support\Tournois\EditionsPassees;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;

/**
 * Matchs d'une édition passée, avec leurs buteurs et cartons (repris de Mondialito Sports).
 */
class MatchsRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'rencontres';

    protected static ?string $title = 'Matchs';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['equipeDomicile', 'equipeExterieur', 'poule', 'buts'])->reorder()
                ->orderByRaw("case phase when 'groupes' then 0 when 'barrage' then 1 else 2 end")->orderBy('tour')->orderBy('poule_id')->orderBy('id'))
            ->columns([
                TextColumn::make('phase')->label('Phase')->state(fn (Rencontre $record): string => $record->poule?->nom ?? $record->libellePhase()),
                TextColumn::make('affiche')->label('Match')->weight('bold')
                    ->state(fn (Rencontre $record): string => $record->equipeDomicile->nom.' '.($record->score_domicile ?? '?').' – '.($record->score_exterieur ?? '?').' '.$record->equipeExterieur->nom
                        .($record->tab_domicile !== null ? ' ('.$record->tab_domicile.'-'.$record->tab_exterieur.' tab)' : '')),
                TextColumn::make('buteurs')->label('Buteurs')->visibleFrom('md')
                    ->state(function (Rencontre $record): string {
                        [$domicile, $exterieur] = EditionsPassees::butsParCote($record);
                        $manque = max(0, (int) $record->score_domicile - $domicile) + max(0, (int) $record->score_exterieur - $exterieur);

                        return $manque ? $manque.' à saisir' : 'Complet';
                    })
                    ->badge()->color(fn (string $state): string => $state === 'Complet' ? 'success' : 'warning'),
                TextColumn::make('date_heure')->label('Date')->dateTime('d/m/Y H:i')->placeholder('—')->visibleFrom('lg'),
            ])
            ->recordActions([
                $this->actionEvenements(),
                DeleteAction::make()->iconButton()
                    ->before(fn (Rencontre $record) => EditionsPassees::evenements($record, [], [])),
            ])
            ->paginated(false)
            ->emptyStateHeading('Aucun match')
            ->emptyStateDescription('Ajoutez les matchs avec « Saisie rapide (texte) ».');
    }

    private function actionEvenements(): Action
    {
        $equipes = fn (Rencontre $record): array => [$record->equipe_domicile_id => $record->equipeDomicile->nom, $record->equipe_exterieur_id => $record->equipeExterieur->nom];

        return Action::make('evenements')->label('Buteurs')->link()->icon(Heroicon::OutlinedUserGroup)
            ->modalHeading(fn (Rencontre $record): string => $record->affiche())
            ->fillForm(fn (Rencontre $record): array => [
                'buts' => $record->buts()->with('joueur')->get()->map(fn ($but): array => [
                    'equipe_id' => $but->type === TypeBut::ContreSonCamp ? ($but->equipe_id === $record->equipe_domicile_id ? $record->equipe_exterieur_id : $record->equipe_domicile_id) : $but->equipe_id,
                    'joueur' => $but->joueur?->nomComplet(), 'minute' => $but->minute, 'type' => $but->type->value,
                ])->all(),
                'cartons' => $record->cartons()->with('joueur')->get()->map(fn ($carton): array => [
                    'equipe_id' => $carton->equipe_id, 'joueur' => $carton->joueur?->nomComplet(), 'minute' => $carton->minute, 'type' => $carton->type->value,
                ])->all(),
            ])
            ->schema(fn (Rencontre $record): array => [
                Repeater::make('buts')->label('Buts')->defaultItems(0)->addActionLabel('Ajouter un but')
                    ->schema([Grid::make(4)->schema([
                        Select::make('equipe_id')->label('Pour l’équipe')->options($equipes($record))->required(),
                        TextInput::make('joueur')->label('Buteur')->required()->maxLength(120),
                        TextInput::make('minute')->numeric()->minValue(1)->maxValue(150),
                        Select::make('type')->options(['normal' => 'Normal', 'penalty' => 'Penalty', 'csc' => 'Contre son camp'])->default('normal')->required(),
                    ])]),
                Repeater::make('cartons')->label('Cartons')->defaultItems(0)->addActionLabel('Ajouter un carton')
                    ->schema([Grid::make(4)->schema([
                        Select::make('equipe_id')->label('Équipe')->options($equipes($record))->required(),
                        TextInput::make('joueur')->required()->maxLength(120),
                        TextInput::make('minute')->numeric()->minValue(1)->maxValue(150),
                        Select::make('type')->label('Carton')->options(['jaune' => 'Jaune', 'jaune_rouge' => '2e jaune (rouge)', 'rouge' => 'Rouge'])->default('jaune')->required(),
                    ])]),
            ])
            ->action(function (array $data, Rencontre $record, Action $action): void {
                try {
                    EditionsPassees::evenements($record, array_values($data['buts'] ?? []), array_values($data['cartons'] ?? []));
                } catch (InvalidArgumentException $erreur) {
                    Notification::make()->danger()->title($erreur->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Buteurs enregistrés.')->send();
            });
    }
}
