<?php

namespace App\Filament\Equipe\Pages;

use App\Models\Billet;
use App\Models\CommandeBillet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Billets et commandes du compte connecté (repris de Mondialito Sports).
 */
class MesBillets extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $title = 'Mes billets';

    protected static ?int $navigationSort = 22;

    /**
     * Un acheteur retrouve ses billets même si la billetterie a été fermée depuis.
     */
    public static function canAccess(): bool
    {
        return Billetterie::canAccess() || (Filament::getTenant() !== null && CommandeBillet::query()->where('user_id', Filament::auth()->id())->exists());
    }

    public function content(Schema $schema): Schema
    {
        $commandes = CommandeBillet::query()->where('user_id', Filament::auth()->id())->with(['offre.tournoi', 'offre.rencontre.equipeDomicile', 'offre.rencontre.equipeExterieur', 'billets', 'paiements'])
            ->latest('id')->limit(50)->get();

        if ($commandes->isEmpty()) {
            return $schema->components([Callout::make('Aucun billet')->description('Les billets que vous prenez dans « Billetterie » apparaîtront ici.')->info()]);
        }

        return $schema->components($commandes->map(fn (CommandeBillet $commande): Section => Section::make($commande->offre->libelle)
            ->description(collect([$commande->offre->tournoi->nom, $commande->offre->match(), $commande->libelleStatut()])->filter()->implode(' · '))
            ->schema($commande->billets->isEmpty()
                ? [Text::make(implode(', ', $commande->titulaires))]
                : $commande->billets->map(fn (Billet $billet): Text => Text::make($billet->titulaire.' · '.$billet->numero.' · '.$billet->libelleStatut()))->all())
            ->footerActions(array_values(array_filter([
                $commande->billets->contains('statut', 'valide')
                    ? Action::make('voir'.$commande->id)->label('Voir ou imprimer les QR codes')
                        ->url(route('billets.imprimer', ['organisation' => Filament::getTenant()->slug, 'commande' => $commande->ulid])) : null,
                $commande->statut === 'en_attente' && ($paiement = $commande->paiements->sortByDesc('id')->first())
                    ? Action::make('payer'.$commande->id)->label('Payer ou annuler')->url(PagePaiement::urlDe($paiement)) : null,
            ]))))->all());
    }
}
