<?php

namespace App\Filament\Plateforme\Resources\Contrats;

use App\Filament\Plateforme\Resources\Contrats\Pages\ManageContrats;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Contrat;
use App\Support\Facturation\TexteDuContrat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Contrat organisateur : la plateforme prépare une version, la publie, puis chaque propriétaire la signe en ligne.
 */
class ContratResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Contrat::class;

    protected static ?string $slug = 'contrats';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $modelLabel = 'contrat';

    protected static ?string $pluralModelLabel = 'contrat organisateur';

    protected static ?int $navigationSort = 22;

    public static function canEdit(Model $record): bool
    {
        return $record->publie_at === null;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('version')->required()->maxLength(20)->unique(ignoreRecord: true)->default('1.0'),
            MarkdownEditor::make('contenu')->label('Texte du contrat')->required()->default(TexteDuContrat::PROPOSITION)->toolbarButtons([['bold', 'italic'], ['heading', 'bulletList', 'orderedList']])
                ->helperText('Texte de départ, à faire relire par un juriste avant de publier.'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([TextEntry::make('contenu')->hiddenLabel()->state(fn (Contrat $record) => $record->html())->html()->prose()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect(['signatures_total' => DB::table('signatures_contrat')->selectRaw('count(*)')->whereColumn('signatures_contrat.contrat_id', 'contrats.id')]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('version')->weight('bold'),
                TextColumn::make('publie_at')->label('Publié le')->dateTime('d/m/Y H:i')->placeholder('Brouillon'),
                TextColumn::make('signatures_total')->label('Signatures')->numeric(),
            ])
            ->recordActions([
                ViewAction::make()->modalWidth('5xl'),
                EditAction::make()->modalWidth('5xl'),
                Action::make('publier')->label('Publier')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (Contrat $record): bool => $record->publie_at === null)
                    ->requiresConfirmation()->modalDescription('Le texte ne se modifiera plus. Chaque propriétaire devra le signer avant de régler son encaissement. Un juriste l’a-t-il relu ?')
                    ->action(fn (Contrat $record) => $record->forceFill(['publie_at' => now()])->save()),
            ])
            ->emptyStateHeading('Aucun contrat')
            ->emptyStateDescription('Tant qu’aucune version n’est publiée, rien n’est demandé aux organisateurs.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageContrats::route('/')];
    }
}
