<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\StatutPaiement;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\RegleCommission;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleWave;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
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
        // Achat fait sans compte : sa page est sur le site de l'organisation.
        $achat = $paiement->payable;

        if ($paiement->user_id === null && $achat && method_exists($achat, 'lienSansCompte')) {
            return (string) $achat->lienSansCompte();
        }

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
        $suivi = $paiement->suivi();
        $ouverte = $paiement->attendLeClient();
        $wave = $ouverte ? $this->lienWave($paiement) : null;
        $enLigne = $ouverte && ! $wave && Paiements::estOuvert();

        return $schema->components([
            Section::make($paiement->libelle())->description($paiement->montantAffiche().', tout compris')
                // La page se met à jour toute seule tant qu'une réponse est attendue.
                ->extraAttributes(match (true) {
                    $paiement->statut === StatutPaiement::EnVerification => ['wire:poll.30s.visible' => 'actualiser'],
                    $enLigne && $paiement->session_id !== null => ['wire:poll.10s.visible' => 'actualiser'],
                    default => [],
                })
                ->schema(array_values(array_filter([
                    match ($paiement->statut) {
                        StatutPaiement::EnAttente => Text::make($suivi['attente']),
                        StatutPaiement::EnVerification => Callout::make('Reçu envoyé, vérification en cours')->description('L’organisation compare votre reçu (transaction '.$paiement->transaction_id.') avec son compte Wave. Vous n’avez rien d’autre à faire.')->info(),
                        StatutPaiement::Refuse => Callout::make('Reçu refusé')->description($paiement->motif_refus.' Corrigez, puis renvoyez votre reçu.')->danger(),
                        StatutPaiement::Valide => $paiement->est_tardif
                            ? Callout::make('Paiement reçu après l’annulation')->description('Votre achat était déjà annulé : l’organisation doit vous rembourser. Contactez-la avec la référence '.$paiement->reference.'.')->warning()
                            : Callout::make('Paiement confirmé')->description($suivi['confirme'])->success(),
                        default => Callout::make('Paiement '.mb_strtolower($paiement->statut->getLabel()))->info(),
                    },
                    $enLigne && ! Paiements::passerelle()?->estTest() ? Text::make('Vous choisissez Wave, Orange Money, MTN, Moov ou une carte sur la page de paiement sécurisée.') : null,
                    $ouverte && ($enLigne || $wave) ? Text::make($this->repartition($paiement)) : null,
                    $enLigne && $paiement->session_id && ! $this->peutSimuler($paiement) ? Callout::make('Vous avez déjà ouvert la page de paiement')->description('Si vous avez payé, la confirmation arrive ici toute seule dans quelques instants.')->info() : null,
                    $wave ? Callout::make('Deux étapes')->description('1. Payez avec Wave : le montant exact est déjà rempli. 2. Revenez ici et envoyez la capture d’écran du reçu.')->info() : null,
                    $ouverte && ! $enLigne && ! $wave ? Callout::make('Le paiement en ligne est fermé pour le moment')->description('Contactez l’organisation avec la référence '.$paiement->reference.'.')->warning() : null,
                    ($this->peutSimuler($paiement) || ($enLigne && Paiements::passerelle()?->estTest())) ? Callout::make('Paiement de test')->description($this->peutSimuler($paiement)
                        ? 'Aucun argent n’est débité. Choisissez vous-même le résultat du paiement avec les boutons ci-dessus.' : 'Aucun argent réel n’est débité.')->warning() : null,
                ]))),
        ]);
    }

    /**
     * Frais et commission, compris dans le prix affiché (cahier des charges).
     */
    private function repartition(Paiement $paiement): string
    {
        $commission = RegleCommission::tauxPour($paiement->organisation);

        return 'Vous payez exactement '.$paiement->montantAffiche().', rien de plus. Ce prix comprend les frais du moyen de paiement'
            .($commission > 0 ? ' et la commission de la plateforme ('.RegleCommission::pourcent($commission).', soit '.Paiement::francs((int) round($paiement->montant * $commission / 100)).')' : '').'.';
    }

    public function actualiser(): void
    {
        Paiements::verifier($this->paiement());
    }

    private function lienWave(Paiement $paiement): ?string
    {
        $passerelle = Paiements::passerelle();

        return $passerelle instanceof PasserelleWave ? $passerelle->ouvrir($paiement)['url'] : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('payerWave')->label('1. Payer avec Wave')
                ->visible(fn (): bool => $this->paiement()->attendLeClient() && $this->lienWave($this->paiement()) !== null)
                ->url(fn (): ?string => $this->lienWave($this->paiement()), shouldOpenInNewTab: true),
            $this->actionRecu(),
            Action::make('payer')->label('Payer maintenant')
                ->visible(fn (): bool => $this->paiement()->attendLeClient() && Paiements::estOuvert() && $this->lienWave($this->paiement()) === null && ! $this->peutSimuler($this->paiement()))
                ->action(fn () => $this->tenter(fn () => $this->redirect(Paiements::ouvrir($this->paiement(), Filament::auth()->user())))),
            Action::make('simulerReussi')->label('Simuler un paiement réussi')->color('success')
                ->visible(fn (): bool => $this->peutSimuler($this->paiement()))->action(fn () => $this->simuler(true)),
            Action::make('simulerEchoue')->label('Simuler un échec')->color('gray')
                ->visible(fn (): bool => $this->peutSimuler($this->paiement()))->action(fn () => $this->simuler(false)),
            Action::make('annuler')->label('Annuler l’achat')->color('danger')->link()->requiresConfirmation()
                ->modalDescription(fn (): string => $this->paiement()->suivi()['annulation'] ?? 'Rien n’est débité et votre achat est abandonné.')
                ->visible(fn (): bool => $this->paiement()->attendLeClient())
                ->action(fn () => $this->tenter(function (): void {
                    Paiements::annulerParClient($this->paiement(), Filament::auth()->user());
                    Notification::make()->success()->title('Achat annulé.')->send();
                    $this->redirect($this->paiement()->suivi()['url']);
                })),
            Action::make('retour')->label(fn (): string => $this->paiement()->suivi()['libelle'])->color('gray')
                ->visible(fn (): bool => ! $this->paiement()->attendLeClient())->url(fn (): string => $this->paiement()->suivi()['url']),
        ];
    }

    /**
     * Le reçu n'est jamais public : seuls les administrateurs de l'organisation le voient.
     */
    private function actionRecu(): Action
    {
        return Action::make('envoyerRecu')->label('2. Envoyer mon reçu')->color('success')
            ->visible(fn (): bool => $this->paiement()->attendLeClient() && $this->lienWave($this->paiement()) !== null)
            ->modalDescription('Après le paiement, Wave affiche un reçu. Faites-en une capture d’écran et recopiez ses informations.')
            ->schema([
                FileUpload::make('capture')->label('Capture d’écran du reçu')->required()->storeFiles(false)
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(3072)->helperText('JPG, PNG ou WebP, 3 Mo au plus.'),
                TextInput::make('transaction')->label('Numéro de transaction')->required()->maxLength(64)->placeholder('T_ABC123XYZ'),
                TextInput::make('montant')->label('Montant payé (F CFA)')->required()->integer()->minValue(1),
                DateTimePicker::make('recu_le')->label('Date et heure du paiement')->seconds(false),
                TextInput::make('telephone')->label('Numéro qui a payé')->tel()->maxLength(20),
            ])
            ->modalSubmitActionLabel('Envoyer le reçu')
            ->action(function (array $data): void {
                $this->tenter(function () use ($data): void {
                    $capture = is_array($data['capture']) ? reset($data['capture']) : $data['capture'];
                    Paiements::envoyerRecu($this->paiement(), Filament::auth()->user(), (int) $data['montant'], $data['transaction'], $capture,
                        $data['telephone'] ?? null, filled($data['recu_le'] ?? null) ? Carbon::parse($data['recu_le']) : null);
                    Notification::make()->success()->title('Reçu envoyé.')->send();
                    $this->redirect(static::urlDe($this->paiement()));
                });
            });
    }

    private function simuler(bool $reussi): void
    {
        $paiement = $this->paiement();
        Paiements::simuler($paiement, $reussi);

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
        return Paiements::peutSimuler($paiement);
    }

    private function paiement(): Paiement
    {
        return Paiement::query()->where('user_id', Filament::auth()->id())->findOrFail($this->paiementId);
    }
}
