<?php

namespace App\Filament\Organisateur\Resources\NotificationsPush\Pages;

use App\Filament\Organisateur\Resources\NotificationsPush\NotificationPushResource;
use App\Models\AbonnementPush;
use App\Support\Push\Notificateur;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ManageNotificationsPush extends ManageRecords
{
    protected static string $resource = NotificationPushResource::class;

    public function getSubheading(): ?string
    {
        $nombre = NotificationPushResource::abonnes();

        return $nombre.' navigateur'.($nombre > 1 ? 's' : '').' abonné'.($nombre > 1 ? 's' : '').' aux alertes de votre site.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('envoyer')->label('Envoyer une alerte')->icon(Heroicon::OutlinedPaperAirplane)
                ->disabled(fn (): bool => ! app(Notificateur::class)->estPret())
                ->tooltip(fn (): ?string => app(Notificateur::class)->estPret() ? null : 'Les clés des alertes de la plateforme ne sont pas encore créées.')
                ->schema([
                    TextInput::make('titre')->required()->maxLength(117),
                    Textarea::make('corps')->label('Message')->required()->rows(3)->maxLength(297),
                    TextInput::make('url')->label('Page ouverte au clic')->placeholder('/tournois/…')->maxLength(500)
                        ->rule('regex:#^/[^/]#')->validationMessages(['regex' => 'Indiquez une page de votre site, commençant par « / ».']),
                    Select::make('cible')->label('Destinataires')->required()->default('tous')->native(false)->live()
                        ->options(['tous' => 'Tous les abonnés', 'theme' => 'Abonnés à un sujet', 'tournoi' => 'Qui suit un tournoi']),
                    Select::make('theme')->label('Sujet')->options(AbonnementPush::themes())->native(false)
                        ->visible(fn (Get $get): bool => $get('cible') === 'theme')->required(fn (Get $get): bool => $get('cible') === 'theme'),
                    Select::make('cible_tournoi_id')->label('Tournoi')->options(fn (): array => NotificationPushResource::optionsTournois())->native(false)
                        ->visible(fn (Get $get): bool => $get('cible') === 'tournoi')->required(fn (Get $get): bool => $get('cible') === 'tournoi'),
                ])
                ->action(function (array $data, Notificateur $notificateur): void {
                    $donnees = array_filter($data, fn ($valeur): bool => $valeur !== null && $valeur !== '') + ['declencheur' => 'manuel', 'envoye_par' => auth()->id()];
                    $nombre = $notificateur->compter($donnees);
                    $notificateur->programmer($donnees);
                    Notification::make()->success()->title('Alerte en cours d’envoi à '.$nombre.' navigateur'.($nombre > 1 ? 's' : '').'.')->send();
                }),
        ];
    }
}
