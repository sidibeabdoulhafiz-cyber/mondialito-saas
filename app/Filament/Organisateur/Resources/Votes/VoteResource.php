<?php

namespace App\Filament\Organisateur\Resources\Votes;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Votes\Pages\CreateVote;
use App\Filament\Organisateur\Resources\Votes\Pages\EditVote;
use App\Filament\Organisateur\Resources\Votes\Pages\ListVotes;
use App\Filament\Organisateur\Resources\Votes\RelationManagers\CandidatsRelationManager;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\Vote;
use App\Support\Paiements\Paiements;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Votes du public (repris de Mondialito Sports) : meilleur joueur, plus beau but… Gratuits (une voix par
 * compte) ou payants (voix achetées en ligne).
 */
class VoteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Vote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandThumbUp;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $modelLabel = 'vote';

    protected static ?int $navigationSort = 60;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return ($organisation?->roleDe(auth()->user())?->peutAdministrer() ?? false) && $organisation->aLaFonction(Fonction::VotesGratuits);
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
        return static::canViewAny() && ! $record->participations()->exists();
    }

    private static function venteOuverte(): bool
    {
        return Filament::getTenant()->aLaFonction(Fonction::VotesPayants) && Paiements::estOuvert();
    }

    public static function urlPublique(Vote $vote): string
    {
        return route('organisation.vote', ['organisation' => $vote->organisation->slug, 'vote' => $vote->slug]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Vote')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('titre')->required()->maxLength(140)->placeholder('Ex. : Meilleur joueur du tournoi')->columnSpanFull(),
                Select::make('tournoi_id')->label('Tournoi')->placeholder('Aucun')->native(false)
                    ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                    ->helperText('Le vote apparaît sur la page de ce tournoi.'),
                Textarea::make('description')->maxLength(1000)->rows(3)->columnSpanFull(),
            ]),
            Section::make('Image')->description('En haut de la page du vote.')->schema([
                ChampImage::paysage('image', 'votes')->hiddenLabel(),
            ]),
            Section::make('Règles')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('prix_voix')->label('Prix d’une voix')->integer()->required()->default(0)->minValue(0)->maxValue(100000)->suffix('F CFA')->live(onBlur: true)
                    ->rule(fn (): Closure => Paiements::reglePrix())
                    ->helperText(fn (?Vote $record): string => $record?->participations()->exists() ? 'Des voix sont déjà enregistrées : le prix ne change plus.' : '0 = gratuit, une voix par compte.')
                    ->disabled(fn (?Vote $record): bool => $record?->participations()->exists() ?? false)
                    ->visible(fn (): bool => static::venteOuverte()),
                TextInput::make('max_voix_par_achat')->label('Voix au maximum par achat')->integer()->required()->default(50)->minValue(1)->maxValue(1000)
                    ->visible(fn (Get $get): bool => static::venteOuverte() && (int) $get('prix_voix') > 0),
                Text::make('Vote gratuit : une voix par compte.')->visible(fn (): bool => ! static::venteOuverte())->columnSpanFull(),
                DateTimePicker::make('debut_at')->label('Ouverture')->seconds(false)->native(false)->displayFormat('d/m/Y H:i'),
                DateTimePicker::make('fin_at')->label('Clôture')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')->after('debut_at'),
                Toggle::make('resultats_publics')->label('Afficher les résultats au public')->default(true),
            ]),
        ]);
    }

    public static function actionPublier(): Action
    {
        return Action::make('publier')
            ->label(fn (Vote $record): string => $record->est_publie ? 'Retirer du site' : 'Publier sur le site')
            ->icon(fn (Vote $record): Heroicon => $record->est_publie ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedGlobeAlt)
            ->color(fn (Vote $record): string => $record->est_publie ? 'gray' : 'success')
            ->action(function (Vote $record): void {
                if (! $record->est_publie && $record->candidats()->count() < 2) {
                    Notification::make()->warning()->title('Ajoutez au moins deux candidats avant de publier.')->send();

                    return;
                }

                $record->update(['est_publie' => ! $record->est_publie]);
                Notification::make()->success()->title($record->est_publie ? 'Vote publié sur le site.' : 'Vote retiré du site.')
                    ->body($record->est_publie ? 'Utilisez « Partager » pour envoyer le lien du vote (WhatsApp, Facebook…).' : null)->send();
            });
    }

    /**
     * Lien public du vote, à partager pour faire voter (repris de Mondialito Sports).
     */
    public static function actionPartager(): Action
    {
        return Action::make('partager')->label('Partager')->icon(Heroicon::OutlinedShare)
            ->visible(fn (Vote $record): bool => $record->est_publie)
            ->modalHeading(fn (Vote $record): string => 'Partager « '.$record->titre.' »')
            ->modalDescription('Toute personne qui ouvre ce lien peut voter (avec un compte, créé en une minute).')
            ->modalWidth('lg')
            ->fillForm(fn (Vote $record): array => ['lien' => static::urlPublique($record)])
            ->schema(fn (Vote $record): array => [
                TextInput::make('lien')->label('Lien du vote')->readOnly()->copyable(copyMessage: 'Lien copié'),
                Text::make(new HtmlString(static::boutonsPartage($record))),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Terminé');
    }

    private static function boutonsPartage(Vote $vote): string
    {
        $url = static::urlPublique($vote);
        $texte = 'Votez pour « '.$vote->titre.' » : ';
        $liens = [
            'WhatsApp' => ['https://wa.me/?text='.rawurlencode($texte.$url), '#25D366'],
            'Facebook' => ['https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url), '#1877F2'],
            'X' => ['https://x.com/intent/post?text='.rawurlencode($texte).'&url='.rawurlencode($url), '#000000'],
            'Telegram' => ['https://t.me/share/url?url='.rawurlencode($url).'&text='.rawurlencode($texte), '#229ED9'],
        ];

        return '<div style="display:flex;flex-wrap:wrap;gap:.5rem">'.collect($liens)->map(fn (array $lien, string $nom): string => '<a href="'.e($lien[0]).'" target="_blank" rel="noopener" style="border-radius:9999px;padding:.5rem 1rem;font-weight:600;font-size:.875rem;color:#fff;background:'.$lien[1].'">'.$nom.'</a>')->implode('').'</div>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tournoi')->withCount('candidats')
                ->withSum(['participations as voix' => fn (Builder $query) => $query->where('statut', 'comptee')], 'voix'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->imageHeight(40)->imageWidth(64)->visibleFrom('md'),
                TextColumn::make('titre')->weight('bold')->searchable()->wrap()
                    ->description(fn (Vote $record): ?string => $record->tournoi?->nom),
                TextColumn::make('candidats_count')->label('Candidats')->alignCenter()->visibleFrom('md'),
                TextColumn::make('prix_voix')->label('Prix')->formatStateUsing(fn (int $state): string => $state === 0 ? 'Gratuit' : Paiement::francs($state))->visibleFrom('md'),
                TextColumn::make('voix')->label('Voix')->numeric(thousandsSeparator: ' ')->placeholder('0')->alignCenter(),
                TextColumn::make('etat')->label('État')->badge()
                    ->state(fn (Vote $record): string => ! $record->est_publie ? 'brouillon' : $record->etat())
                    ->formatStateUsing(fn (string $state): string => ['brouillon' => 'Non publié', 'a_venir' => 'À venir', 'ouvert' => 'Ouvert', 'clos' => 'Clos'][$state])
                    ->color(fn (string $state): string => ['brouillon' => 'gray', 'a_venir' => 'info', 'ouvert' => 'success', 'clos' => 'warning'][$state]),
                TextColumn::make('fin_at')->label('Clôture')->dateTime('d/m H:i')->placeholder('-')->visibleFrom('md'),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                ActionGroup::make([
                    static::actionPublier(),
                    static::actionPartager(),
                    Action::make('cloturer')->label('Clore maintenant')->icon(Heroicon::OutlinedLockClosed)
                        ->visible(fn (Vote $record): bool => $record->etat() !== 'clos')->requiresConfirmation()
                        ->action(function (Vote $record): void {
                            $record->update(['fin_at' => now()]);
                            Notification::make()->success()->title('Vote clos.')->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Aucun vote')
            ->emptyStateDescription('Créez un vote, ajoutez au moins deux candidats puis publiez-le.');
    }

    public static function getRelations(): array
    {
        return [CandidatsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVotes::route('/'),
            'create' => CreateVote::route('/create'),
            'edit' => EditVote::route('/{record}/edit'),
        ];
    }
}
