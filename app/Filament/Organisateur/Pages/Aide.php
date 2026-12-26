<?php

namespace App\Filament\Organisateur\Pages;

use App\Filament\Support\Rubrique;
use App\Models\DemandeSupport;
use App\Models\Organisation;
use App\Support\Organisations\DemandeAcces;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\RateLimiter;
use UnitEnum;

/**
 * Aide de la plateforme aux organisateurs (cahier des charges, support) : une question, une réponse ; WhatsApp pour
 * l'urgence le jour d'un match.
 */
class Aide extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Aide';

    protected static ?int $navigationSort = 95;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && ($organisation->roleDe(Filament::auth()->user())?->estStaff() ?? false);
    }

    public function getSubheading(): string
    {
        return 'Posez votre question : la réponse arrive ici et par e-mail.'.(config('facturation.whatsapp') ? ' Le jour d’un match, passez par WhatsApp.' : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => DemandeSupport::query()->with('user'))->defaultSort('id', 'desc')
            ->columns([
                Stack::make([
                    TextColumn::make('sujet')->weight('bold')->description(fn (DemandeSupport $record): string => $record->created_at->format('d/m/Y H:i').' · '.($record->user?->name ?? 'compte supprimé')),
                    TextColumn::make('message')->wrap(),
                    TextColumn::make('reponse')->wrap()->placeholder('En attente de réponse')->color(fn (DemandeSupport $record): ?string => $record->reponse ? 'success' : 'warning')
                        ->formatStateUsing(fn (string $state): string => 'Réponse : '.$state),
                ])->space(2),
            ])
            ->emptyStateHeading('Aucune question pour l’instant');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('whatsapp')->label('WhatsApp, urgence')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')->visible(filled(config('facturation.whatsapp')))
                ->url(fn (): string => 'https://wa.me/'.preg_replace('/\D/', '', (string) config('facturation.whatsapp')).'?text='.rawurlencode('Bonjour, '.Filament::getTenant()->nom.' : '), shouldOpenInNewTab: true),
            Action::make('demander')->label('Poser une question')->icon(Heroicon::OutlinedPencilSquare)
                ->schema([
                    TextInput::make('sujet')->label('Sujet')->required()->maxLength(150),
                    Textarea::make('message')->label('Votre question')->helperText('N’écrivez jamais de mot de passe ni de clé.')->required()->minLength(10)->maxLength(3000)->rows(6),
                    Toggle::make('urgente')->label('Un match est bloqué maintenant'),
                ])
                ->modalSubmitActionLabel('Envoyer')
                ->action(function (array $data): void {
                    $cle = 'support:'.Filament::auth()->id();

                    if (RateLimiter::tooManyAttempts($cle, 5)) {
                        Notification::make()->danger()->title('Trop de questions à la fois : réessayez dans une heure.')->send();

                        return;
                    }

                    RateLimiter::hit($cle, 3600);
                    $demande = new DemandeSupport($data);
                    $demande->forceFill(['user_id' => Filament::auth()->id()])->save();
                    DemandeAcces::prevenirLaPlateforme(($demande->urgente ? 'URGENT · ' : '').'Question : '.$demande->sujet, [Filament::getTenant()->nom.' écrit :', $demande->message], '/plateforme/demandes-support');
                    Notification::make()->success()->title('Question envoyée.')->send();
                }),
        ];
    }
}
