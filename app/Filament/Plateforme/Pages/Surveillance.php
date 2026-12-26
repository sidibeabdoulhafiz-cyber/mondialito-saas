<?php

namespace App\Filament\Plateforme\Pages;

use App\Filament\Support\Rubrique;
use App\Support\Exploitation\Alertes;
use App\Support\Exploitation\Surveillance as Controle;
use App\Support\Exploitation\Version;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * État du site, contrôlé à l'ouverture de la page et chaque minute par le serveur.
 */
class Surveillance extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Surveillance';

    protected static ?int $navigationSort = 91;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estSuperAdmin();
    }

    public function content(Schema $schema): Schema
    {
        $passage = Controle::dernierPassage();
        $regulier = $passage !== null && $passage->gt(now()->subMinutes(5));

        return $schema->components([
            $regulier
                ? Callout::make('Contrôle automatique en marche')->description('Dernier passage : '.$passage->format('d/m/Y à H:i').'. Vous êtes prévenu dès qu’un point tombe en panne.')->success()
                : Callout::make('Contrôle automatique arrêté')->description(($passage ? 'Dernier passage : '.$passage->format('d/m/Y à H:i').'. ' : 'Aucun passage. ').'Les tâches programmées du serveur ne tournent pas : ni rappels, ni sauvegarde, ni alerte.')->danger(),
            Grid::make(['default' => 1, 'md' => 2])->schema(array_map(
                fn (array $point): Callout => $point['ok'] ? Callout::make($point['nom'])->description($point['detail'])->success() : Callout::make($point['nom'])->description($point['detail'])->danger(),
                array_values(Controle::controler()),
            )),
            Text::make('Version en ligne : '.Version::code()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('essayer')->label('Essayer l’alerte')->color('gray')->requiresConfirmation()->modalDescription('Un message d’essai part vers les adresses et le numéro prévenus en cas de panne.')
                ->action(function (): void {
                    Alertes::envoyer('Essai d’alerte', ['Ceci est un essai : le site va bien.']);
                    Notification::make()->success()->title('Message d’essai envoyé.')->send();
                }),
        ];
    }
}
