<?php

namespace App\Filament\Plateforme\Resources\Organisations\Pages;

use App\Enums\Fonction;
use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Support\Organisations\Moderation;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Illuminate\Support\Facades\DB;

/**
 * Tout ce que la plateforme sait d'un organisateur, sur une page : qui il est, ce qu'il fait, ce qu'il a le droit d'utiliser.
 */
class VoirOrganisation extends ViewRecord
{
    protected static string $resource = OrganisationResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->nom;
    }

    public function getSubheading(): string
    {
        $organisation = $this->getRecord();

        return collect([$organisation->statut->libelle(), $organisation->motif_suspension, $organisation->slug.'.'.config('app.domaine')])->filter()->implode(' · ');
    }

    public function getBreadcrumb(): string
    {
        return 'Fiche';
    }

    protected function getHeaderActions(): array
    {
        [$entrer, $acces, $forfait, $corriger, $proprietaire, $voir, $retirerNiveau, $suspendre, $reactiver] = OrganisationResource::gestes();

        return [...OrganisationResource::decisions(), $entrer, $acces, ActionGroup::make([$forfait, $corriger, $proprietaire, $voir, $retirerNiveau, $suspendre, $reactiver])->label('Plus')->button()->color('gray')];
    }

    public function infolist(Schema $schema): Schema
    {
        $organisation = $this->getRecord();
        $ventes = DB::table('ecritures')->where('organisation_id', $organisation->id)->where('est_test', false)->selectRaw('coalesce(sum(brut), 0) as brut, coalesce(sum(commission), 0) as commission')->first();
        $compter = fn (string $table): int => DB::table($table)->where('organisation_id', $organisation->id)->count();
        $du = (int) DB::table('factures')->where('organisation_id', $organisation->id)->where('statut', 'a_payer')->sum('total');
        $texte = fn (string $nom, string $libelle, mixed $etat): TextEntry => TextEntry::make($nom)->label($libelle)->state($etat)->placeholder('Non renseigné');
        $chiffre = fn (string $nom, string $libelle, int|string $etat): TextEntry => $texte($nom, $libelle, $etat)->size(TextSize::Large)->weight(FontWeight::Bold);

        return $schema->columns(1)->components([
            Section::make('En chiffres')->columns(['default' => 2, 'lg' => 6])->schema([
                $chiffre('nombre_tournois', 'Tournois', $compter('tournois')),
                $chiffre('nombre_equipes', 'Équipes', $compter('equipes')),
                $chiffre('nombre_joueurs', 'Joueurs', $compter('joueurs')),
                $chiffre('ventes', 'Ventes réelles', Paiement::francs((int) $ventes->brut)),
                $chiffre('commission', 'Commission', Paiement::francs((int) $ventes->commission)),
                $chiffre('du', 'Factures à payer', Paiement::francs($du))->color($du > 0 ? 'danger' : null),
            ]),
            Section::make('Fiche')->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                $texte('proprietaire', 'Propriétaire', ($proprietaire = Moderation::proprietaire($organisation)) ? $proprietaire->name.' · '.$proprietaire->email : null),
                TextEntry::make('email')->label('E-mail de contact')->placeholder('Non renseigné')->copyable(),
                TextEntry::make('telephone')->label('Téléphone')->placeholder('Non renseigné')->url(fn (?string $state): ?string => $state ? 'tel:'.preg_replace('/\s+/', '', $state) : null),
                TextEntry::make('ville')->label('Ville')->placeholder('Non renseignée'),
                $texte('niveau', 'Niveau', $organisation->niveau->libelle()),
                $texte('creee', 'Créée le', $organisation->created_at->translatedFormat('j F Y')),
                $texte('parrain', 'Parrainée par', $organisation->parraineePar?->nom)->placeholder('Personne'),
                $texte('filleules', 'Organisations parrainées', $organisation->filleules()->count()),
                TextEntry::make('presentation')->label('Présentation')->placeholder('Aucune')->columnSpanFull(),
            ]),
            Section::make('Forfait et accès')->columns(['default' => 1, 'sm' => 2])->schema([
                $texte('forfait', 'Forfait', $organisation->forfait ? $organisation->forfait->nom.' · '.$organisation->forfait->prixAffiche() : 'Pilote, sans limite'),
                $texte('offert', 'Abonnement offert jusqu’au', $organisation->abonnement_offert_jusquau?->format('d/m/Y'))->placeholder('Non offert'),
                $texte('regles', 'Réglé pour cette organisation', $this->fonctions(forcees: true))->badge()->color(fn (string $state): string => str_starts_with($state, 'Fermé') ? 'danger' : 'success')->placeholder('Rien : tout suit le forfait')->columnSpanFull(),
                $texte('fermees', 'Non compris dans son forfait', $this->fonctions(forcees: false))->badge()->color('gray')->placeholder('Aucune')->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * @return list<string>
     */
    private function fonctions(bool $forcees): array
    {
        /** @var Organisation $organisation */
        $organisation = $this->getRecord();
        $reglees = $organisation->fonctions_forcees ?? [];

        return collect(Fonction::cases())
            ->filter(fn (Fonction $fonction): bool => $forcees ? isset($reglees[$fonction->value]) : ! isset($reglees[$fonction->value]) && ! $organisation->accesPrevu($fonction))
            ->map(fn (Fonction $fonction): string => ($forcees ? ($reglees[$fonction->value] ? 'Ouvert : ' : 'Fermé : ') : '').$fonction->libelle())->values()->all();
    }
}
