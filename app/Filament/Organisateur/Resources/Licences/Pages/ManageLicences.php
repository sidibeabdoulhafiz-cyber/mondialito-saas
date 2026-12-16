<?php

namespace App\Filament\Organisateur\Resources\Licences\Pages;

use App\Filament\Organisateur\Resources\Licences\LicenceResource;
use App\Models\Licence;
use App\Models\Tournoi;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageLicences extends ManageRecords
{
    protected static string $resource = LicenceResource::class;

    public function getSubheading(): ?string
    {
        return 'Licences offertes aux joueurs des équipes inscrites (nombre réglé dans le tournoi). Chaque licence se vérifie en ligne par son QR code.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generer')->label('Créer les licences offertes')->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => auth()->user()->can('create', Licence::class))
                ->modalDescription('Chaque équipe inscrite reçoit ses licences offertes (nombre réglé dans le tournoi), pour ses joueurs actifs sans licence.')
                ->schema([Select::make('tournoi')->label('Tournoi')->required()->native(false)->options(fn (): array => LicenceResource::tournois())])
                ->modalSubmitActionLabel('Créer')
                ->action(function (array $data): void {
                    $creees = Licence::genererPourTournoi(Tournoi::query()->findOrFail($data['tournoi']));
                    $creees
                        ? Notification::make()->success()->title($creees.' licence'.($creees > 1 ? 's créées' : ' créée').'.')->send()
                        : Notification::make()->warning()->title('Tous les joueurs des équipes inscrites ont déjà leur licence.')->send();
                }),
        ];
    }
}
