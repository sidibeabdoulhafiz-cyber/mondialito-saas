<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\StatutPaiement;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleTest;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Suivi d'un paiement (repris de Mondialito Sports) : montant, paiement en ligne, état. C'est aussi la page de retour du
 * prestataire : à chaque ouverture, le serveur lui redemande l'état du paiement.
 */
class PagePaiement extends Page
{
    protected static ?string $slug = 'paiement';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public int $paiementId;

    public static function urlDe(Paiement $paiement): string
    {
        return static::getUrl(['reference' => $paiement->reference], panel: 'equipe', tenant: Organisation::query()->findOrFail($paiement->organisation_id));
    }

    public function mount(): void
    {
        $paiement = Paiement::query()->where('reference', request()->string('reference')->toString())->where('user_id', Filament::auth()->id())->firstOrFail();
        $this->paiementId = $paiement->id;
        Paiements::verifier($paiement);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Paiement '.$this->paiement()->reference;
    }

    public function content(Schema $schema): Schema
    {
        $paiement = $this->paiement();
        $enTest = $this->peutSimuler($paiement);
        $suivi = $paiement->payable->suiviPaiement();

        return $schema->components([
            Section::make($paiement->payable->libellePaiement())->description($paiement->montantAffiche().', tout compris')->schema(array_values(array_filter([
                match ($paiement->statut) {
                    StatutPaiement::EnAttente => Text::make($suivi['attente']),
                    StatutPaiement::Valide => Callout::make('Paiement confirmé')->description($suivi['confirme'])->success(),
                    default => Callout::make('Paiement '.mb_strtolower($paiement->statut->getLabel()))->info(),
                },
                $enTest ? Callout::make('Paiement de test')->description('Aucun argent n’est débité. Choisissez vous-même le résultat du paiement avec les boutons ci-dessus.')->warning() : null,
            ]))),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('payer')->label('Payer maintenant')
                ->visible(fn (): bool => $this->paiement()->statut === StatutPaiement::EnAttente && ! $this->peutSimuler($this->paiement()))
                ->action(fn () => $this->tenter(fn () => $this->redirect(Paiements::ouvrir($this->paiement(), Filament::auth()->user())))),
            Action::make('simulerReussi')->label('Simuler un paiement réussi')->color('success')
                ->visible(fn (): bool => $this->peutSimuler($this->paiement()))->action(fn () => $this->simuler(true)),
            Action::make('simulerEchoue')->label('Simuler un échec')->color('gray')
                ->visible(fn (): bool => $this->peutSimuler($this->paiement()))->action(fn () => $this->simuler(false)),
            Action::make('annuler')->label('Annuler l’achat')->color('danger')->link()->requiresConfirmation()
                ->modalDescription('Rien n’est débité et votre achat est abandonné.')
                ->visible(fn (): bool => $this->paiement()->statut === StatutPaiement::EnAttente)
                ->action(fn () => $this->tenter(function (): void {
                    Paiements::annulerParClient($this->paiement(), Filament::auth()->user());
                    Notification::make()->success()->title('Achat annulé.')->send();
                    $this->redirect($this->paiement()->payable->suiviPaiement()['url']);
                })),
            Action::make('retour')->label(fn (): string => $this->paiement()->payable->suiviPaiement()['libelle'])->color('gray')
                ->visible(fn (): bool => $this->paiement()->statut !== StatutPaiement::EnAttente)->url(fn (): string => $this->paiement()->payable->suiviPaiement()['url']),
        ];
    }

    private function simuler(bool $reussi): void
    {
        $paiement = $this->paiement();
        app(PasserelleTest::class)->simuler($paiement, $reussi);
        Paiements::verifier($paiement);

        $reussi
            ? Notification::make()->success()->title('Paiement de test réussi.')->send()
            : Notification::make()->warning()->title('Paiement de test échoué : vous pouvez réessayer.')->send();
        $this->redirect(static::urlDe($paiement));
    }

    private function tenter(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }
    }

    private function peutSimuler(Paiement $paiement): bool
    {
        return PasserelleTest::estAutorisee() && $paiement->statut === StatutPaiement::EnAttente && $paiement->passerelle === 'test' && $paiement->session_id !== null;
    }

    private function paiement(): Paiement
    {
        return Paiement::query()->where('user_id', Filament::auth()->id())->findOrFail($this->paiementId);
    }
}
