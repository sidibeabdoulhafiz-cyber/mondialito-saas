<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\Fonction;
use App\Filament\Support\Rubrique;
use App\Models\CompteEncaissement;
use App\Models\Organisation;
use App\Models\RegleCommission;
use App\Support\Facturation\SignatureDuContrat;
use App\Support\Paiements\Encaissement as ReglageEncaissement;
use App\Support\Paiements\PasserellePortefeuille;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Compte où l'organisation encaisse ses ventes (cahier des charges, modèle A) : l'argent va directement chez elle.
 */
class Encaissement extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $title = 'Encaissement';

    protected static ?int $navigationSort = 65;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && ReglageEncaissement::peutRegler(Filament::auth()->user(), $organisation)
            && ($organisation->aLaFonction(Fonction::PaiementEnLigne) || $organisation->aLaFonction(Fonction::Billetterie) || $organisation->aLaFonction(Fonction::VotesPayants));
    }

    public function mount(): void
    {
        $this->remplir();
    }

    public function form(Schema $schema): Schema
    {
        $compte = $this->compte();
        $enregistree = fn (?string $valeur): string => filled($valeur) ? 'Enregistrée (se termine par « '.substr($valeur, -4).' »). Laissez vide pour la garder.' : 'Pas encore enregistrée.';

        return $schema->statePath('data')->components([
            Section::make('Comment vos clients vous paient-ils ?')->schema([
                Radio::make('moyen')->hiddenLabel()->label('Moyen de paiement')->default('')
                    ->options(['' => 'Paiement en ligne fermé', 'saspay' => 'SasPay', 'wave' => 'Lien Wave et reçu', ...(PasserellePortefeuille::estAutorisee() ? ['portefeuille' => 'Portefeuille (essai)'] : [])])
                    ->descriptions([
                        'saspay' => 'Wave, Orange Money, MTN, Moov ou carte. Chaque paiement est confirmé tout seul.',
                        'wave' => 'Le client paie avec votre lien Wave puis envoie son reçu. Vous validez chaque paiement vous-même.',
                        'portefeuille' => 'Vos ventes s’ajoutent à votre portefeuille, commission déjà retenue, puis vous demandez vos retraits. En essai : aucun argent réel ne circule.',
                    ]),
            ]),
            Section::make('Votre compte SasPay')->schema([
                TextInput::make('saspay_cle')->label('Clé secrète')->password()->autocomplete('off')->maxLength(200)->helperText($enregistree($compte->saspay_cle)),
                TextInput::make('saspay_secret')->label('Secret des notifications')->password()->autocomplete('off')->maxLength(200)->helperText($enregistree($compte->saspay_secret)),
                Text::make('Adresse des notifications, à coller dans votre compte SasPay :'),
                Text::make(route('webhooks.saspay', $this->organisation()))->copyable()->weight('bold'),
            ]),
            Section::make('Votre compte Wave')->schema([
                TextInput::make('wave_lien')->label('Lien de paiement Wave Business')->placeholder('https://pay.wave.com/m/…')->maxLength(255)->helperText('Le montant exact est ajouté tout seul pour chaque achat.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        $commission = RegleCommission::tauxPour($this->organisation());

        return $schema->components([
            $this->etat(),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('enregistrer')
                ->footer([Actions::make([
                    Action::make('enregistrer')->label('Enregistrer')->submit('enregistrer'),
                    Action::make('essayer')->label('Tester la connexion SasPay')->color('gray')->visible(fn (): bool => filled($this->compte()->saspay_cle))
                        ->action(function (): void {
                            ReglageEncaissement::essayer($this->organisation(), Filament::auth()->user());
                            Notification::make()->success()->title('Connexion SasPay réussie.')->send();
                        }),
                ])]),
            Section::make('Ce que vous recevez')->schema([
                Text::make($this->compte()->moyen === 'portefeuille' ? 'Le client paie exactement le prix affiché. L’argent arrive dans votre portefeuille.' : 'Le client paie exactement le prix affiché. L’argent arrive sur votre compte, frais du prestataire déduits. La plateforme ne le détient jamais.'),
                Text::make($commission > 0
                    ? 'Commission de la plateforme : '.RegleCommission::pourcent($commission).' de chaque vente, '.($this->compte()->moyen === 'portefeuille' ? 'retenue automatiquement.' : 'facturée chaque mois avec votre abonnement.')
                    : 'La plateforme ne prend aucune commission sur vos ventes.'),
            ]),
        ]);
    }

    public function enregistrer(): void
    {
        ReglageEncaissement::enregistrer($this->organisation(), Filament::auth()->user(), $this->form->getState());
        Notification::make()->success()->title('Encaissement enregistré.')->send();
        $this->redirect(static::getUrl());
    }

    private function etat(): Callout
    {
        $compte = $this->compte();

        if (SignatureDuContrat::manque($this->organisation())) {
            return Callout::make('Contrat à signer d’abord')->description('Lisez et signez le contrat organisateur dans « Abonnement » avant de régler votre encaissement.')->warning();
        }

        return match (true) {
            ! $compte->estPret() => Callout::make('Paiement en ligne fermé')->description('Vos ventes payantes n’ouvrent qu’une fois votre compte réglé ici.')->warning(),
            $compte->moyen === 'portefeuille' => Callout::make('Portefeuille en mode test')->description('Aucun argent réel ne circule. Suivez vos ventes et vos retraits dans « Portefeuille ».')->warning(),
            $compte->moyen === 'saspay' && $compte->cleEstDeTest() => Callout::make('SasPay en mode test')->description('Aucun argent réel ne circule. Une fois en ligne, seuls vos administrateurs peuvent payer dans ce mode : remplacez la clé pour ouvrir vos ventes.')->warning(),
            $compte->moyen === 'saspay' && blank($compte->saspay_secret) => Callout::make('Paiement en ligne ouvert, notifications à finir')->description('Sans secret des notifications, un paiement peut mettre jusqu’à 5 minutes à se confirmer.')->warning(),
            default => Callout::make('Paiement en ligne ouvert : '.CompteEncaissement::MOYENS[$compte->moyen])->description($compte->notification_at ? 'Dernière notification reçue le '.$compte->notification_at->translatedFormat('j F Y à H\hi').'.' : null)->success(),
        };
    }

    /**
     * Les clés enregistrées ne reviennent jamais dans la page.
     */
    private function remplir(): void
    {
        $compte = $this->compte();
        $this->form->fill(['moyen' => $compte->moyen ?? '', 'wave_lien' => $compte->wave_lien]);
    }

    private function compte(): CompteEncaissement
    {
        return ReglageEncaissement::compte($this->organisation());
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }
}
