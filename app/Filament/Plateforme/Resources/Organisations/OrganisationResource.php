<?php

namespace App\Filament\Plateforme\Resources\Organisations;

use App\Enums\Fonction;
use App\Enums\NiveauOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Plateforme\Resources\Organisations\Pages\VoirOrganisation;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\EquipesRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\FacturesRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\JournalRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\StaffRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\TournoisRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\VentesRelationManager;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Support\Organisations\Assistance;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\DomainePropre;
use App\Support\Organisations\Moderation;
use App\Support\Organisations\Staff;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use UnitEnum;

/**
 * Organisations de la plateforme : validation des nouvelles, suspension et réactivation (console plateforme).
 */
class OrganisationResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Organisation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $modelLabel = 'organisation';

    protected static ?string $pluralModelLabel = 'organisations';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $enAttente = Organisation::query()->where('statut', StatutOrganisation::EnAttente)->count();

        return $enAttente > 0 ? (string) $enAttente : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'À valider';
    }

    public static function urlPublique(Organisation $organisation): string
    {
        return route('organisation.accueil', ['organisation' => $organisation->slug]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Comptage direct en base : la console plateforme voit toutes les organisations, sans organisation courante.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['forfait', 'parraineePar'])->addSelect(['tournois_count' => DB::table('tournois')->selectRaw('count(*)')
                ->whereColumn('tournois.organisation_id', 'organisations.id')]))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("statut = 'en_attente' desc")->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable()
                    ->description(fn (Organisation $record): string => $record->slug.'.'.config('app.domaine')),
                TextColumn::make('proprietaire')->label('Propriétaire')
                    ->state(fn (Organisation $record): string => (string) Moderation::proprietaire($record)?->email)
                    ->description(fn (Organisation $record): ?string => $record->telephone)->visibleFrom('md'),
                TextColumn::make('forfait.nom')->label('Forfait')->placeholder('Pilote, sans limite')->badge()->color('gray'),
                TextColumn::make('tournois_count')->label('Tournois')->numeric()->visibleFrom('md'),
                TextColumn::make('statut')->badge()
                    ->formatStateUsing(fn (StatutOrganisation $state): string => $state->libelle())
                    ->color(fn (StatutOrganisation $state): string => match ($state) {
                        StatutOrganisation::EnAttente => 'warning',
                        StatutOrganisation::Active => 'success',
                        StatutOrganisation::Suspendue => 'danger',
                    })
                    ->description(fn (Organisation $record): ?string => $record->motif_suspension ?? ($record->acces_refuse_at ? 'Refusée : '.$record->acces_reponse : null)),
                TextColumn::make('niveau')->badge()
                    ->formatStateUsing(fn (NiveauOrganisation $state): string => $state->libelle())
                    ->color(fn (NiveauOrganisation $state): string => $state === NiveauOrganisation::Verifie ? 'success' : 'gray')
                    ->description(fn (Organisation $record): ?string => $record->verification_demandee_at ? 'Vérification demandée' : null),
                TextColumn::make('created_at')->label('Créée le')->dateTime('d/m/Y')
                    ->description(fn (Organisation $record): ?string => $record->parraineePar ? 'Parrainée par '.$record->parraineePar->nom : null)->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('statut')->options(collect(StatutOrganisation::cases())
                    ->mapWithKeys(fn (StatutOrganisation $statut): array => [$statut->value => $statut->libelle()])->all()),
            ])
            ->recordUrl(fn (Organisation $record): string => static::getUrl('voir', ['record' => $record]))
            ->recordActions([
                ...array_map(fn (Action $action): Action => $action->iconButton(), static::decisions()),
                ActionGroup::make(static::gestes()),
            ]);
    }

    /**
     * Ce qui attend une réponse de la plateforme.
     *
     * @return list<Action>
     */
    public static function decisions(): array
    {
        return [
            Action::make('valider')->label('Valider')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::EnAttente)
                ->requiresConfirmation()
                ->modalDescription(fn (Organisation $record): string => 'Les pages publiques de « '.$record->nom.' » seront visibles.'.($record->presentation ? ' Présentation : '.$record->presentation : ''))
                ->action(function (Organisation $record): void {
                    Moderation::valider($record, auth()->user());
                    Notification::make()->success()->title('Organisation validée.')->send();
                }),
            Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::EnAttente && $record->acces_refuse_at === null)
                ->modalDescription(fn (Organisation $record): ?string => $record->presentation)
                ->schema([Textarea::make('motif')->label('Que doit-elle compléter ?')->required()->maxLength(500)
                    ->helperText('Envoyé à l’organisateur, qui peut corriger et renvoyer sa demande.')])
                ->action(function (Organisation $record, array $data): void {
                    DemandeAcces::refuser($record, auth()->user(), $data['motif']);
                    Notification::make()->success()->title('Demande refusée : l’organisateur est prévenu.')->send();
                }),
            Action::make('verification')->label('Décider du niveau vérifié')->icon(Heroicon::OutlinedShieldCheck)->color('warning')
                ->visible(fn (Organisation $record): bool => $record->verification_demandee_at !== null)
                ->modalDescription(fn (Organisation $record): ?string => $record->verification_message)
                ->schema([
                    Radio::make('decision')->label('Décision')->required()->options(['oui' => 'Accorder le niveau vérifié', 'non' => 'Refuser']),
                    Textarea::make('reponse')->label('Réponse à l’organisateur')->maxLength(500)->requiredIf('decision', 'non')
                        ->validationMessages(['required_if' => 'Expliquez le refus.']),
                ])
                ->action(function (Organisation $record, array $data): void {
                    DemandeAcces::deciderLaVerification($record, auth()->user(), $data['decision'] === 'oui', $data['reponse'] ?? null);
                    Notification::make()->success()->title('Décision enregistrée : l’organisateur est prévenu.')->send();
                }),
            Action::make('activerDomaine')->label('Activer le domaine propre')->icon(Heroicon::OutlinedGlobeAlt)->color('warning')
                ->visible(fn (Organisation $record): bool => $record->domaine !== null && $record->domaine_active_at === null && $record->aLaFonction(Fonction::MarqueBlanche))
                ->requiresConfirmation()
                ->modalDescription(fn (Organisation $record): string => 'Vérifiez d’abord que '.$record->domaine.' pointe vers '.$record->slug.'.'.config('app.domaine').' et que son certificat HTTPS est prêt.')
                ->action(function (Organisation $record): void {
                    DomainePropre::activer($record, auth()->user());
                    Notification::make()->success()->title('Domaine activé.')->send();
                }),
        ];
    }

    /**
     * Ce que la plateforme peut changer à tout moment.
     *
     * @return list<Action>
     */
    public static function gestes(): array
    {
        return [
            Action::make('entrer')->label('Entrer dans son espace')->icon(Heroicon::OutlinedArrowRightEndOnRectangle)
                ->modalDescription('Vous agissez comme administrateur pendant '.Assistance::MINUTES.' minutes. Votre entrée et chaque modification s’inscrivent dans le journal que l’organisation consulte.')
                ->schema([Textarea::make('motif')->label('Pourquoi ?')->required()->maxLength(300)->placeholder('Il n’arrive pas à créer ses poules.')])
                ->modalSubmitActionLabel('Entrer')
                ->action(function (Organisation $record, array $data, Component $livewire): void {
                    Assistance::entrer($record, auth()->user(), $data['motif']);
                    $livewire->redirect(Filament::getPanel('organisateur')->getUrl($record));
                }),
            Action::make('acces')->label('Régler les accès')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->modalDescription(fn (Organisation $record): string => 'Pour cette organisation seulement. Vide : elle a ce que prévoit '.($record->forfait ? 'le forfait '.$record->forfait->nom : 'un compte pilote, donc tout').'.')
                ->fillForm(fn (Organisation $record): array => ['ouvertes' => array_keys($record->fonctions_forcees ?? [], true, true), 'fermees' => array_keys($record->fonctions_forcees ?? [], false, true)])
                ->schema([
                    Select::make('ouvertes')->label('Ouvrir en plus du forfait')->multiple()->native(false)->options(Fonction::options()),
                    Select::make('fermees')->label('Fermer')->multiple()->native(false)->options(Fonction::options())
                        ->helperText('Ce qui existe déjà est gardé : la fonction ne s’utilise plus, rien n’est effacé.'),
                ])
                ->action(fn (Organisation $record, array $data, Action $action) => static::appliquer($action, fn () => Moderation::reglerLesAcces($record, auth()->user(), $data['ouvertes'] ?? [], $data['fermees'] ?? []), 'Accès réglés.')),
            Action::make('forfait')->label('Changer de forfait')->icon(Heroicon::OutlinedRectangleStack)->color('gray')
                ->fillForm(fn (Organisation $record): array => ['forfait_id' => $record->forfait_id, 'offert' => $record->abonnement_offert_jusquau])
                ->schema([Select::make('forfait_id')->label('Forfait')->native(false)->placeholder('Aucun (pilote, sans limite)')
                    ->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all()),
                    DatePicker::make('offert')->label('Abonnement offert jusqu’au')->helperText('Pour un organisateur pilote. Vide : l’abonnement est facturé.')])
                ->action(function (Organisation $record, array $data): void {
                    Moderation::changerDeForfait($record, auth()->user(), filled($data['forfait_id']) ? Forfait::query()->findOrFail($data['forfait_id']) : null);
                    Moderation::offrirLAbonnement($record, auth()->user(), filled($data['offert'] ?? null) ? Carbon::parse($data['offert']) : null);
                    Notification::make()->success()->title('Forfait changé.')->send();
                }),
            Action::make('corriger')->label('Corriger la fiche')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->fillForm(fn (Organisation $record): array => $record->only(['nom', 'slug', 'email', 'telephone', 'ville', 'presentation', 'dans_annuaire']))
                ->schema([
                    TextInput::make('nom')->label('Nom')->required()->maxLength(120),
                    TextInput::make('slug')->label('Adresse')->suffix('.'.config('app.domaine'))->required()->minLength(3)->maxLength(40)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->rules([Rule::notIn(Organisation::SLUGS_RESERVES)])
                        ->unique(Organisation::class, 'slug', ignorable: fn (Organisation $record): Organisation => $record)
                        ->validationMessages(['regex' => 'Utilisez seulement des lettres minuscules, des chiffres et des tirets.', 'unique' => 'Cette adresse est déjà prise.', 'not_in' => 'Cette adresse est réservée.'])
                        ->helperText('Attention : la changer casse les liens et les QR codes déjà partagés.'),
                    TextInput::make('email')->label('E-mail de contact')->email()->maxLength(255),
                    TextInput::make('telephone')->label('Téléphone')->tel()->maxLength(30),
                    TextInput::make('ville')->label('Ville')->maxLength(80),
                    Textarea::make('presentation')->label('Présentation')->maxLength(1000)->rows(4),
                    Toggle::make('dans_annuaire')->label('Montrer ses tournois dans l’annuaire'),
                ])
                ->action(fn (Organisation $record, array $data, Action $action) => static::appliquer($action, fn () => Moderation::corriger($record, auth()->user(), $data), 'Fiche corrigée.')),
            Action::make('proprietaire')->label('Changer le propriétaire')->icon(Heroicon::OutlinedUserCircle)->color('gray')
                ->modalDescription('Le propriétaire signe le contrat et reçoit l’argent. L’actuel reste administrateur ; le nouveau devra faire vérifier son identité avant un retrait.')
                ->schema([TextInput::make('email')->label('E-mail du nouveau propriétaire')->email()->required()->helperText('Cette personne doit déjà avoir un compte.')])
                ->action(fn (Organisation $record, array $data, Action $action) => static::appliquer($action, fn () => Staff::changerDeProprietaire($record, auth()->user(), $data['email']), 'Propriétaire changé.')),
            Action::make('voir')->label('Voir le site')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn (Organisation $record): bool => $record->statut->estVisibleDuPublic())
                ->url(fn (Organisation $record): string => static::urlPublique($record), shouldOpenInNewTab: true),
            Action::make('retirerNiveau')->label('Retirer le niveau vérifié')->icon(Heroicon::OutlinedShieldExclamation)->color('gray')
                ->visible(fn (Organisation $record): bool => $record->estVerifiee())
                ->schema([Textarea::make('motif')->label('Motif')->required()->maxLength(500)])
                ->action(function (Organisation $record, array $data): void {
                    DemandeAcces::retirerLeNiveau($record, auth()->user(), $data['motif']);
                    Notification::make()->success()->title('Niveau vérifié retiré.')->send();
                }),
            Action::make('suspendre')->label('Suspendre')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::Active)
                ->schema([Textarea::make('motif')->label('Motif')->required()->maxLength(500)
                    ->helperText('Envoyé au propriétaire par e-mail. La gestion ferme ; les pages publiques et l’historique restent consultables.')])
                ->action(function (Organisation $record, array $data): void {
                    Moderation::suspendre($record, auth()->user(), $data['motif']);
                    Notification::make()->success()->title('Organisation suspendue.')->send();
                }),
            Action::make('reactiver')->label('Réactiver')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::Suspendue)
                ->requiresConfirmation()
                ->action(function (Organisation $record): void {
                    Moderation::reactiver($record, auth()->user());
                    Notification::make()->success()->title('Organisation réactivée.')->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageOrganisations::route('/'), 'voir' => VoirOrganisation::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [TournoisRelationManager::class, EquipesRelationManager::class, VentesRelationManager::class, FacturesRelationManager::class, StaffRelationManager::class, JournalRelationManager::class];
    }

    public static function appliquer(Action $action, callable $traitement, string $succes): void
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
