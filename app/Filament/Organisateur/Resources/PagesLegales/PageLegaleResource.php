<?php

namespace App\Filament\Organisateur\Resources\PagesLegales;

use App\Filament\Organisateur\Resources\PagesLegales\Pages\ManagePagesLegales;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\PageLegale;
use App\Support\TextesLegaux;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Pages légales de l'organisation (confidentialité, conditions d'utilisation, cookies), reprises de
 * Mondialito Sports : textes par défaut modifiables, publiés sur l'espace public de l'organisation.
 */
class PageLegaleResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = PageLegale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $navigationParentItem = 'Accès et visibilité';

    protected static ?int $navigationSort = 95;

    protected static ?string $modelLabel = 'page légale';

    protected static ?string $pluralModelLabel = 'pages légales';

    protected static ?string $recordTitleAttribute = 'titre';

    /** Adresses publiques des pages, sur le sous-domaine de l'organisation. */
    public const ADRESSES = ['confidentialite' => 'confidentialite', 'conditions' => 'conditions-utilisation', 'cookies' => 'cookies'];

    public static function canViewAny(): bool
    {
        return Filament::getTenant()?->roleDe(auth()->user())?->peutAdministrer() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function urlPublique(PageLegale $page): string
    {
        return route('organisation.legal', ['organisation' => Filament::getTenant()->slug, 'page' => self::ADRESSES[$page->slug] ?? $page->slug]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('titre')->required()->maxLength(120),
            Text::make('Repères remplacés automatiquement : {organisation} (nom de l’organisation), {email} (son e-mail de contact), {ville}, {contact} (lien pour vous écrire).'),
            RichEditor::make('contenu')->label('Texte')->required()
                ->toolbarButtons(['h2', 'h3', 'bold', 'italic', 'link', 'bulletList', 'orderedList', 'undo', 'redo']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('titre')->weight('semibold')
                    ->description(fn (PageLegale $record): string => '/'.(self::ADRESSES[$record->slug] ?? $record->slug)),
                TextColumn::make('updated_at')->label('Mise à jour')->dateTime('d/m/Y H:i')->visibleFrom('md'),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->modalWidth('5xl'),
                Action::make('voir')->label('Voir')->icon(Heroicon::OutlinedEye)->iconButton()->color('gray')
                    ->url(fn (PageLegale $record): string => static::urlPublique($record), shouldOpenInNewTab: true),
                Action::make('reinitialiser')->label('Texte par défaut')->icon(Heroicon::OutlinedArrowPath)->iconButton()->color('gray')
                    ->requiresConfirmation()->modalDescription('Le texte actuel sera remplacé par le texte par défaut.')
                    ->action(function (PageLegale $record): void {
                        $record->update(['titre' => TextesLegaux::PAGES[$record->slug] ?? $record->titre, 'contenu' => TextesLegaux::defaut($record->slug)]);
                        Notification::make()->success()->title('Texte par défaut rétabli.')->send();
                    }),
            ])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePagesLegales::route('/')];
    }
}
