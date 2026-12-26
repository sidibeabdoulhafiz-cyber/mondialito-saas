<?php

namespace App\Http\Controllers;

use App\Enums\Fonction;
use App\Models\Affilie;
use App\Models\Billet;
use App\Models\CommandeBillet;
use App\Models\GainAffilie;
use App\Models\OffreBillet;
use App\Models\Paiement;
use App\Models\Vote;
use App\Models\VoteParticipation;
use App\Support\Billetterie\Billetterie;
use App\Support\OrganisationCourante;
use App\Support\Paiements\Acheteur;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleWave;
use App\Support\Paiements\Prevenir;
use App\Support\QrPng;
use App\Support\Ventes\Achats;
use App\Support\Ventes\Affiliation;
use App\Support\Votes\Votes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Achat sans compte, sur le site de l'organisation : un nom, un e-mail, un téléphone. L'acheteur suit ensuite son achat
 * avec un lien secret, envoyé aussi par e-mail.
 */
class AchatController extends Controller
{
    public function __construct(private readonly OrganisationCourante $courante) {}

    public function commander(Request $request, OffreBillet $offre): RedirectResponse
    {
        abort_unless($this->courante->get()->aLaFonction(Fonction::Billetterie), 404);
        $donnees = $request->validate([...$this->coordonnees(), 'quantite' => ['required', 'integer', 'min:1', 'max:50'], 'titulaires' => ['array', 'max:50'],
            'titulaires.*' => ['nullable', 'string', 'max:120'], 'code' => ['nullable', 'string', 'max:30']]);
        $client = $this->client($request, $donnees);

        // Seul le nom de l'acheteur est exigé : les autres billets prennent le sien s'il ne précise rien.
        $noms = array_map(fn (int $i): string => trim((string) ($donnees['titulaires'][$i] ?? '')) ?: $client->nom.($i > 0 ? ' ('.($i + 1).')' : ''), range(0, (int) $donnees['quantite'] - 1));
        $commande = Billetterie::commander($offre, $client, (int) $donnees['quantite'], $noms, $donnees['code'] ?? null, $request->cookie(Affiliation::COOKIE));

        return $this->ouvrir($commande);
    }

    public function voter(Request $request, Vote $vote): RedirectResponse
    {
        abort_unless($vote->est_publie && ! $vote->estGratuit(), 404);
        $donnees = $request->validate([...$this->coordonnees(), 'candidat' => ['required', 'integer'], 'voix' => ['required', 'integer', 'min:1']]);
        $candidat = $vote->candidats()->whereKey((int) $donnees['candidat'])->firstOrFail();
        $participation = Votes::voter($vote, $candidat, $this->client($request, $donnees), (int) $donnees['voix']);

        return $this->ouvrir($participation);
    }

    /**
     * Suivi de l'achat, et page de retour du prestataire : à chaque ouverture, le serveur lui redemande l'état.
     */
    public function voir(string $cle): Response|RedirectResponse
    {
        $achat = $this->achat($cle);
        $paiement = $this->paiement($achat);

        if ($paiement) {
            Paiements::verifier($paiement);
            $achat->refresh();
        }

        $attend = $paiement?->attendLeClient() ?? false;
        $passerelle = $attend ? Paiements::passerelle() : null;

        return response()->view('organisation.achat', [
            'tournoiDeLaPage' => $achat instanceof CommandeBillet ? $achat->offre?->tournoi : $achat->vote?->tournoi,
            'organisation' => $this->courante->get(),
            'achat' => $achat,
            'paiement' => $paiement,
            'suivi' => $achat->suiviPaiement(),
            'attend' => $attend,
            'motif' => $attend ? $achat->motifNonPayable() : null,
            'wave' => $passerelle instanceof PasserelleWave ? $passerelle->ouvrir($paiement)['url'] : null,
            'ouvert' => $attend && Paiements::estOuvert(),
            'simuler' => $paiement !== null && Paiements::peutSimuler($paiement),
            'billets' => $achat instanceof CommandeBillet ? $achat->billets()->where('statut', 'valide')->orderBy('id')->get() : collect(),
        ])->withHeaders($this->prive());
    }

    /**
     * Un simple lien, et non un formulaire : la politique de sécurité interdit à un formulaire de finir sur un autre site.
     */
    public function payer(string $cle): RedirectResponse
    {
        $achat = $this->achat($cle);

        return $this->tenter($achat, fn (Paiement $paiement): RedirectResponse => redirect()->away(Paiements::ouvrir($paiement, $paiement->user)));
    }

    public function simuler(Request $request, string $cle): RedirectResponse
    {
        $achat = $this->achat($cle);

        return $this->tenter($achat, function (Paiement $paiement) use ($request, $achat): RedirectResponse {
            abort_unless(Paiements::peutSimuler($paiement), 403);
            Paiements::simuler($paiement, $request->boolean('reussi'));

            return $this->retour($achat)->with('succes', $request->boolean('reussi') ? 'Paiement de test réussi.' : 'Paiement de test échoué : vous pouvez réessayer.');
        });
    }

    public function envoyerRecu(Request $request, string $cle): RedirectResponse
    {
        $donnees = $request->validate(['capture' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'], 'transaction' => ['required', 'string', 'max:64'], 'montant' => ['required', 'integer', 'min:1']]);
        $achat = $this->achat($cle);

        return $this->tenter($achat, function (Paiement $paiement) use ($request, $donnees, $achat): RedirectResponse {
            abort_unless(Paiements::passerelle() instanceof PasserelleWave, 403);
            Paiements::envoyerRecu($paiement, $paiement->user, (int) $donnees['montant'], $donnees['transaction'], $request->file('capture'), $achat->client_telephone);

            return $this->retour($achat)->with('succes', 'Reçu envoyé : l’organisation le vérifie.');
        });
    }

    public function annuler(string $cle): RedirectResponse
    {
        $achat = $this->achat($cle);

        return $this->tenter($achat, function (Paiement $paiement) use ($achat): RedirectResponse {
            Paiements::annulerParClient($paiement, $paiement->user);

            return $this->retour($achat)->with('succes', 'Achat annulé.');
        });
    }

    public function billets(string $cle): Response
    {
        $commande = $this->achat($cle);
        abort_unless($commande instanceof CommandeBillet, 404);
        $organisation = $this->courante->get();
        $billets = $commande->billets()->where('statut', 'valide')->orderBy('id')->get()->each->setRelation('organisation', $organisation);

        return response()->view('billets.imprimer', [
            'organisation' => $organisation,
            'offre' => $commande->offre()->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->first(),
            'billets' => $billets,
            'qrs' => $billets->mapWithKeys(fn (Billet $billet): array => [$billet->id => QrPng::donnees($billet->lienControle())]),
            'retour' => $this->adresse($commande),
        ])->withHeaders($this->prive());
    }

    /**
     * Lien d'un affilié : garde son code 30 jours, puis ouvre l'offre ou l'accueil. Un code inconnu ne se dit pas.
     */
    public function affilie(string $code, ?string $offre = null): RedirectResponse
    {
        $offre = $offre ? OffreBillet::query()->where('ulid', $offre)->first() : null;
        $reponse = redirect()->to($offre ? '/billets/'.$offre->ulid : '/');

        return Affiliation::affilie($code) ? $reponse->withCookie(cookie(Affiliation::COOKIE, $code, 60 * 24 * 30)) : $reponse;
    }

    /**
     * Page de suivi d'un affilié, avec son lien secret : ses ventes et ses gains, jamais le nom des acheteurs.
     */
    public function affiliation(string $cle): Response
    {
        $affilie = Affilie::query()->where('cle', $cle)->firstOrFail();
        $total = fn (string $statut): int => (int) $affilie->gains()->where('statut', $statut)->sum('montant');

        return response()->view('organisation.affiliation', [
            'organisation' => $this->courante->get(),
            'affilie' => $affilie,
            'du' => $total('a_verser'),
            'verse' => $total('verse'),
            'ventes' => $affilie->gains()->where('statut', '!=', 'annule')->count(),
            'gains' => $affilie->gains()->latest('id')->limit(30)->get(),
            'offres' => $affilie->est_actif ? OffreBillet::query()->enVente()->where('prix', '>', 0)->with('tournoi')->latest('id')->limit(20)->get() : collect(),
            'statuts' => GainAffilie::STATUTS,
        ])->withHeaders($this->prive());
    }

    private function achat(string $cle): CommandeBillet|VoteParticipation
    {
        return Achats::trouver($cle) ?? abort(404);
    }

    private function ouvrir(CommandeBillet|VoteParticipation $achat): RedirectResponse
    {
        if ($paiement = $this->paiement($achat)) {
            Prevenir::achatSansCompte($paiement);
        }

        return $this->retour($achat);
    }

    private function paiement(CommandeBillet|VoteParticipation $achat): ?Paiement
    {
        return $achat->paiements()->latest('id')->first();
    }

    /**
     * L'achat rattaché depuis à un compte garde son lien : celui qui le tient peut toujours le suivre.
     */
    private function adresse(CommandeBillet|VoteParticipation $achat): string
    {
        return '/achats/'.$achat->cle;
    }

    private function retour(CommandeBillet|VoteParticipation $achat): RedirectResponse
    {
        return redirect()->to($this->adresse($achat));
    }

    /**
     * @param  callable(Paiement): RedirectResponse  $action
     */
    private function tenter(CommandeBillet|VoteParticipation $achat, callable $action): RedirectResponse
    {
        try {
            return $action($this->paiement($achat) ?? abort(404));
        } catch (ValidationException $exception) {
            return $this->retour($achat)->withErrors($exception->errors());
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function coordonnees(): array
    {
        return ['nom' => ['required', 'string', 'min:3', 'max:110'], 'email' => ['required', 'email', 'max:255'], 'telephone' => ['required', 'string', 'regex:/^[\d\s+().\-]{8,30}$/']];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function client(Request $request, array $donnees): Acheteur
    {
        // Champ invisible : rempli seulement par les robots.
        abort_if($request->filled('site_web'), 422);

        return Acheteur::sansCompte($donnees['nom'], $donnees['email'], $donnees['telephone']);
    }

    /**
     * L'adresse contient une clé : ni gardée, ni transmise à un autre site, ni indexée.
     *
     * @return array<string, string>
     */
    private function prive(): array
    {
        return ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
