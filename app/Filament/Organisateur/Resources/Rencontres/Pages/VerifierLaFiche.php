<?php

namespace App\Filament\Organisateur\Resources\Rencontres\Pages;

use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\FicheCochee;
use App\Models\Rencontre;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\VerificationFiche;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Vérification de la fiche de match cochée (reprise de Mondialito Sports : VerifierFiche) : on prend la photo de la
 * fiche remplie, le navigateur lit les cases, le serveur compare avec les buts et cartons enregistrés.
 *
 * @property-read Rencontre $record
 */
class VerifierLaFiche extends Page
{
    use InteractsWithRecord;
    use WithFileUploads;

    protected static string $resource = RencontreResource::class;

    protected static ?string $breadcrumb = 'Vérifier la fiche';

    /**
     * Photo réduite (≈ 1600 px) gardée avec la vérification.
     */
    public ?TemporaryUploadedFile $photo = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $resultat = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $rencontre = $parameters['record'] ?? null;

        return $rencontre instanceof Rencontre && Resultats::peutGerer(Filament::auth()->user(), $rencontre);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Vérifier la fiche du match';
    }

    public function getSubheading(): ?string
    {
        return collect([$this->record->affiche(), $this->record->score() ? 'score enregistré '.$this->record->score() : null])->filter()->implode(' · ');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ficheACocher')->label('Fiche à cocher (PDF)')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (): string => $this->urlDeLaFiche(), shouldOpenInNewTab: true),
            Action::make('feuille')->label('Feuille du match')->icon(Heroicon::OutlinedArrowLeft)->color('gray')
                ->url(fn (): string => RencontreResource::getUrl('feuille', ['record' => $this->record])),
        ];
    }

    /**
     * Fiches imprimées pour ce match, la plus récente d'abord.
     *
     * @return Collection<int, FicheCochee>
     */
    private function fiches(): Collection
    {
        return FicheCochee::query()->where('rencontre_id', $this->record->id)->latest('id')->limit(10)->get();
    }

    /**
     * @param  array<int, float|int|string>  $valeurs  part foncée de chaque case, dans l'ordre du layout
     */
    public function comparer(?string $code, array $valeurs, VerificationFiche $service): void
    {
        abort_unless(Resultats::peutGerer(Filament::auth()->user(), $this->record), 403);

        $fiche = ($code ? FicheCochee::query()->where('rencontre_id', $this->record->id)->where('code', strtoupper($code))->first() : null) ?? $this->fiches()->first();

        if (! $fiche) {
            $this->resultat = ['erreur' => 'Aucune fiche à cocher n’a été imprimée pour ce match : imprimez-la d’abord.'];

            return;
        }

        if ($code && strtoupper($code) !== $fiche->code) {
            $this->resultat = ['erreur' => 'Cette fiche appartient à un autre match.'];

            return;
        }

        $this->validate(['photo' => ['nullable', 'image', 'mimes:jpg,jpeg', 'max:4096']]);
        $chemin = null;

        if ($this->photo) {
            $chemin = 'fiches/match-'.$this->record->id.'-'.$fiche->code.'-'.Str::random(6).'.jpg';
            Storage::disk('local')->put($chemin, (string) file_get_contents($this->photo->getRealPath()));

            if ($fiche->photo && $fiche->photo !== $chemin) {
                Storage::disk('local')->delete($fiche->photo);   // une seule photo par fiche
            }
        }

        try {
            $resultat = $service->verifier($fiche, array_map('floatval', array_slice($valeurs, 0, 2000)), Filament::auth()->user(), $chemin);
        } catch (InvalidArgumentException $exception) {
            $this->resultat = ['erreur' => $exception->getMessage()];

            return;
        }

        $this->photo = null;
        $this->resultat = $resultat + ['code' => $fiche->code];
        unset($this->cachedSchemas['content']);
    }

    private function urlDeLaFiche(): string
    {
        return route('rencontre.fiche.pdf', ['organisation' => $this->record->tournoi->organisation, 'rencontre' => $this->record]);
    }

    public function content(Schema $schema): Schema
    {
        $fiches = $this->fiches();
        $verifiee = $fiches->firstWhere('verifiee_at', '!=', null);

        return $schema->components([
            ...($verifiee ? [Callout::make('Fiche vérifiée le '.$verifiee->verifiee_at->translatedFormat('j F à H\hi').' : tout concorde.')->success()] : []),
            Section::make('Comment faire')->key('etapes')->compact()->schema([
                Text::make('1. Imprimez la fiche à cocher : une page A4 paysage, avec les joueurs des deux équipes.'),
                Text::make('2. Cochez pendant le match : une croix par but, par carton. Rien à écrire.'),
                Text::make('3. Photographiez-la : toute la feuille, à plat, les 4 carrés noirs visibles.'),
            ]),
            View::make('filament.organisateur.verifier-la-fiche')->key('lecteur')->viewData([
                'layouts' => $fiches->mapWithKeys(fn (FicheCochee $fiche): array => [$fiche->code => collect($fiche->layout)->only(['w', 'h', 'marqueurs', 'cases'])])->all(),
                'module' => rescue(fn () => Vite::asset('resources/js/lecture-fiche.js'), null, false),
                'urlFiche' => $this->urlDeLaFiche(),
                'aUneFiche' => $fiches->isNotEmpty(),
            ]),
            ...$this->blocResultat(),
        ]);
    }

    /**
     * @return list<Callout>
     */
    private function blocResultat(): array
    {
        $resultat = $this->resultat;

        if (! $resultat) {
            return [];
        }

        if (isset($resultat['erreur'])) {
            return [Callout::make($resultat['erreur'])->danger()];
        }

        [$domicile, $exterieur] = $resultat['score_fiche'];

        if ($resultat['conforme']) {
            return [Callout::make('La fiche concorde avec le match')
                ->description($resultat['coches'].' case(s) cochée(s) · score d’après la fiche '.$domicile.'-'.$exterieur.'. Fiche marquée vérifiée.')
                ->success()];
        }

        return [Callout::make(count($resultat['ecarts']).' écart(s) entre la fiche et le match')
            ->description('Score d’après la fiche : '.$domicile.'-'.$exterieur.'. Corrigez le match (ou la fiche), puis reprenez la photo. '
                .implode(' ', array_map(fn (string $ecart): string => '• '.$ecart, $resultat['ecarts'])))
            ->warning()];
    }
}
