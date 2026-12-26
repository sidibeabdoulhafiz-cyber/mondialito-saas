<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\RoleOrganisation;
use App\Filament\Support\Rubrique;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Reglage;
use App\Models\RegleCommission;
use App\Models\Retrait;
use App\Models\VerificationIdentite;
use App\Support\Paiements\PasserellePortefeuille;
use App\Support\Ventes\Identite;
use App\Support\Ventes\Portefeuille as Solde;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Argent des ventes, commission déjà retenue, et ses retraits. Réservé au propriétaire.
 */
class Portefeuille extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $title = 'Portefeuille';

    protected static ?int $navigationSort = 65;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && $organisation->roleDe(Filament::auth()->user()) === RoleOrganisation::Proprietaire && Solde::estOuvert($organisation);
    }

    public function content(Schema $schema): Schema
    {
        $solde = Solde::solde($this->organisation());
        $commission = RegleCommission::tauxPour($this->organisation());
        $delai = (int) Reglage::lire('portefeuille')['delai_heures'];
        $carte = fn (string $titre, int $montant, string $note): Section => Section::make($titre)->schema([Text::make(Paiement::francs($montant))->weight('bold')->size('lg'), Text::make($note)]);

        return $schema->components([
            Callout::make('Mode test')->description('Aucun argent réel ne circule : ce portefeuille sert à essayer la vente et les retraits.')->warning(),
            Grid::make(['default' => 1, 'md' => 3])->schema([
                $carte('Disponible', $solde['disponible'], 'Vous pouvez le retirer.'),
                $carte('En attente', $solde['attente'], $delai > 0 ? 'Disponible '.$delai.' heures après chaque vente.' : 'Disponible tout de suite.'),
                $carte('Déjà retiré', $solde['verse'], $solde['retraits'] > 0 ? Paiement::francs($solde['retraits']).' en cours de retrait.' : 'Aucun retrait en cours.'),
            ]),
            Text::make($commission > 0 ? 'La commission de la plateforme ('.RegleCommission::pourcent($commission).') est déjà retenue sur chaque vente.' : 'La plateforme ne prend aucune commission sur vos ventes.'),
            $this->identite(),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->query(Retrait::query())->heading('Retraits')->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Demandé le')->dateTime('d/m/Y H:i')->description(fn (Retrait $record): string => $record->reference),
                TextColumn::make('montant')->formatStateUsing(fn (int $state): string => Paiement::francs($state))->weight('bold')
                    ->description(fn (Retrait $record): string => Retrait::OPERATEURS[$record->operateur].' '.$record->numero),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (string $state): string => Retrait::STATUTS[$state])
                    ->color(fn (string $state): string => ['verse' => 'success', 'refuse' => 'danger'][$state] ?? 'warning')->description(fn (Retrait $record): ?string => $record->motif)->wrap(),
            ])
            ->emptyStateHeading('Aucun retrait');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retirer')->label('Demander un retrait')->visible(fn (): bool => PasserellePortefeuille::estAutorisee() && Identite::estVerifiee($this->organisation()))
                ->schema([
                    TextInput::make('montant')->label('Montant (F CFA)')->integer()->required()->minValue(1)->default(fn (): int => max(0, Solde::solde($this->organisation())['disponible']))
                        ->helperText('À partir de '.Paiement::francs((int) Reglage::lire('portefeuille')['retrait_minimum']).'.'),
                    Select::make('operateur')->label('Opérateur')->options(Retrait::OPERATEURS)->required()->native(false),
                    TextInput::make('numero')->label('Numéro qui reçoit')->tel()->required()->maxLength(20),
                    TextInput::make('titulaire')->label('Nom du titulaire de ce numéro')->required()->minLength(3)->maxLength(120),
                ])
                ->action(fn (array $data) => $this->tenter(fn () => Solde::demanderUnRetrait($this->organisation(), Filament::auth()->user(), (int) $data['montant'], $data['operateur'], $data['numero'], $data['titulaire']), 'Retrait demandé.')),
            Action::make('identite')->label('Vérifier mon identité')->visible(fn (): bool => ! Identite::estVerifiee($this->organisation()) && Identite::derniere($this->organisation())?->statut !== 'en_attente')
                ->modalDescription('Demandée une seule fois, avant votre premier retrait. Les photos sont effacées dès que la plateforme a répondu.')
                ->schema([
                    TextInput::make('nom')->label('Nom, comme sur la pièce')->required()->minLength(3)->maxLength(120),
                    Select::make('piece')->label('Pièce')->options(VerificationIdentite::PIECES)->required()->native(false),
                    self::photo('recto', 'Photo de la pièce, côté visage')->required(),
                    self::photo('verso', 'Photo de l’autre côté, s’il y en a un'),
                ])
                ->action(fn (array $data) => $this->tenter(fn () => Identite::envoyer($this->organisation(), Filament::auth()->user(), $data['nom'], $data['piece'], self::fichier($data['recto']), self::fichier($data['verso'] ?? null)), 'Pièce envoyée : la plateforme vous répond par e-mail.')),
        ];
    }

    private function identite(): Callout
    {
        $verification = Identite::derniere($this->organisation());

        return match (true) {
            Identite::estVerifiee($this->organisation()) => Callout::make('Identité vérifiée')->description('Vous pouvez demander vos retraits.')->success(),
            $verification?->statut === 'en_attente' => Callout::make('Identité en cours de vérification')->description('Vous continuez à vendre pendant ce temps.')->info(),
            $verification?->statut === 'refusee' => Callout::make('Pièce refusée')->description($verification->motif)->danger(),
            default => Callout::make('Identité à vérifier avant le premier retrait')->description('Vous pouvez déjà vendre.')->info(),
        };
    }

    private static function photo(string $nom, string $libelle): FileUpload
    {
        return FileUpload::make($nom)->label($libelle)->storeFiles(false)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120);
    }

    private static function fichier(mixed $envoi): ?UploadedFile
    {
        $fichier = is_array($envoi) ? reset($envoi) : $envoi;

        return $fichier instanceof UploadedFile ? $fichier : null;
    }

    private function tenter(callable $action, string $succes): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title($succes)->send();
        $this->redirect(static::getUrl());
    }

    private function organisation(): Organisation
    {
        return Filament::getTenant();
    }
}
