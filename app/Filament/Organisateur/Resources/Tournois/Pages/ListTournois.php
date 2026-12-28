<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Tournoi;
use App\Support\Paiements\Paiements;
use App\Support\Tournois\ModelesTournoi;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;

class ListTournois extends ListRecords
{
    protected static string $resource = TournoiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->assistantAction(),
            CreateAction::make()->label('Formulaire complet')->color('gray'),
        ];
    }

    /**
     * Assistant de création en 5 étapes (cahier des charges) : l'essentiel seulement, à partir d'un modèle prêt. Les
     * réglages avancés restent dans le formulaire complet, ouvert ensuite.
     */
    private function assistantAction(): Action
    {
        return Action::make('assistant')->label('Créer un tournoi')->modalHeading('Assistant de création')->icon(Heroicon::OutlinedSparkles)
            ->visible(fn (): bool => TournoiResource::canCreate())
            ->steps([
                Step::make('Modèle')->schema([
                    Radio::make('modele')->label('Quel tournoi organisez-vous ?')->required()
                        ->options(ModelesTournoi::options())->descriptions(ModelesTournoi::aides()),
                ]),
                Step::make('Présentation')->schema([
                    TextInput::make('nom')->label('Nom du tournoi')->required()->maxLength(120),
                    TextInput::make('lieu')->label('Lieu')->required()->maxLength(120),
                    Textarea::make('description')->label('Description')->maxLength(1000)->rows(3),
                ]),
                Step::make('Dates')->schema([
                    DatePicker::make('date_debut')->label('Début')->required()->native(false)->displayFormat('d/m/Y'),
                    DatePicker::make('date_fin')->label('Fin')->native(false)->displayFormat('d/m/Y')->afterOrEqual('date_debut'),
                ]),
                Step::make('Inscriptions')->schema([
                    TextInput::make('montant_inscription')->label('Frais par équipe (F CFA)')->numeric()->integer()->minValue(0)->default(0)->required()
                        ->rule(fn (): Closure => Paiements::reglePrix()),
                    TextInput::make('max_joueurs_equipe')->label('Joueurs par équipe, au plus')->numeric()->integer()->minValue(5)->maxValue(50),
                    Toggle::make('petite_finale')->label('Jouer un match pour la 3e place'),
                ]),
                Step::make('Vérification')->schema([
                    Text::make(fn (Get $get): string => ($get('nom') ?: 'Votre tournoi').' : '.(ModelesTournoi::options()[$get('modele')] ?? 'modèle à choisir')
                        .'. Il sera créé en brouillon, invisible du public. Vous pourrez encore tout modifier avant d’ouvrir les inscriptions.'),
                ]),
            ])
            ->modalSubmitActionLabel('Créer le brouillon')
            ->action(function (array $data): void {
                abort_unless(TournoiResource::canCreate(), 403);
                /** @var Tournoi $tournoi */
                $tournoi = ModelesTournoi::creer($data['modele'], $data);
                Notification::make()->success()->title('Brouillon créé : vérifiez-le, puis ouvrez les inscriptions.')->send();
                $this->redirect(TournoiResource::getUrl('edit', ['record' => $tournoi]));
            });
    }
}
