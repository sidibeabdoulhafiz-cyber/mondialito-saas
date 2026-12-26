<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\Fonction;
use App\Enums\StatutOrganisation;
use App\Filament\Support\Rubrique;
use App\Models\Organisation;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\DomainePropre;
use App\Support\Organisations\Parrainage;
use App\Support\Organisations\Staff as GestionDuStaff;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Accès de l'organisation à la plateforme : état de la demande, niveau, domaine propre et parrainage.
 */
class AccesEtVisibilite extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Accès et visibilité';

    protected static ?int $navigationSort = 91;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && GestionDuStaff::peutGerer(Filament::auth()->user(), $organisation);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->sectionAcces(), $this->sectionNiveau(), $this->sectionDomaine(), $this->sectionParrainage()]);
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

    private function sectionDomaine(): Section
    {
        $organisation = $this->organisation();
        $ouvert = $organisation->aLaFonction(Fonction::MarqueBlanche);

        return Section::make('Domaine propre')->key('domaine')
            ->description(match (true) {
                ! $ouvert => $organisation->messageFonctionFermee(Fonction::MarqueBlanche),
                $organisation->domaine === null => 'Servez vos pages publiques sur votre propre adresse, comme tournoi-exemple.ci.',
                $organisation->domaine_active_at !== null => 'Actif : vos pages répondent sur '.$organisation->domaine.'.',
                default => $organisation->domaine.' : chez votre vendeur de domaine, faites pointer l’adresse vers '.$organisation->slug.'.'.config('app.domaine').' (CNAME). La plateforme l’active ensuite.',
            })
            ->footerActions($ouvert ? [
                Action::make('domaine')->label($organisation->domaine ? 'Changer le domaine' : 'Ajouter mon domaine')
                    ->fillForm(['domaine' => $organisation->domaine])
                    ->schema([TextInput::make('domaine')->label('Domaine')->placeholder('tournoi-exemple.ci')->maxLength(190)->helperText('Laissez vide pour le retirer.')])
                    ->action(fn (array $data) => $this->appliquer(fn () => DomainePropre::demander($this->organisation(), Filament::auth()->user(), $data['domaine'] ?? null), 'Domaine enregistré.')),
            ] : []);
    }

    private function sectionParrainage(): Section
    {
        $organisation = $this->organisation();
        $nombre = $organisation->filleules()->count();

        return Section::make('Parrainer un organisateur')->key('parrainage')
            ->description('Partagez votre lien : les organisations créées avec lui vous sont rattachées. '.Parrainage::recompense().($nombre ? $nombre.' organisation(s) parrainée(s).' : 'Aucune pour l’instant.'))
            ->schema([Text::make(Parrainage::lien($organisation))->copyable()]);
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
