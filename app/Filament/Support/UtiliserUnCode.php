<?php

namespace App\Filament\Support;

use App\Support\Facturation\Avantages;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Saisie d'un code promo par un organisateur : dix essais par heure.
 */
final class UtiliserUnCode
{
    public static function action(): Action
    {
        return Action::make('code')->label('J’ai un code')->icon(Heroicon::OutlinedTicket)->color('gray')
            ->schema([TextInput::make('code')->label('Code promo')->required()->maxLength(30)])
            ->modalSubmitActionLabel('Utiliser')
            ->action(fn (array $data, Page $livewire) => self::essayer($livewire, $data['code']));
    }

    public static function essayer(Page $page, string $code): void
    {
        if (! self::peutEssayer()) {
            Notification::make()->danger()->title('Trop d’essais : réessayez dans une heure.')->send();

            return;
        }

        try {
            $avantage = Avantages::utiliserUnCode(Filament::getTenant(), Filament::auth()->user(), $code);
            Notification::make()->success()->title($avantage->type->decrire($avantage->valeur).'.')->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }

        $page->redirect($page::getUrl());
    }

    /**
     * Compte un essai ; faux quand la limite est atteinte.
     */
    public static function peutEssayer(): bool
    {
        return RateLimiter::attempt('code-promo:'.Filament::auth()->id(), 10, fn (): bool => true, 3600);
    }
}
