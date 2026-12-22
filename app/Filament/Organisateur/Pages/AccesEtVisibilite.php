<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\StatutOrganisation;
use App\Models\Organisation;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\Staff as GestionDuStaff;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Accès de l'organisation à la plateforme : état de la demande et niveau.
 */
class AccesEtVisibilite extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $title = 'Accès et visibilité';

    protected static ?int $navigationSort = 91;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && GestionDuStaff::peutGerer(Filament::auth()->user(), $organisation);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->sectionAcces(), $this->sectionNiveau()]);
    }

    private function sectionAcces(): Section
    {
        $organisation = $this->organisation();
        $refusee = $organisation->statut === StatutOrganisation::EnAttente && $organisation->acces_refuse_at !== null;

        return Section::make('Accès : '.($refusee ? 'à compléter' : mb_strtolower($organisation->statut->libelle())))->key('acces')
            ->description(match (true) {
                $refusee => 'Réponse de la plateforme : '.$organisation->acces_reponse,
                $organisation->statut === StatutOrganisation::EnAttente => 'La plateforme examine votre demande. Vous pouvez déjà préparer vos tournois ; vos pages publiques ouvriront après validation.',
                default => 'Vos pages publiques sont en ligne : '.$organisation->slug.'.'.config('app.domaine'),
            })
            ->footerActions($refusee ? [
                Action::make('renvoyer')->label('Corriger et renvoyer ma demande')
                    ->fillForm(['presentation' => $organisation->presentation])
                    ->schema([Textarea::make('presentation')->label('Présentation')->required()->minLength(20)->maxLength(1000)->rows(5)])
                    ->action(fn (array $data) => $this->appliquer(fn () => DemandeAcces::renvoyer($this->organisation(), Filament::auth()->user(), $data['presentation']), 'Demande renvoyée.')),
            ] : []);
    }

    private function sectionNiveau(): Section
    {
        $organisation = $this->organisation();
        $peutDemander = $organisation->statut === StatutOrganisation::Active && ! $organisation->estVerifiee() && $organisation->verification_demandee_at === null;

        return Section::make('Niveau : '.mb_strtolower($organisation->niveau->libelle()))->key('niveau')
            ->description(match (true) {
                $organisation->estVerifiee() => 'Le badge « Organisateur vérifié » s’affiche sur vos pages publiques.',
                $organisation->verification_demandee_at !== null => 'Demande envoyée le '.$organisation->verification_demandee_at->translatedFormat('j F Y').' : la plateforme l’examine.',
                default => 'Le niveau vérifié rassure les équipes et le public. La plateforme contrôle votre identité avant de l’accorder.'
                    .($organisation->verification_reponse ? ' Dernière réponse : '.$organisation->verification_reponse : ''),
            })
            ->footerActions($peutDemander ? [
                Action::make('demanderVerification')->label('Demander le niveau vérifié')
                    ->schema([Textarea::make('message')->label('Qui êtes-vous, et comment vous joindre pour le contrôle ?')
                        ->helperText('N’envoyez pas de pièce d’identité ici : la plateforme vous contacte.')->required()->minLength(20)->maxLength(1000)->rows(4)])
                    ->action(fn (array $data) => $this->appliquer(fn () => DemandeAcces::demanderLaVerification($this->organisation(), Filament::auth()->user(), $data['message']), 'Demande envoyée.')),
            ] : []);
    }

    private function appliquer(callable $traitement, string $succes): void
    {
        try {
            $traitement();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title($succes)->send();
        $this->redirect(static::getUrl());
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }
}
