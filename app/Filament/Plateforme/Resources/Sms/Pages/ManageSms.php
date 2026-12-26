<?php

namespace App\Filament\Plateforme\Resources\Sms\Pages;

use App\Filament\Plateforme\Resources\Sms\SmsResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSms extends ManageRecords
{
    protected static string $resource = SmsResource::class;

    public function getSubheading(): ?string
    {
        return 'Les SMS à envoyer et le plafond du mois se choisissent dans « Réglages ».';
    }
}
