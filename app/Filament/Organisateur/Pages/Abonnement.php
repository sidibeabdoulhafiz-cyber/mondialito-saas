<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\RoleOrganisation;
use App\Filament\Support\Rubrique;
use App\Models\Avantage;
use App\Models\Contrat;
use App\Models\DemandeSupport;
use App\Models\Facture;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\RegleCommission;
use App\Support\Facturation\Avantages;
use App\Support\Facturation\Facturation;
use App\Support\Facturation\SignatureDuContrat;
use App\Support\Organisations\DemandeAcces;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Forfait de l'organisation, contrat à signer et factures.
 */
class Abonnement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Abonnement';

    protected static ?int $navigationSort = 92;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Facturation::peutPayer(Filament::auth()->user(), $organisation);
    }

    public function content(Schema $schema): Schema
    {
        $organisation = $this->organisation();
        $forfait = $organisation->forfait;
        $commission = RegleCommission::tauxPour($organisation);

        return $schema->components([
            Section::make('Forfait : '.($forfait?->nom ?? 'pilote, sans limite'))
                ->description(implode(' ', array_filter([
                    $forfait ? $forfait->prixAffiche().'.' : null,
                    'Commission sur vos ventes en ligne : '.RegleCommission::pourcent($commission).'.',
                    Facturation::prochaineFacture($organisation),
                ]))),
            ...$this->sectionAvantages(),
            $this->sectionForfaits(),
            ...$this->sectionContrat(),
            Section::make('Factures')->schema([EmbeddedTable::make()]),
        ]);
    }

    /**
     * Codes promo et récompenses de parrainage reçus.
     *
     * @return list<Section>
     */
    private function sectionAvantages(): array
    {
        $avantages = Avantage::query()->latest('id')->limit(20)->get();

        return $avantages->isEmpty() ? [] : [
            Section::make('Vos avantages')->schema($avantages->map(fn (Avantage $avantage): Text => Text::make($avantage->libelle.' : '.$avantage->type->decrire($avantage->valeur)
                .($avantage->utilise_at ? ' (utilisé)' : ''))->color($avantage->utilise_at ? 'gray' : 'success'))->all()),
        ];
    }

    private function sectionForfaits(): Section
    {
        $actuel = $this->organisation()->forfait;

        return Section::make('Les forfaits')->key('forfaits')->columns(['default' => 1, 'lg' => 3])
            ->schema(Forfait::query()->where('est_visible', true)->orderBy('ordre')->get()->map(fn (Forfait $forfait): Section => Section::make($forfait->nom)->key('forfait-'.$forfait->id)
                ->description($forfait->prixAffiche().($forfait->is($actuel) ? ' · votre forfait' : ''))->icon($forfait->mis_en_avant ? Heroicon::OutlinedStar : null)
                ->schema(array_map(Text::make(...), [...array_filter([$forfait->description]), ...array_map(fn (string $avantage): string => '✓ '.$avantage, $forfait->avantages ?? [])]))
                ->footerActions($forfait->is($actuel) || $forfait->prix === 0 ? [] : [
                    Action::make('demander'.$forfait->id)->label('Demander ce forfait')->requiresConfirmation()
                        ->modalDescription('Nous vous répondons pour l’activer. Rien n’est facturé avant.')
                        ->action(function () use ($forfait): void {
                            $sujet = 'Demande du forfait '.$forfait->nom;

                            if (! DemandeSupport::query()->where('sujet', $sujet)->whereNull('repondue_at')->exists()) {
                                $demande = new DemandeSupport(['sujet' => $sujet, 'message' => 'Je souhaite passer au forfait '.$forfait->nom.' ('.$forfait->prixAffiche().').']);
                                $demande->forceFill(['user_id' => Filament::auth()->id()])->save();
                                DemandeAcces::prevenirLaPlateforme($sujet, [$this->organisation()->nom.' demande le forfait '.$forfait->nom.'.'], '/plateforme/demandes-support');
                            }

                            Notification::make()->success()->title('Demande envoyée.')->send();
                        }),
                ]))->all());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('code')->label('J’ai un code')->icon(Heroicon::OutlinedTicket)->color('gray')
                ->schema([TextInput::make('code')->label('Code promo')->required()->maxLength(30)])
                ->modalSubmitActionLabel('Utiliser')
                ->action(function (array $data): void {
                    $cle = 'code-promo:'.Filament::auth()->id();

                    if (RateLimiter::tooManyAttempts($cle, 10)) {
                        Notification::make()->danger()->title('Trop d’essais : réessayez dans une heure.')->send();

                        return;
                    }

                    RateLimiter::hit($cle, 3600);

                    try {
                        $avantage = Avantages::utiliserUnCode($this->organisation(), Filament::auth()->user(), $data['code']);
                        Notification::make()->success()->title($avantage->type->decrire($avantage->valeur).'.')->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    }

                    $this->redirect(static::getUrl());
                }),
        ];
    }

    /**
     * @return list<Section>
     */
    private function sectionContrat(): array
    {
        $contrat = Contrat::enVigueur();

        if (! $contrat) {
            return [];
        }

        $signature = SignatureDuContrat::de($this->organisation(), $contrat);
        $proprietaire = $this->organisation()->roleDe(Filament::auth()->user()) === RoleOrganisation::Proprietaire;

        return [
            Section::make('Contrat organisateur, version '.$contrat->version)->key('contrat')->collapsible()->collapsed($signature !== null)
                ->description($signature
                    ? 'Signé par '.$signature->nom.' ('.$signature->qualite.') le '.$signature->signe_at->translatedFormat('j F Y à H\hi').'.'
                    : ($proprietaire ? 'À lire et à signer avant de régler votre encaissement.' : 'Le propriétaire de l’organisation doit le signer.'))
                ->schema([TextEntry::make('texte')->hiddenLabel()->state($contrat->html())->html()->prose()])
                ->footerActions($signature || ! $proprietaire ? [] : [
                    Action::make('signer')->label('Signer le contrat')
                        ->fillForm(['nom' => Filament::auth()->user()->name])
                        ->schema([
                            TextInput::make('nom')->label('Votre nom complet')->required()->minLength(3)->maxLength(120),
                            TextInput::make('qualite')->label('Votre rôle dans l’organisation')->placeholder('Président de l’association')->required()->maxLength(120),
                            Checkbox::make('accord')->label('J’ai lu ce contrat, je l’accepte et j’ai le pouvoir d’engager l’organisation.')->accepted(),
                        ])
                        ->modalSubmitActionLabel('Je signe')
                        ->action(function (array $data) use ($contrat): void {
                            try {
                                SignatureDuContrat::signer($this->organisation(), Filament::auth()->user(), $contrat, $data['nom'], $data['qualite']);
                                Notification::make()->success()->title('Contrat signé.')->send();
                            } catch (ValidationException $exception) {
                                Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                            }

                            $this->redirect(static::getUrl());
                        }),
                ]),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => Facture::query())->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('numero')->label('Facture')->weight('bold')->description(fn (Facture $record): string => $record->mois->translatedFormat('F Y')),
                TextColumn::make('total')->formatStateUsing(fn (int $state): string => Paiement::francs($state))->alignEnd(),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (Facture $record): string => $record->libelleStatut())->color(fn (Facture $record): string => $record->couleurStatut())
                    ->description(fn (Facture $record): ?string => $record->statut === 'a_payer' ? 'Avant le '.$record->echeance->format('d/m/Y') : null),
            ])
            ->recordActions([Action::make('ouvrir')->label('Ouvrir')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (Facture $record): string => route('facture', $record->ulid), shouldOpenInNewTab: true)])
            ->paginated([12])
            ->emptyStateHeading('Aucune facture');
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }
}
