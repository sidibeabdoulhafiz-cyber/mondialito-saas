<?php

namespace App\Filament\Organisateur\Concerns;

use App\Filament\Organisateur\Resources\Actualites\ActualiteResource;
use App\Filament\Organisateur\Resources\Annonces\AnnonceResource;
use App\Models\Actualite;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Tournois\AnnonceChangement;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Après une modification (tournoi, match), si une information utile au public a changé (date, heure, lieu…), une
 * fenêtre propose de créer une annonce déjà rédigée (repris de Mondialito Sports). Facultatif : « Non, passer ».
 */
trait ProposeAnnonce
{
    /**
     * Annonce préparée après l'enregistrement (titre, texte, dates, lien…).
     *
     * @var array<string, mixed>|null
     */
    public ?array $annoncePreparee = null;

    /** Match concerné (ULID), ou null pour le tournoi de la page. */
    public ?string $annonceRencontre = null;

    /**
     * @param  array<string, mixed>  $avant  valeurs des champs suivis avant l'enregistrement
     * @param  bool  $apresUneAction  appelé depuis une action : la fenêtre d'annonce prend sa place
     */
    public function proposerAnnonce(Tournoi|Rencontre $cible, array $avant, bool $apresUneAction = false): void
    {
        // Réservé aux administrateurs (dans Mondialito Sports : l'administration).
        if (! (Filament::getTenant()?->roleDe(auth()->user())?->peutAdministrer() && (ActualiteResource::canCreate() || AnnonceResource::canCreate()))) {
            return;
        }

        $this->annoncePreparee = AnnonceChangement::preparer($cible->fresh(), $avant);
        $this->annonceRencontre = $cible instanceof Rencontre ? $cible->ulid : null;

        if ($this->annoncePreparee) {
            $apresUneAction ? $this->replaceMountedAction('annoncerChangement') : $this->mountAction('annoncerChangement');
        }
    }

    public function annoncerChangementAction(): Action
    {
        return Action::make('annoncerChangement')->label('Créer une annonce')->icon(Heroicon::OutlinedMegaphone)->color('gray')
            ->visible(fn (): bool => (bool) $this->annoncePreparee)
            ->modalIcon(Heroicon::OutlinedMegaphone)
            ->modalHeading('Voulez-vous créer une annonce pour informer le public de cette modification ?')
            ->modalDescription('Tout est déjà rédigé : vérifiez le texte, puis validez.')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'type' => ActualiteResource::canCreate() ? 'actualite' : 'annonce',
                'titre' => $this->annoncePreparee['titre'] ?? '',
                'texte' => $this->annoncePreparee['texte'] ?? '',
                'statut' => 'publie',
            ])
            ->schema(fn (): array => [
                Text::make(new HtmlString('<span class="font-semibold">Concerne :</span> '.e($this->annoncePreparee['cible'] ?? '')
                    .(! empty($this->annoncePreparee['nouvelle']) ? '<br><span class="font-semibold">Ancienne date :</span> '.e($this->annoncePreparee['ancienne'] ?? 'aucune')
                        .'<br><span class="font-semibold">Nouvelle date :</span> '.e($this->annoncePreparee['nouvelle']) : ''))),
                Radio::make('type')->label('Publier comme')->inline()->required()
                    ->visible(fn (): bool => ActualiteResource::canCreate())->dehydratedWhenHidden()
                    ->options((ActualiteResource::canCreate() ? ['actualite' => 'Actualité (page Actualités)'] : []) + (AnnonceResource::canCreate() ? ['annonce' => 'Annonce (encart sur l’accueil et le tournoi)'] : [])),
                TextInput::make('titre')->label('Titre')->required()->maxLength(120),
                Textarea::make('texte')->label('Texte')->required()->rows(4)->maxLength(1000),
                Radio::make('statut')->label('Statut')->inline()->required()->options(['publie' => 'Publié', 'brouillon' => 'Brouillon']),
            ])
            ->modalSubmitActionLabel('Oui, créer l’annonce')
            ->modalCancelActionLabel('Non, passer')
            ->action(function (array $data): void {
                $cible = $this->annonceRencontre ? Rencontre::query()->where('ulid', $this->annonceRencontre)->firstOrFail() : $this->record->fresh();
                $cree = AnnonceChangement::creer($cible, $data, $this->annoncePreparee);
                $actualite = $cree instanceof Actualite;

                Notification::make()->success()
                    ->title(($actualite ? 'Actualité' : 'Annonce').' '.($data['statut'] === 'publie' ? 'publiée' : 'enregistrée en brouillon').'.')
                    ->actions([
                        Action::make('voir')->label($actualite ? 'Ouvrir l’actualité' : 'Ouvrir les annonces')
                            ->url($actualite ? ActualiteResource::getUrl('edit', ['record' => $cree]) : AnnonceResource::getUrl()),
                    ])->send();

                $this->annoncePreparee = null;
                $this->annonceRencontre = null;
            });
    }
}
