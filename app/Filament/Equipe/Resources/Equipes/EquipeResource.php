<?php

namespace App\Filament\Equipe\Resources\Equipes;

use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\CreateEquipe;
use App\Filament\Equipe\Resources\Equipes\Pages\ListEquipes;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager;
use App\Filament\Support\ChampImage;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Equipe;
use App\Models\Paiement;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Equipes\ListeAttente;
use BackedEnum;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Les équipes du président connecté : inscription à un tournoi ouvert et suivi de la décision.
 */
class EquipeResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Equipe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'équipe';

    protected static ?string $pluralModelLabel = 'mes équipes';

    protected static ?string $navigationLabel = 'Mes équipes';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('president_id', Filament::auth()->id())
            ->with('tournoi');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Select::make('tournoi_id')
                    ->label('Tournoi')
                    ->options(fn (): array => static::tournoisOuverts()->pluck('nom', 'id')->all())
                    ->required()
                    ->live(),
                Text::make(fn (Get $get): ?string => static::resumeDuTournoi(static::tournoisOuverts()->firstWhere('id', (int) $get('tournoi_id'))))
                    ->visible(fn (Get $get): bool => filled($get('tournoi_id'))),
                TextInput::make('nom')
                    ->label('Nom de l’équipe')
                    ->placeholder('Ex. : Lions de Kokumbo')
                    ->required()
                    ->minLength(2)
                    ->maxLength(60)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $existe = Equipe::query()
                            ->where('tournoi_id', $get('tournoi_id'))
                            ->whereRaw('lower(nom) = ?', [mb_strtolower(trim((string) $value))])
                            ->exists();

                        if ($existe) {
                            $fail('Une équipe porte déjà ce nom dans ce tournoi.');
                        }
                    }),
                TextInput::make('ville')
                    ->label('Ville ou quartier')
                    ->maxLength(80),
                TextInput::make('telephone')
                    ->label('Téléphone du président')
                    ->tel()
                    ->placeholder('07 00 00 00 00')
                    ->required()
                    ->regex('/^[0-9 +().-]{8,20}$/')
                    ->validationMessages([
                        'required' => 'Indiquez un numéro pour que l’organisation puisse vous joindre.',
                        'regex' => 'Numéro de téléphone invalide.',
                    ]),
                ChampImage::carre('logo', 'equipes/logos')->label('Logo (facultatif)'),
                Checkbox::make('reglement')
                    ->label('J’ai lu et j’accepte le règlement du tournoi, et je confirme être le responsable de l’équipe.')
                    ->accepted()
                    ->validationMessages(['accepted' => 'Vous devez accepter le règlement du tournoi.'])
                    ->dehydrated(false),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([Section::make('Inscription')->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->columnSpanFull()->schema([
                ImageEntry::make('logo')->hiddenLabel()->disk('public')->circular()->imageSize(72)->visible(fn (Equipe $record): bool => filled($record->logo)),
                TextEntry::make('tournoi.nom')->label('Tournoi'),
                TextEntry::make('statut')->label('Inscription')->badge(),
                TextEntry::make('rang')->label('Rang dans la liste d’attente')->visible(fn (Equipe $record): bool => $record->statut === StatutEquipe::ListeAttente)
                    ->state(fn (Equipe $record): int => ListeAttente::rang($record))->helperText('Vous serez prévenu par e-mail dès qu’une place se libère.'),
                TextEntry::make('frais')->label('Frais d’inscription')->visible(fn (Equipe $record): bool => $record->fraisAPayerEnLigne() || $record->fraisPayes())
                    ->state(fn (Equipe $record): string => $record->fraisPayes() ? 'Payés en ligne' : Paiement::francs($record->tournoi->montant_inscription).' à payer'),
                TextEntry::make('motif_refus')->label('Motif du refus')->visible(fn (Equipe $record): bool => filled($record->motif_refus)),
                TextEntry::make('poule.nom')->label('Poule')->placeholder('Tirage pas encore fait'),
                TextEntry::make('ville')->label('Ville ou quartier')->placeholder('-'),
                TextEntry::make('entraineur')->label('Entraîneur')->placeholder('-'),
                TextEntry::make('telephone')->label('Téléphone du président'),
                TextEntry::make('created_at')->label('Envoyée le')->dateTime('d/m/Y à H:i'),
                TextEntry::make('matchs')->label('Matchs')
                    ->columnSpanFull()
                    ->visible(fn (Equipe $record): bool => $record->aDesMatchs())
                    ->state(fn (Equipe $record): array => static::matchsDe($record))
                    ->listWithLineBreaks()
                    ->bulleted(),
            ])]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('nom')->label('Équipe')->weight('bold')
                    ->description(fn (Equipe $record): string => $record->tournoi->nom),
                TextColumn::make('statut')->label('Inscription')->badge(),
            ])
            ->emptyStateHeading('Aucune équipe')
            ->emptyStateDescription('Inscrivez une équipe depuis l’accueil de votre espace, quand un tournoi a ses inscriptions ouvertes.');
    }

    /**
     * Tournois où le président peut encore inscrire une équipe.
     *
     * @return Collection<int, Tournoi>
     */
    public static function tournoisOuverts(): Collection
    {
        return Tournoi::query()
            ->where('statut', StatutTournoi::Ouvert)
            ->whereDoesntHave('equipes', fn (Builder $query) => $query->where('president_id', Filament::auth()->id()))
            ->orderBy('date_debut')
            ->get();
    }

    public static function resumeDuTournoi(?Tournoi $tournoi): ?string
    {
        if ($tournoi === null) {
            return null;
        }

        $montant = (int) $tournoi->montant_inscription;

        return collect([
            'Frais d’inscription : '.($montant > 0 ? number_format($montant, 0, ',', ' ').' F' : 'gratuit'),
            ($places = $tournoi->placesRestantes()) > 0 ? 'Places restantes : '.$places : 'Complet : votre équipe entre en liste d’attente et prend la prochaine place libre',
            match (true) {
                $places === 0 || $montant === 0 => null,
                $tournoi->fraisEnLigne() => 'Vous payez en ligne juste après : l’équipe est inscrite dès le paiement confirmé.',
                default => 'L’organisation confirme l’inscription après réception du paiement.',
            },
        ])->filter()->implode(' · ');
    }

    /**
     * Matchs de l'équipe, journée par journée : adversaire, score ou date.
     *
     * @return list<string>
     */
    public static function matchsDe(Equipe $equipe): array
    {
        return static::requeteDesMatchs($equipe)
            ->orderByRaw('case when tour is null then 0 else 1 end')->orderBy('journee')->orderBy('tour')->orderBy('numero')
            ->get()->map(fn (Rencontre $rencontre): string => static::ligneDeMatch($rencontre))->all();
    }

    /**
     * Pour l'accueil : le match en direct, le prochain et le dernier résultat.
     *
     * @return list<string>
     */
    public static function matchsDuMoment(Equipe $equipe): array
    {
        $matchs = static::requeteDesMatchs($equipe)->orderBy('date_heure')->get();
        $lignes = array_filter([
            'En direct' => $matchs->firstWhere('statut', StatutRencontre::EnCours),
            'Prochain match' => $matchs->first(fn (Rencontre $rencontre): bool => $rencontre->statut === StatutRencontre::Planifie && $rencontre->date_heure !== null),
            'Dernier résultat' => $matchs->where('statut', StatutRencontre::Termine)->last(),
        ]);

        if ($lignes === []) {
            return [match ($equipe->statut) {
                StatutEquipe::EnAttente => $equipe->fraisAPayerEnLigne() ? 'Payez les frais d’inscription pour confirmer votre place.' : 'L’organisation examine votre inscription : vous recevrez sa réponse par e-mail.',
                StatutEquipe::ListeAttente => 'Le tournoi est complet : vous serez prévenu par e-mail dès qu’une place se libère.',
                StatutEquipe::Inscrite => 'Votre équipe est inscrite. Ajoutez vos joueurs : le calendrier s’affichera ici.',
                default => 'Ouvrez votre inscription pour voir le détail.',
            }];
        }

        return array_map(fn (string $titre, Rencontre $rencontre): string => $titre.' : '.static::ligneDeMatch($rencontre), array_keys($lignes), $lignes);
    }

    /**
     * @return Builder<Rencontre>
     */
    private static function requeteDesMatchs(Equipe $equipe): Builder
    {
        return Rencontre::query()
            ->with(['equipeDomicile', 'equipeExterieur'])
            ->where(fn ($query) => $query->where('equipe_domicile_id', $equipe->id)->orWhere('equipe_exterieur_id', $equipe->id))
            ->publies();
    }

    private static function ligneDeMatch(Rencontre $rencontre): string
    {
        return (! $rencontre->estDePoule() ? $rencontre->libellePhase().' · ' : ($rencontre->journee ? 'J'.$rencontre->journee.' · ' : ''))
                .$rencontre->equipeDomicile->nom.' '.($rencontre->score() ?? 'contre').' '.$rencontre->equipeExterieur->nom
                .' · '.($rencontre->texteForfait() ?? ($rencontre->statut->aCommence() || ! $rencontre->date_heure
                    ? $rencontre->statut->getLabel()
                    : $rencontre->date_heure->translatedFormat('D j M à H\hi').($rencontre->terrain ? ', '.$rencontre->terrain : '')));
    }

    public static function getRelations(): array
    {
        return [
            JoueursRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquipes::route('/'),
            'create' => CreateEquipe::route('/inscrire'),
            'view' => ViewEquipe::route('/{record}'),
        ];
    }
}
