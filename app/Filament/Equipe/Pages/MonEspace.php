<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\RoleOrganisation;
use App\Enums\StatutDemandePresidence;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\DemandePresidence;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Accueil de l'espace d'un président dans une organisation.
 *
 * Sans présidence : la demande à l'organisation, puis son suivi. Président accepté : les tournois
 * ouverts aux inscriptions et l'état de ses équipes.
 *
 * @property-read Schema $form
 */
class MonEspace extends Page
{
    protected static ?int $navigationSort = -2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Mon espace';

    protected static ?string $title = 'Mon espace';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('telephone')
                    ->label('Votre téléphone')
                    ->tel()
                    ->required()
                    ->regex('/^[0-9 +().-]{8,20}$/')
                    ->validationMessages([
                        'required' => 'Indiquez un numéro pour que l’organisation puisse vous joindre.',
                        'regex' => 'Numéro de téléphone invalide.',
                    ]),
                TextInput::make('equipe')
                    ->label('Votre équipe')
                    ->placeholder('Ex. : Lions de Kokumbo')
                    ->maxLength(60),
                Textarea::make('message')
                    ->label('Message à l’organisation (facultatif)')
                    ->rows(3)
                    ->maxLength(500),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        if ($this->estPresident()) {
            return $schema->components([
                Callout::make('Vous êtes président d’équipe chez '.$this->organisation()->nom)
                    ->description('Inscrivez vos équipes aux tournois ouverts. L’organisation valide chaque inscription.')
                    ->success(),
                ...$this->tournoisOuverts(),
            ]);
        }

        $demande = $this->derniereDemande();

        if ($demande?->statut === StatutDemandePresidence::EnAttente) {
            return $schema->components([
                Callout::make('Votre demande est en cours d’examen')
                    ->description($this->organisation()->nom.' vous confirmera dès qu’elle est acceptée. Vous pourrez alors inscrire votre équipe.')
                    ->info(),
            ]);
        }

        return $schema->components([
            Callout::make('Réservé aux présidents d’équipe')
                ->description('Seul le président d’une équipe peut l’inscrire. Faites la demande : '.$this->organisation()->nom.' la valide, puis vous pourrez inscrire votre équipe.')
                ->warning(),
            ...($demande?->statut === StatutDemandePresidence::Refusee ? [
                Callout::make('Votre demande précédente a été refusée')
                    ->description($demande->reponse ?: 'Vous pouvez en faire une nouvelle.')
                    ->danger(),
            ] : []),
            Section::make('Devenir président d’équipe')
                ->schema([$this->formulaireDeDemande()]),
        ]);
    }

    public function demander(): void
    {
        $donnees = $this->form->getState();

        try {
            DemandePresidence::deposer(Filament::auth()->user(), $donnees);
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Demande envoyée : l’organisation va l’examiner.')->send();
        $this->form->fill();
    }

    private function formulaireDeDemande(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('demander')
            ->footer([
                Actions::make([
                    Action::make('demander')->label('Envoyer ma demande')->submit('demander'),
                ]),
            ]);
    }

    /**
     * @return list<Component>
     */
    private function tournoisOuverts(): array
    {
        $tournois = Tournoi::query()
            ->where('statut', StatutTournoi::Ouvert)
            ->orderBy('date_debut')
            ->get();

        if ($tournois->isEmpty()) {
            return [
                Section::make('Tournois ouverts')
                    ->description('Aucun tournoi n’a ses inscriptions ouvertes pour le moment.'),
            ];
        }

        $mesEquipes = Equipe::query()
            ->where('president_id', Filament::auth()->id())
            ->whereIn('tournoi_id', $tournois->modelKeys())
            ->get()
            ->keyBy('tournoi_id');

        return $tournois->map(function (Tournoi $tournoi) use ($mesEquipes): Component {
            $equipe = $mesEquipes->get($tournoi->getKey());
            $places = $tournoi->placesRestantes();
            $frais = (int) $tournoi->montant_inscription > 0
                ? number_format((int) $tournoi->montant_inscription, 0, ',', ' ').' F'
                : 'Gratuit';

            $description = collect([
                $tournoi->date_debut ? 'À partir du '.$tournoi->date_debut->translatedFormat('j F Y') : null,
                'Frais d’inscription : '.$frais,
                $equipe ? 'Votre équipe : '.$equipe->nom.' ('.mb_strtolower($equipe->statut->getLabel()).')' : 'Places restantes : '.$places,
            ])->filter()->implode(' · ');

            return Section::make($tournoi->nom)
                ->description($description)
                ->footerActions([
                    $equipe
                        ? Action::make('voir'.$tournoi->ulid)->label('Voir mon équipe')->link()
                            ->url(EquipeResource::getUrl('view', ['record' => $equipe]))
                        : Action::make('inscrire'.$tournoi->ulid)->label($places > 0 ? 'Inscrire une équipe' : 'Complet')
                            ->disabled($places === 0)
                            ->url($places > 0 ? EquipeResource::getUrl('create', ['tournoi' => $tournoi->ulid]) : null),
                ]);
        })->all();
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }

    private function estPresident(): bool
    {
        return $this->organisation()->roleDe(Filament::auth()->user()) === RoleOrganisation::PresidentEquipe;
    }

    private function derniereDemande(): ?DemandePresidence
    {
        return DemandePresidence::query()
            ->where('user_id', Filament::auth()->id())
            ->latest('id')
            ->first();
    }
}
