<?php

namespace App\Filament\Organisateur\Resources\DemandesContact;

use App\Filament\Organisateur\Resources\DemandesContact\Pages\ManageDemandesContact;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\DemandeContact;
use App\Models\HistoriqueContact;
use App\Models\User;
use App\Support\Contact\Contact;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Messages reçus par le formulaire de contact (repris de Mondialito Sports), suivis par le staff.
 */
class DemandeContactResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = DemandeContact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $modelLabel = 'message';

    protected static ?string $navigationLabel = 'Messages reçus';

    protected static ?string $slug = 'messages';

    protected static ?int $navigationSort = 65;

    public static function canViewAny(): bool
    {
        return Filament::getTenant()?->roleDe(auth()->user())?->estStaff() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = DemandeContact::query()->where('statut', 'nouvelle')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function table(Table $table): Table
    {
        $couleurs = ['nouvelle' => 'danger', 'en_cours' => 'warning', 'en_attente' => 'info', 'traitee' => 'success', 'archivee' => 'gray'];

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('sujet')->weight('bold')->searchable(['sujet', 'nom', 'email', 'reference'])->wrap()
                    ->description(fn (DemandeContact $record): string => $record->nom.' · '.$record->reference),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (string $state): string => DemandeContact::STATUTS[$state] ?? $state)
                    ->color(fn (string $state): string => $couleurs[$state] ?? 'gray'),
                TextColumn::make('assigne.name')->label('Suivie par')->placeholder('—')->visibleFrom('lg'),
                TextColumn::make('created_at')->label('Reçu le')->dateTime('d/m H:i')->visibleFrom('md'),
            ])
            ->filters([SelectFilter::make('statut')->options(DemandeContact::STATUTS)])
            ->recordAction('lire')
            ->recordActions([
                Action::make('lire')->label('Lire')->icon(Heroicon::OutlinedEnvelopeOpen)->iconButton()
                    ->modalHeading(fn (DemandeContact $record): string => $record->sujet)
                    ->modalDescription(fn (DemandeContact $record): string => $record->nom.' · '.$record->email.($record->telephone ? ' · '.$record->telephone : '').' · '.$record->reference)
                    ->schema(fn (DemandeContact $record): array => [
                        Text::make(new HtmlString(nl2br(e($record->message)))),
                        Text::make(new HtmlString(static::historique($record))),
                    ])
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                    ->mountUsing(function (DemandeContact $record): void {
                        if ($record->statut === 'nouvelle') {
                            Contact::changerStatut($record, auth()->user(), 'en_cours');
                        }
                    }),
                ActionGroup::make([
                    Action::make('repondre')->label('Répondre par e-mail')->icon(Heroicon::OutlinedPaperAirplane)
                        ->schema([
                            Textarea::make('texte')->label('Réponse')->required()->rows(6)->maxLength(5000),
                            FileUpload::make('piece')->label('Pièce jointe (facultative)')->storeFiles(false)->maxSize(5120)
                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                                ->helperText('PDF ou image, 5 Mo au plus.'),
                        ])
                        ->action(function (DemandeContact $record, array $data): void {
                            Contact::repondre($record, auth()->user(), $data['texte'], $data['piece'] ?? null)
                                ? Notification::make()->success()->title('Réponse envoyée à '.$record->email.'.')->send()
                                : Notification::make()->danger()->title('La réponse n’est pas partie (voir le journal des e-mails).')->send();
                        }),
                    Action::make('assigner')->label('Assigner')->icon(Heroicon::OutlinedUserCircle)
                        ->fillForm(fn (DemandeContact $record): array => ['assigne_a' => $record->assigne_a])
                        ->schema([Select::make('assigne_a')->label('Suivie par')->placeholder('Personne')->native(false)
                            ->options(fn (): array => Filament::getTenant()->membres()->get()
                                ->filter(fn (User $user): bool => Filament::getTenant()->roleDe($user)?->estStaff() ?? false)->pluck('name', 'id')->all())])
                        ->action(function (DemandeContact $record, array $data): void {
                            Contact::assigner($record, auth()->user(), filled($data['assigne_a'] ?? null) ? (int) $data['assigne_a'] : null);
                            Notification::make()->success()->title('Assignation enregistrée.')->send();
                        }),
                    Action::make('noter')->label('Note interne')->icon(Heroicon::OutlinedPencilSquare)
                        ->schema([Textarea::make('note')->required()->rows(4)->maxLength(5000)])
                        ->action(function (DemandeContact $record, array $data): void {
                            Contact::noter($record, auth()->user(), $data['note']);
                            Notification::make()->success()->title('Note ajoutée.')->send();
                        }),
                    Action::make('statut')->label('Changer le statut')->icon(Heroicon::OutlinedArrowPath)
                        ->fillForm(fn (DemandeContact $record): array => ['statut' => $record->statut])
                        ->schema([Select::make('statut')->options(DemandeContact::STATUTS)->required()->native(false)])
                        ->action(function (DemandeContact $record, array $data): void {
                            Contact::changerStatut($record, auth()->user(), $data['statut']);
                            Notification::make()->success()->title('Statut : '.$record->libelleStatut().'.')->send();
                        }),
                ]),
            ])
            ->emptyStateHeading('Aucun message')
            ->emptyStateDescription('Les messages envoyés depuis la page « Contact » de votre site arrivent ici.');
    }

    private static function historique(DemandeContact $demande): string
    {
        $libelles = ['creation' => 'Reçu', 'reponse' => 'Réponse envoyée', 'echec' => 'Réponse non partie', 'note' => 'Note interne', 'statut' => 'Statut', 'assignation' => 'Assignation'];

        return '<ul style="font-size:.875rem;opacity:.85">'.$demande->historique()->with('user')->get()->map(fn (HistoriqueContact $etape): string => '<li><strong>'.e($libelles[$etape->type] ?? $etape->type).'</strong> · '
            .e($etape->created_at->format('d/m H:i')).($etape->user ? ' · '.e($etape->user->name) : '').($etape->contenu ? '<br>'.nl2br(e($etape->contenu)) : '')
            .($etape->piece_jointe ? '<br><a class="underline" href="'.e(route('contact.piece', ['organisation' => $demande->organisation, 'historique' => $etape->id])).'">Pièce jointe : '.e($etape->piece_jointe_nom ?? 'fichier').'</a>' : '').'</li>')->implode('').'</ul>';
    }

    public static function getPages(): array
    {
        return ['index' => ManageDemandesContact::route('/')];
    }
}
