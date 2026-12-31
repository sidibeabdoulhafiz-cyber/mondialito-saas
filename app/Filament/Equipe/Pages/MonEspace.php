<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\StatutDemandePresidence;
use App\Enums\StatutEquipe;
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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Accueil de l'espace d'un président dans une organisation.
 *
 * Ses équipes d'abord (prochain match, direct, dernier résultat), puis les tournois ouverts aux inscriptions. Un compte
 * sans rôle y inscrit directement sa première équipe ; s'il a été refusé, il passe par une demande à l'organisation.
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
        $tournoi = EquipeResource::canCreate()
            ? EquipeResource::tournoisOuverts()->firstWhere('ulid', request()->query('tournoi'))
            : null;

        // Bouton « Inscrire une équipe » de la page publique : le formulaire s'ouvre tout de suite.
        if ($tournoi) {
            $this->redirect(EquipeResource::getUrl('create', ['tournoi' => $tournoi->ulid]));
        }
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
        if (EquipeResource::canCreate()) {
            $equipes = $this->mesEquipes();

            return $schema->components([
                ...($equipes === [] ? [
                    Callout::make('Inscrivez votre équipe')
                        ->description('Choisissez un tournoi ci-dessous. '.$this->organisation()->nom.' valide ensuite votre inscription et vous recevez la réponse par e-mail.')
                        ->info(),
                ] : $equipes),
                ...$this->tournoisOuverts($equipes === []),
            ]);
        }

        if ($this->organisation()->roleDe(Filament::auth()->user()) !== null) {
            return $schema->components([
                Callout::make('Vous faites partie de l’équipe d’organisation')
                    ->description('Gérez les équipes de '.$this->organisation()->nom.' depuis l’espace organisateur.')
                    ->info(),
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
            ...($demande?->statut === StatutDemandePresidence::Refusee ? [
                Callout::make('Votre demande précédente a été refusée')
                    ->description($demande->reponse ?: 'Expliquez votre situation à l’organisation : une nouvelle demande vous permettra d’inscrire votre équipe.')
                    ->danger(),
            ] : []),
            Section::make('Faire une nouvelle demande')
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
        unset($this->cachedSchemas['content']);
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
     * Les équipes des tournois en préparation ou en cours : l'état de l'inscription et les matchs du moment.
     *
     * @return list<Component>
     */
    private function mesEquipes(): array
    {
        return EquipeResource::getEloquentQuery()
            ->whereHas('tournoi', fn ($query) => $query->whereIn('statut', [StatutTournoi::Ouvert, StatutTournoi::EnCours]))
            ->with('poule')->latest('id')->get()
            ->map(fn (Equipe $equipe): Component => Section::make($equipe->nom)
                ->description(collect([$equipe->tournoi->nom, $equipe->poule?->nom, $equipe->statut->getLabel()])->filter()->implode(' · '))
                ->schema(array_map(fn (string $ligne): Text => Text::make($ligne), EquipeResource::matchsDuMoment($equipe)))
                ->footerActions([
                    Action::make('voirEquipe'.$equipe->ulid)->label($equipe->statut === StatutEquipe::Inscrite ? 'Mon équipe et mes joueurs' : 'Voir mon inscription')
                        ->url(EquipeResource::getUrl('view', ['record' => $equipe])),
                ]))->all();
    }

    /**
     * @return list<Component>
     */
    private function tournoisOuverts(bool $direSilNyEnAPas): array
    {
        $tournois = EquipeResource::tournoisOuverts();

        if ($tournois->isEmpty()) {
            return ! $direSilNyEnAPas ? [] : [
                Section::make('Tournois ouverts')
                    ->description('Aucun tournoi n’a ses inscriptions ouvertes pour le moment.'),
            ];
        }

        return $tournois->map(function (Tournoi $tournoi): Component {
            $places = $tournoi->placesRestantes();
            $frais = (int) $tournoi->montant_inscription > 0
                ? number_format((int) $tournoi->montant_inscription, 0, ',', ' ').' F'
                : 'Gratuit';

            $description = collect([
                $tournoi->date_debut ? 'À partir du '.$tournoi->date_debut->translatedFormat('j F Y') : null,
                'Frais d’inscription : '.$frais,
                $places > 0 ? 'Places restantes : '.$places : 'Complet',
            ])->filter()->implode(' · ');

            return Section::make($tournoi->nom)
                ->description($description)
                ->footerActions([
                    Action::make('inscrire'.$tournoi->ulid)->label($places > 0 ? 'Inscrire une équipe' : 'Rejoindre la liste d’attente')
                        ->url(EquipeResource::getUrl('create', ['tournoi' => $tournoi->ulid])),
                ]);
        })->all();
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }

    private function derniereDemande(): ?DemandePresidence
    {
        return DemandePresidence::query()
            ->where('user_id', Filament::auth()->id())
            ->latest('id')
            ->first();
    }
}
