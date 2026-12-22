<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\Reclamation;
use App\Models\Rencontre;
use App\Support\Tournois\Reclamations as GestionDesReclamations;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Réclamations d'un président d'équipe sur ses matchs terminés, et réponses de l'organisation.
 */
class Reclamations extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $title = 'Réclamations';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && $organisation->roleDe(Filament::auth()->user()) === RoleOrganisation::PresidentEquipe;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reclamer')->label('Contester un match')
                ->schema([
                    Select::make('rencontre_id')->label('Match')->required()->native(false)
                        ->options(fn (): array => GestionDesReclamations::matchsContestables(Filament::auth()->user())
                            ->mapWithKeys(fn (Rencontre $match): array => [$match->id => $match->affiche().' · '.$match->score()])->all()),
                    Textarea::make('motif')->label('Que contestez-vous, et pourquoi ?')->required()->minLength(20)->maxLength(1000)->rows(5),
                ])
                ->modalSubmitActionLabel('Envoyer')
                ->action(function (array $data): void {
                    try {
                        GestionDesReclamations::deposer(Filament::auth()->user(), (int) $data['rencontre_id'], $data['motif']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                        return;
                    }

                    Notification::make()->success()->title('Réclamation envoyée : la réponse s’affichera ici.')->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $reclamations = Reclamation::query()->where('user_id', Filament::auth()->id())->with(['rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->latest('id')->get();

        if ($reclamations->isEmpty()) {
            return $schema->components([Callout::make('Aucune réclamation')->description('Vous pouvez contester un match terminé de votre équipe. L’organisation vous répond ici.')->info()]);
        }

        return $schema->components($reclamations->map(fn (Reclamation $reclamation): Section => Section::make($reclamation->rencontre->affiche())
            ->description($reclamation->libelleStatut().' · envoyée le '.$reclamation->created_at->translatedFormat('j F Y'))
            ->schema(array_values(array_filter([
                Text::make($reclamation->motif),
                $reclamation->reponse ? Text::make('Réponse : '.$reclamation->reponse) : null,
            ]))))->all());
    }
}
