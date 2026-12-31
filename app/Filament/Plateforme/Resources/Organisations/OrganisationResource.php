<?php

namespace App\Filament\Plateforme\Resources\Organisations;

use App\Enums\Fonction;
use App\Enums\NiveauOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\DomainePropre;
use App\Support\Organisations\Moderation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
                    ->description(fn (Organisation $record): ?string => $record->parraineePar ? 'Parrainée par '.$record->parraineePar->nom : null)->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('statut')->options(collect(StatutOrganisation::cases())
                    ->mapWithKeys(fn (StatutOrganisation $statut): array => [$statut->value => $statut->libelle()])->all()),
            ])
            ->recordActions([
                Action::make('valider')->label('Valider')->icon(Heroicon::OutlinedCheckBadge)->color('success')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::EnAttente)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Organisation $record): string => 'Les pages publiques de « '.$record->nom.' » seront visibles.'.($record->presentation ? ' Présentation : '.$record->presentation : ''))
                    ->action(function (Organisation $record): void {
                        Moderation::valider($record, auth()->user());
                        Notification::make()->success()->title('Organisation validée.')->send();
                    }),
                Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::EnAttente && $record->acces_refuse_at === null)
                    ->modalDescription(fn (Organisation $record): ?string => $record->presentation)
                    ->schema([Textarea::make('motif')->label('Que doit-elle compléter ?')->required()->maxLength(500)
                        ->helperText('Envoyé à l’organisateur, qui peut corriger et renvoyer sa demande.')])
                    ->action(function (Organisation $record, array $data): void {
                        DemandeAcces::refuser($record, auth()->user(), $data['motif']);
                        Notification::make()->success()->title('Demande refusée : l’organisateur est prévenu.')->send();
                    }),
                Action::make('verification')->label('Décider du niveau vérifié')->icon(Heroicon::OutlinedShieldCheck)->color('warning')->iconButton()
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
                Action::make('retirerNiveau')->label('Retirer le niveau vérifié')->icon(Heroicon::OutlinedShieldExclamation)->color('gray')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->estVerifiee())
                    ->schema([Textarea::make('motif')->label('Motif')->required()->maxLength(500)])
                    ->action(function (Organisation $record, array $data): void {
                        DemandeAcces::retirerLeNiveau($record, auth()->user(), $data['motif']);
                        Notification::make()->success()->title('Niveau vérifié retiré.')->send();
                    }),
                Action::make('activerDomaine')->label('Activer le domaine propre')->icon(Heroicon::OutlinedGlobeAlt)->color('warning')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->domaine !== null && $record->domaine_active_at === null && $record->aLaFonction(Fonction::MarqueBlanche))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Organisation $record): string => 'Vérifiez d’abord que '.$record->domaine.' pointe vers '.$record->slug.'.'.config('app.domaine').' et que son certificat HTTPS est prêt.')
                    ->action(function (Organisation $record): void {
                        DomainePropre::activer($record, auth()->user());
                        Notification::make()->success()->title('Domaine activé.')->send();
                    }),
                Action::make('suspendre')->label('Suspendre')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::Active)
                    ->schema([Textarea::make('motif')->label('Motif')->required()->maxLength(500)
                        ->helperText('Montré à l’équipe de la plateforme. La gestion ferme ; les pages publiques et l’historique restent consultables.')])
                    ->action(function (Organisation $record, array $data): void {
                        Moderation::suspendre($record, auth()->user(), $data['motif']);
                        Notification::make()->success()->title('Organisation suspendue.')->send();
                    }),
                Action::make('reactiver')->label('Réactiver')->icon(Heroicon::OutlinedArrowPath)->color('gray')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->statut === StatutOrganisation::Suspendue)
                    ->requiresConfirmation()
                    ->action(function (Organisation $record): void {
                        Moderation::reactiver($record, auth()->user());
                        Notification::make()->success()->title('Organisation réactivée.')->send();
                    }),
                Action::make('forfait')->label('Changer de forfait')->icon(Heroicon::OutlinedRectangleStack)->color('gray')->iconButton()
                    ->fillForm(fn (Organisation $record): array => ['forfait_id' => $record->forfait_id, 'offert' => $record->abonnement_offert_jusquau])
                    ->schema([Select::make('forfait_id')->label('Forfait')->native(false)->placeholder('Aucun (pilote, sans limite)')
                        ->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all()),
                        DatePicker::make('offert')->label('Abonnement offert jusqu’au')->helperText('Pour un organisateur pilote. Vide : l’abonnement est facturé.')])
                    ->action(function (Organisation $record, array $data): void {
                        Moderation::changerDeForfait($record, auth()->user(), filled($data['forfait_id']) ? Forfait::query()->findOrFail($data['forfait_id']) : null);
                        Moderation::offrirLAbonnement($record, auth()->user(), filled($data['offert'] ?? null) ? Carbon::parse($data['offert']) : null);
                        Notification::make()->success()->title('Forfait changé.')->send();
                    }),
                Action::make('voir')->label('Voir le site')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')->iconButton()
                    ->visible(fn (Organisation $record): bool => $record->statut->estVisibleDuPublic())
                    ->url(fn (Organisation $record): string => static::urlPublique($record), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOrganisations::route('/')];
    }
}
