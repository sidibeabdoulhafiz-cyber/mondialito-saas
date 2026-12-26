<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\RoleOrganisation;
use App\Filament\Support\Rubrique;
use App\Models\Membre;
use App\Models\Organisation;
use App\Support\Organisations\Staff as GestionDuStaff;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Staff de l'organisation : qui a accès à l'espace organisateur, et avec quel rôle.
 */
class Staff extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Staff';

    protected static ?int $navigationSort = 90;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && ($organisation->roleDe(Filament::auth()->user())?->estStaff() ?? false);
    }

    public function getSubheading(): ?string
    {
        return 'Administrateur : règle tout. Gestionnaire de match : programme et tient les feuilles de match. Contrôleur : consulte.';
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }

    private function peutGerer(): bool
    {
        return GestionDuStaff::peutGerer(Filament::auth()->user(), $this->organisation());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Membre::query()->with('user')
                ->where('organisation_id', $this->organisation()->getKey())
                ->whereIn('role', array_map(fn (RoleOrganisation $role): string => $role->value, RoleOrganisation::rolesStaff())))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('user.name')->label('Membre')->weight('bold')
                    ->description(fn (Membre $record): string => (string) $record->user?->email),
                TextColumn::make('role')->label('Rôle')->badge()
                    ->formatStateUsing(fn (RoleOrganisation $state): string => $state->libelle())
                    ->color(fn (RoleOrganisation $state): string => $state->peutAdministrer() ? 'primary' : 'gray'),
            ])
            ->recordActions([
                Action::make('changerRole')->label('Changer le rôle')->icon(Heroicon::OutlinedArrowsRightLeft)->iconButton()->color('gray')
                    ->visible(fn (Membre $record): bool => $this->modifiable($record))
                    ->fillForm(fn (Membre $record): array => ['role' => $record->role->value])
                    ->schema([Select::make('role')->label('Rôle')->required()->native(false)->options(GestionDuStaff::rolesAttribuables())])
                    ->action(function (Membre $record, array $data, Action $action): void {
                        $this->appliquer($action, fn () => GestionDuStaff::changerRole($this->organisation(), Filament::auth()->user(), $record, RoleOrganisation::from($data['role'])), 'Rôle changé.');
                    }),
                Action::make('retirer')->label('Retirer du staff')->icon(Heroicon::OutlinedUserMinus)->iconButton()->color('danger')
                    ->visible(fn (Membre $record): bool => $this->modifiable($record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Membre $record): string => $record->user?->name.' n’aura plus accès à l’espace organisateur. Son compte reste.')
                    ->action(function (Membre $record, Action $action): void {
                        $this->appliquer($action, fn () => GestionDuStaff::retirer($this->organisation(), Filament::auth()->user(), $record), 'Membre retiré du staff.');
                    }),
            ])
            ->paginated(false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ajouter')->label('Ajouter un membre')->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => $this->peutGerer())
                ->schema([
                    TextInput::make('email')->label('E-mail de son compte')->email()->required()
                        ->helperText('La personne doit déjà avoir un compte sur '.config('marque.nom').'.'),
                    Select::make('role')->label('Rôle')->required()->native(false)->options(GestionDuStaff::rolesAttribuables())
                        ->default(RoleOrganisation::GestionnaireMatch->value),
                ])
                ->modalSubmitActionLabel('Ajouter')
                ->action(function (array $data, Action $action): void {
                    $this->appliquer($action, fn () => GestionDuStaff::ajouter($this->organisation(), Filament::auth()->user(), $data['email'], RoleOrganisation::from($data['role'])),
                        'Membre ajouté au staff.');
                }),
        ];
    }

    private function modifiable(Membre $membre): bool
    {
        return $this->peutGerer() && $membre->role !== RoleOrganisation::Proprietaire
            && (int) $membre->user_id !== (int) Filament::auth()->id();
    }

    private function appliquer(Action $action, callable $traitement, string $succes): void
    {
        try {
            $traitement();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title($succes)->send();
    }
}
