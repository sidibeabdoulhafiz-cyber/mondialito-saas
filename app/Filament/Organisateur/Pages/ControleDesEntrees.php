<?php

namespace App\Filament\Organisateur\Pages;

use App\Enums\Fonction;
use App\Filament\Support\Rubrique;
use App\Models\Billet;
use App\Models\Licence;
use App\Models\Organisation;
use App\Support\Billetterie\Billetterie;
use App\Support\Billetterie\ControleHorsLigne;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Vite;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Contrôle à l'entrée (repris de Mondialito Sports) : la caméra du téléphone lit les QR codes des billets et des
 * licences ; sinon on tape le numéro. Réservé aux administrateurs et aux contrôleurs.
 */
class ControleDesEntrees extends Page
{
    protected static ?string $slug = 'controle';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $title = 'Contrôle des entrées';

    protected static ?int $navigationSort = 63;

    protected string $view = 'filament.organisateur.controle-des-entrees';

    #[Locked]
    public ?int $billetId = null;

    #[Locked]
    public ?int $licenceId = null;

    public string $numero = '';

    #[Locked]
    public ?bool $resultat = null;

    #[Locked]
    public string $message = '';

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && ($organisation->roleDe(Filament::auth()->user())?->peutControler() ?? false)
            && ($organisation->aLaFonction(Fonction::Billetterie) || $organisation->aLaFonction(Fonction::Licences));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sansConnexion')->label('Contrôle sans connexion')->icon(Heroicon::OutlinedSignalSlash)->color('gray')
                ->visible(fn (): bool => ControleHorsLigne::estPermis(Filament::getTenant(), Filament::auth()->user()))
                ->url(fn (): string => route('controle.hors-ligne', Filament::getTenant())),
        ];
    }

    public function mount(): void
    {
        // QR code ouvert avec l'appareil photo du téléphone : la page s'ouvre sur ce billet.
        $code = request()->query('billet');

        if (is_string($code) && $code !== '') {
            $this->chercherBillet('code', $code);
        }
    }

    /**
     * Texte lu par la caméra : lien d'un billet, lien d'une licence, ou numéro.
     */
    public function ouvrir(string $texte): void
    {
        $this->suivant();
        $texte = trim(mb_substr($texte, 0, 500));
        parse_str((string) parse_url($texte, PHP_URL_QUERY), $parametres);
        $chemin = (string) parse_url($texte, PHP_URL_PATH);

        if (str_ends_with($chemin, '/controle') && is_string($parametres['billet'] ?? null)) {
            $this->chercherBillet('code', $parametres['billet']);

            return;
        }

        $this->numero = preg_match('#/licence/([A-Za-z0-9\-]{4,30})$#', $chemin, $licence) ? $licence[1] : mb_substr($texte, 0, 30);
        $this->chercher();
    }

    public function chercher(): void
    {
        $numero = mb_strtoupper(trim($this->numero));
        $this->suivant();

        if ($numero === '') {
            return;
        }

        if (preg_match('/^MS-\d{4}-/', $numero)) {
            $this->licenceId = Licence::query()->where('numero_licence', $numero)->value('id');

            if (! $this->licenceId) {
                [$this->resultat, $this->message] = [false, 'Aucune licence de votre organisation ne porte le numéro '.$numero.'.'];
            }

            return;
        }

        $this->chercherBillet('numero', str_starts_with($numero, 'B-') ? $numero : 'B-'.$numero);
    }

    public function valider(): void
    {
        abort_unless(static::canAccess(), 403);
        [$this->resultat, $this->message] = Billetterie::valider(Billet::query()->findOrFail($this->billetId), Filament::auth()->user());
    }

    public function suivant(): void
    {
        $this->reset(['billetId', 'licenceId', 'numero', 'resultat', 'message']);
    }

    private function chercherBillet(string $colonne, string $valeur): void
    {
        $billet = Billet::query()->where($colonne, $valeur)->first();
        $this->billetId = $billet?->id;

        [$this->resultat, $this->message] = match (true) {
            $billet === null => [false, 'Billet inconnu : il n’a pas été émis par votre organisation.'],
            $billet->statut === 'annule' => [false, 'Billet annulé : entrée refusée.'],
            $billet->statut === 'utilise' => [false, 'Billet déjà utilisé le '.$billet->utilise_at?->translatedFormat('j F à H\hi').'.'],
            default => [null, ''],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'billet' => $this->billetId ? Billet::query()->with(['offre.tournoi', 'offre.rencontre.equipeDomicile', 'offre.rencontre.equipeExterieur'])->find($this->billetId) : null,
            'licence' => $this->licenceId ? Licence::query()->with(['joueur', 'equipe', 'tournoi'])->find($this->licenceId) : null,
            'module' => rescue(fn (): string => Vite::asset('resources/js/scanneur.js'), null, false),
        ];
    }
}
