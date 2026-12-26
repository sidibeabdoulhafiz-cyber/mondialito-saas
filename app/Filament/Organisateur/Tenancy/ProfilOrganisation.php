<?php

namespace App\Filament\Organisateur\Tenancy;

use App\Models\Organisation;
use App\Support\Marque;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Profil de l'organisation (cahier des charges, module Organisation) : coordonnées, logo et couleur.
 * Le logo donne sa couleur à l'espace de l'organisation ; l'administrateur peut la corriger.
 */
class ProfilOrganisation extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Profil de l’organisation';
    }

    public static function canView(Model $tenant): bool
    {
        /** @var Organisation $tenant */
        return $tenant->roleDe(auth()->user())?->peutAdministrer() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Coordonnées')->schema([
                TextInput::make('nom')->label('Nom de l’organisation')->required()->maxLength(120),
                TextInput::make('email')->label('E-mail de contact')->email()->maxLength(255),
                TextInput::make('telephone')->label('Téléphone')->tel()->maxLength(30),
                TextInput::make('ville')->label('Ville')->maxLength(80),
                Toggle::make('dans_annuaire')->label('Montrer nos tournois dans l’annuaire public')
                    ->helperText('L’annuaire réunit les tournois de tous les organisateurs de '.Marque::nom().'.'),
            ]),
            Section::make('Réseaux sociaux')->columns(2)
                ->description('Leurs liens s’affichent au pied de vos pages publiques. Un champ vide n’affiche rien.')
                ->schema(collect(Organisation::RESEAUX)->map(fn (string $nom, string $cle): TextInput => TextInput::make('reseaux.'.$cle)->label($nom)
                    ->url()->startsWith(['https://'])->validationMessages(['starts_with' => 'L’adresse doit commencer par https://'])->maxLength(255)->placeholder('https://'))->values()->all()),
            Section::make('Logo et couleur')
                ->description('Votre espace et vos pages publiques prennent la couleur de votre logo. Sans logo, ce sont les couleurs de '.Marque::nom().'.')
                ->schema([
                    FileUpload::make('logo')->label('Logo')
                        ->disk('public')->directory('organisations/logos')->visibility('public')
                        ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048)
                        ->helperText('PNG (fond transparent de préférence), JPG ou WebP, 2 Mo au plus.'),
                    ColorPicker::make('couleur')->label('Couleur principale')
                        ->regex('/^#[0-9A-Fa-f]{6}$/')
                        ->helperText('Laissez vide : elle sera tirée du logo à l’enregistrement.'),
                ]),
            Section::make('Décors de fête')->columns(2)
                ->description('Affichés sur la page d’accueil de votre site. « Automatique » : le décor apparaît et disparaît tout seul aux dates indiquées.')
                ->schema([
                    Select::make('decor_noel')->label('Noël : guirlande, neige et traîneau')->selectablePlaceholder(false)->required()
                        ->options(['auto' => 'Automatique (du 15 au 31 décembre)', 'oui' => 'Activé', 'non' => 'Désactivé']),
                    Select::make('decor_nouvel_an')->label('Nouvel An : écran « Bonne année » et confettis')->selectablePlaceholder(false)->required()
                        ->options(['auto' => 'Automatique (du 1er au 7 janvier)', 'oui' => 'Activé', 'non' => 'Désactivé'])
                        ->helperText('S’il est affiché, il remplace le décor de Noël.'),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Organisation $record */
        $ancienLogo = $record->logo;
        $nouveauLogo = $data['logo'] ?? null;
        $couleurChoisie = filled($data['couleur'] ?? null) && ($data['couleur'] !== $record->couleur || $nouveauLogo === $ancienLogo);

        $record->fill(collect($data)->only(['nom', 'email', 'telephone', 'ville', 'dans_annuaire', 'decor_noel', 'decor_nouvel_an'])->all());
        $record->reseaux = array_filter($data['reseaux'] ?? []) ?: null;

        if ($nouveauLogo !== $ancienLogo) {
            $record->definirLogo($nouveauLogo);   // la couleur suit le nouveau logo…

            if ($ancienLogo) {
                Storage::disk('public')->delete($ancienLogo);
            }
        }

        if ($couleurChoisie) {
            $record->couleur = strtoupper($data['couleur']);   // …sauf si l'administrateur en a choisi une
        } elseif (blank($data['couleur'] ?? null) && $nouveauLogo === $ancienLogo) {
            $record->couleur = $nouveauLogo ? Marque::couleurDominante(Storage::disk('public')->path($nouveauLogo)) : null;
        }

        $record->save();

        return $record;
    }
}
