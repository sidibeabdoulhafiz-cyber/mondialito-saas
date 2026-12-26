<?php

namespace App\Filament\Organisateur\Resources\Actualites;

use App\Filament\Organisateur\Resources\Actualites\Pages\CreateActualite;
use App\Filament\Organisateur\Resources\Actualites\Pages\EditActualite;
use App\Filament\Organisateur\Resources\Actualites\Pages\ListActualites;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Actualite;
use App\Models\Tournoi;
use App\Support\Actualites;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Actualités de l'organisation (reprises de Mondialito Sports), publiées sur sa page publique.
 */
class ActualiteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Actualite::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $modelLabel = 'actualité';

    protected static ?string $recordTitleAttribute = 'titre';

    protected static ?int $navigationSort = 55;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return ($organisation?->roleDe(auth()->user())?->estStaff() ?? false) && Actualites::ouvertes($organisation);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make()->schema([
                    TextInput::make('titre')->required()->maxLength(255),
                    Textarea::make('resume')->label('Résumé')->rows(2)->maxLength(300)
                        ->helperText('Une ou deux phrases : elles apparaissent sous le titre et dans les partages.'),
                    MarkdownEditor::make('contenu')->label('Texte')->required()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['heading', 'blockquote', 'bulletList', 'orderedList'], ['undo', 'redo']])
                        ->helperText('Laissez une ligne vide entre deux paragraphes.'),
                ]),
            ]),
            Group::make()->schema([
                Section::make('Publication')->schema([
                    Toggle::make('est_publie')->label('Publiée')->default(true),
                    DateTimePicker::make('published_at')->label('Date de publication')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                        ->default(now())->helperText('Une date future programme la publication.'),
                    Toggle::make('a_la_une')->label('À la une')->helperText('Mise en avant sur la page d’accueil.'),
                ]),
                Section::make('Image')->description('En tête de l’article, dans la liste et sur les visuels à partager.')->schema([
                    ChampImage::paysage('image', 'actualites')->hiddenLabel(),
                ]),
                Section::make('Classement')->schema([
                    Select::make('tournoi_id')->label('Tournoi')->placeholder('Aucun')->native(false)
                        ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all()),
                    Select::make('categorie')->label('Catégorie')->searchable()
                        ->options(fn (): array => collect(Actualite::CATEGORIES)->merge(Actualite::query()->whereNotNull('categorie')->distinct()->pluck('categorie'))
                            ->unique()->sort()->mapWithKeys(fn (string $categorie): array => [$categorie => $categorie])->all())
                        ->createOptionForm([TextInput::make('nom')->required()->maxLength(60)])
                        ->createOptionUsing(fn (array $data): string => $data['nom']),
                    TextInput::make('mots_cles')->label('Mots-clés')->placeholder('finale, U17')->helperText('Séparés par des virgules.'),
                ]),
            ]),
        ]);
    }

    public static function urlPublique(Actualite $actualite): string
    {
        return route('organisation.actualite', ['organisation' => Filament::getTenant()->slug, 'actualite' => $actualite->slug]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->imageHeight(40)->imageWidth(64)->visibleFrom('md'),
                TextColumn::make('titre')->weight('bold')->searchable()->wrap()->limit(80)->description(fn (Actualite $record): ?string => $record->categorie),
                TextColumn::make('published_at')->label('Publication')->dateTime('d/m/Y H:i')->sortable()->placeholder('-')->visibleFrom('md'),
                ToggleColumn::make('est_publie')->label('Publiée'),
                ToggleColumn::make('a_la_une')->label('À la une')->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('est_publie')->label('Publiée'),
                TernaryFilter::make('a_la_une')->label('À la une'),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir')->icon(Heroicon::OutlinedEye)->color('gray')->iconButton()
                    ->visible(fn (Actualite $record): bool => $record->est_publie)
                    ->url(fn (Actualite $record): string => static::urlPublique($record))->openUrlInNewTab(),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucune actualité')
            ->emptyStateDescription('Rédigez le premier article.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActualites::route('/'),
            'create' => CreateActualite::route('/create'),
            'edit' => EditActualite::route('/{record}/edit'),
        ];
    }
}
