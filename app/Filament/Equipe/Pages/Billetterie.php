<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\Fonction;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Support\Billetterie\Billetterie as GestionDesBillets;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Billets en vente (repris de Mondialito Sports) : tout compte vérifié achète, avec un nom par billet.
 */
class Billetterie extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?string $title = 'Billetterie';

    protected static ?int $navigationSort = 21;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && $organisation->aLaFonction(Fonction::Billetterie);
    }

    public function content(Schema $schema): Schema
    {
        $offres = OffreBillet::query()->enVente()->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->orderBy('id')->get();

        if ($offres->isEmpty()) {
            return $schema->components([Callout::make('Aucun billet en vente')->description('Les billets des tournois apparaîtront ici.')->info()]);
        }

        return $schema->components($offres->map(function (OffreBillet $offre): Component {
            $motif = $offre->motifFermee();
            $restantes = $offre->placesRestantes();

            return Section::make($offre->libelle)
                ->description(collect([$offre->tournoi->nom, $offre->match(), $offre->prixAffiche(), $restantes === null ? null : 'Places restantes : '.$restantes])->filter()->implode(' · '))
                ->schema(array_values(array_filter([
                    $offre->description ? Text::make($offre->description) : null,
                    $motif ? Text::make($motif) : View::make('filament.equipe.acheter')->viewData(['offre' => $offre]),
                ])));
        })->all());
    }

    /**
     * Une seule action pour toutes les offres ; le lien d'achat de la page publique l'ouvre directement.
     */
    public function acheterAction(): Action
    {
        return Action::make('acheter')
            ->label(fn (array $arguments): string => $this->offre($arguments)?->prix ? 'Acheter' : 'Réserver')
            ->modalHeading(fn (array $arguments): string => $this->offre($arguments)?->libelle ?? 'Billets')
            ->modalDescription(fn (array $arguments): ?string => $this->offre($arguments)?->motifFermee())
            ->modalSubmitActionLabel(fn (array $arguments): string => $this->offre($arguments)?->prix ? 'Continuer vers le paiement' : 'Réserver')
            ->schema(fn (array $arguments): array => ($offre = $this->offre($arguments)) ? [
                Select::make('quantite')->label('Nombre de billets')->required()->live()->default(1)->selectablePlaceholder(false)
                    ->options(array_combine($choix = range(1, max(1, min($offre->max_par_commande, $offre->placesRestantes() ?? $offre->max_par_commande))), $choix)),
                Group::make()->schema(fn (Get $get): array => array_map(
                    fn (int $i): TextInput => TextInput::make('titulaires.'.$i)->label($i === 0 ? 'Nom inscrit sur le billet 1' : 'Nom inscrit sur le billet '.($i + 1))
                        ->required()->minLength(3)->maxLength(120)->placeholder('Prénom et nom')->default($i === 0 ? Filament::auth()->user()->name : null),
                    range(0, max(1, min($offre->max_par_commande, (int) $get('quantite'))) - 1),
                )),
                TextInput::make('code')->label('Code de réduction (facultatif)')->maxLength(30)->visible($offre->prix > 0),
                Text::make(fn (Get $get): string => $offre->prix > 0 ? 'Total, avant réduction : '.Paiement::francs($offre->prix * max(1, (int) $get('quantite'))) : 'Entrée gratuite.'),
            ] : [])
            ->action(function (array $arguments, array $data): void {
                $offre = $this->offre($arguments) ?? abort(404);
                $client = Filament::auth()->user();
                $cle = 'billets:'.$client->id;
                abort_if(RateLimiter::tooManyAttempts($cle, 10), 429);
                RateLimiter::hit($cle, 300);

                try {
                    $commande = GestionDesBillets::commander($offre, $client, (int) $data['quantite'], $data['titulaires'] ?? [], $data['code'] ?? null, is_string($arguments['par'] ?? null) ? $arguments['par'] : null);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                if ($commande->statut === 'payee') {
                    Notification::make()->success()->title('Vos billets sont prêts : présentez le QR code à l’entrée.')->send();
                    $this->redirect(MesBillets::getUrl());

                    return;
                }

                $this->redirect(PagePaiement::urlDe($commande->paiements()->latest('id')->firstOrFail()));
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function offre(array $arguments): ?OffreBillet
    {
        $ulid = $arguments['offre'] ?? null;

        return is_string($ulid) ? OffreBillet::query()->enVente()->where('ulid', $ulid)->first() : null;
    }
}
