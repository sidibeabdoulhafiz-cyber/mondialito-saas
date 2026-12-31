<?php

namespace App\Filament\Plateforme\Pages;

use App\Enums\TypeAvantage;
use App\Filament\Support\Rubrique;
use App\Models\Reglage;
use App\Models\SmsJournal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Réglages communs de la plateforme : mention, inscriptions, portefeuille, SMS et parrainage.
 */
class Reglages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Réglages';

    protected static ?int $navigationSort = 90;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['mention' => Reglage::lire('mention'), 'parrainage' => Reglage::lire('parrainage'), 'inscription' => Reglage::lire('inscription'), 'portefeuille' => Reglage::lire('portefeuille'), 'sms' => Reglage::lire('sms'), 'referencement' => Reglage::lire('referencement')]);
    }

    public function form(Schema $schema): Schema
    {
        $valeur = fn (string $nom): TextInput => TextInput::make($nom)->label('Combien')->numeric()->integer()->minValue(0)->maxValue(1000000)->required()->helperText('0 : rien.');

        return $schema->statePath('data')->components([
            Section::make('Mention de la plateforme')->description('Sur les pages, fiches, affiches, e-mails et messages des forfaits qui la gardent.')
                ->schema([TextInput::make('mention')->label('Texte')->required()->maxLength(60)]),
            Section::make('Référencement')->schema([
                TextInput::make('referencement.google')->label('Code Google Search Console')->maxLength(100)->regex('/^[A-Za-z0-9_\-]+$/')->placeholder('Facultatif')
                    ->validationMessages(['regex' => 'Collez seulement le code, sans la balise.'])->helperText('Donné par Google pour prouver que le site est à vous.'),
            ]),
            Section::make('Inscription des organisateurs')->columns(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('inscription.immediate')->label('Ouvrir une nouvelle organisation tout de suite')->helperText('Éteint : chaque organisation attend votre accord.')->inline(false),
                TextInput::make('inscription.maximum')->label('Ouvertures immédiates par compte')->integer()->minValue(1)->maxValue(100)->required()->helperText('Au-delà, l’organisation attend votre accord.'),
            ]),
            Section::make('Portefeuille des organisateurs')->description('En mode test pour le moment. La commission se règle dans les forfaits et dans « Commissions ».')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('portefeuille.delai_heures')->label('Heures avant qu’une vente soit disponible')->integer()->minValue(0)->maxValue(720)->required(),
                TextInput::make('portefeuille.retrait_minimum')->label('Plus petit retrait (F CFA)')->integer()->minValue(1)->maxValue(1000000)->required(),
            ]),
            Section::make('SMS aux acheteurs')->description('En plus de l’e-mail. Aucun ne part tant qu’un prestataire n’est pas réglé sur le serveur.')->columns(['default' => 1, 'sm' => 2])->schema([
                ...array_map(fn (string $objet, string $libelle): Toggle => Toggle::make('sms.'.$objet)->label($libelle), array_keys(SmsJournal::OBJETS), SmsJournal::OBJETS),
                TextInput::make('sms.maximum')->label('SMS au plus par organisation et par mois')->integer()->minValue(0)->maxValue(100000)->required()->columnSpanFull(),
            ]),
            Section::make('Parrainage')->description('Une récompense par organisation amenée. Un changement ne touche pas les récompenses déjà données.')->columns(['default' => 1, 'sm' => 2])->schema([
                Toggle::make('parrainage.actif')->label('Récompenses ouvertes')->columnSpanFull(),
                Select::make('parrainage.declencheur')->label('Récompense donnée quand le filleul')->options(['validation' => 'est validé par la plateforme', 'tournoi' => 'ouvre son premier tournoi'])->required()->native(false),
                TextInput::make('parrainage.plafond')->label('Récompenses au plus par parrain')->numeric()->integer()->minValue(1)->placeholder('Illimité'),
                Select::make('parrainage.parrain_type')->label('Le parrain reçoit')->options(TypeAvantage::options())->required()->native(false),
                $valeur('parrainage.parrain_valeur'),
                Select::make('parrainage.filleul_type')->label('Le filleul reçoit')->options(TypeAvantage::options())->required()->native(false),
                $valeur('parrainage.filleul_valeur'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('enregistrer')
                ->footer([Actions::make([Action::make('enregistrer')->label('Enregistrer')->submit('enregistrer')])]),
        ]);
    }

    public function enregistrer(): void
    {
        $donnees = $this->form->getState();
        Reglage::ecrire('mention', trim($donnees['mention']));
        Reglage::ecrire('parrainage', $donnees['parrainage']);
        Reglage::ecrire('inscription', ['immediate' => (bool) $donnees['inscription']['immediate'], 'maximum' => (int) $donnees['inscription']['maximum']]);
        Reglage::ecrire('portefeuille', ['delai_heures' => (int) $donnees['portefeuille']['delai_heures'], 'retrait_minimum' => (int) $donnees['portefeuille']['retrait_minimum']]);
        Reglage::ecrire('sms', [...array_map(boolval(...), array_intersect_key($donnees['sms'], SmsJournal::OBJETS)), 'maximum' => (int) $donnees['sms']['maximum']]);
        Reglage::ecrire('referencement', ['google' => trim((string) $donnees['referencement']['google'])]);
        Notification::make()->success()->title('Réglages enregistrés.')->send();
    }
}
