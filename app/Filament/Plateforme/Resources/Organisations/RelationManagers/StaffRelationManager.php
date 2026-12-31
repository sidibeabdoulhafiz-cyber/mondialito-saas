<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Enums\RoleOrganisation;
use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Models\Membre;
use App\Support\Organisations\Staff;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaffRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'adhesions';

    protected static ?string $title = 'Staff';

    public function table(Table $table): Table
    {
        $role = fn (): Select => Select::make('role')->label('Rôle')->required()->native(false)->options(Staff::rolesAttribuables());

        return $this->liste($table, fn (Builder $query) => $query->with('user')->whereIn('role', array_map(fn (RoleOrganisation $role): string => $role->value, RoleOrganisation::rolesStaff())))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('user.name')->label('Membre')->weight('bold')->description(fn (Membre $record): string => (string) $record->user?->email),
                TextColumn::make('role')->label('Rôle')->badge()
                    ->formatStateUsing(fn (RoleOrganisation $state): string => $state->libelle())
                    ->color(fn (RoleOrganisation $state): string => $state->peutAdministrer() ? 'primary' : 'gray'),
                TextColumn::make('user.bloque_at')->label('Compte')->badge()->color('danger')->formatStateUsing(fn (): string => 'Bloqué')->placeholder('Actif'),
            ])
            ->headerActions([
                Action::make('ajouter')->label('Ajouter un membre')->icon(Heroicon::OutlinedUserPlus)
                    ->schema([TextInput::make('email')->label('E-mail de son compte')->email()->required(), $role()])
                    ->action(fn (array $data, Action $action) => OrganisationResource::appliquer($action,
                        fn () => Staff::ajouter($this->getOwnerRecord(), auth()->user(), $data['email'], RoleOrganisation::from($data['role'])), 'Membre ajouté au staff.')),
            ])
            ->recordActions([
                Action::make('changerRole')->label('Changer le rôle')->icon(Heroicon::OutlinedArrowsRightLeft)->iconButton()->color('gray')
                    ->visible(fn (Membre $record): bool => $record->role !== RoleOrganisation::Proprietaire)
                    ->fillForm(fn (Membre $record): array => ['role' => $record->role->value])
                    ->schema([$role()])
                    ->action(fn (Membre $record, array $data, Action $action) => OrganisationResource::appliquer($action,
                        fn () => Staff::changerRole($this->getOwnerRecord(), auth()->user(), $record, RoleOrganisation::from($data['role'])), 'Rôle changé.')),
                Action::make('retirer')->label('Retirer du staff')->icon(Heroicon::OutlinedUserMinus)->iconButton()->color('danger')
                    ->visible(fn (Membre $record): bool => $record->role !== RoleOrganisation::Proprietaire)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Membre $record): string => $record->user?->name.' n’aura plus accès à l’espace organisateur. Son compte reste.')
                    ->action(fn (Membre $record, Action $action) => OrganisationResource::appliquer($action,
                        fn () => Staff::retirer($this->getOwnerRecord(), auth()->user(), $record), 'Membre retiré du staff.')),
            ]);
    }
}
