<?php

namespace App\Support\Equipes;

use App\Enums\StatutDemandePresidence;
use App\Enums\StatutEquipe;
use App\Filament\Equipe\Pages\MonEspace;
use App\Filament\Equipe\Resources\Equipes\EquipeResource as MesEquipes;
use App\Filament\Organisateur\Resources\DemandesPresidence\DemandePresidenceResource;
use App\Filament\Organisateur\Resources\Equipes\EquipeResource;
use App\Mail\MessagePlateforme;
use App\Models\DemandePresidence;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Support\Organisations\Moderation;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mails de l'inscription : l'organisation apprend qu'une équipe ou une demande attend, le président reçoit la réponse.
 * Un e-mail qui ne part pas ne bloque jamais une inscription.
 */
final class SuiviInscriptions
{
    public static function nouvelleEquipe(Equipe $equipe): void
    {
        self::versLOrganisation($equipe->organisation, 'Nouvelle équipe : '.$equipe->nom, [
            $equipe->nom.' s’inscrit à « '.$equipe->tournoi->nom.' ».',
            'Président : '.$equipe->president->name.', '.$equipe->telephone.'.',
            match (true) {
                $equipe->statut === StatutEquipe::ListeAttente => 'Le tournoi est complet : l’équipe est en liste d’attente.',
                $equipe->fraisAPayerEnLigne() => 'Elle sera inscrite dès que ses frais seront payés en ligne.',
                default => 'Validez ou refusez l’inscription : le président recevra votre réponse par e-mail.',
            },
        ], EquipeResource::getUrl('index', panel: 'organisateur', tenant: $equipe->organisation), 'Voir les équipes');
    }

    /**
     * Seules les décisions de l'organisation s'annoncent : inscrite, refusée ou disqualifiée.
     */
    public static function decision(Equipe $equipe): void
    {
        $tournoi = '« '.$equipe->tournoi->nom.' »';
        [$sujet, $lignes] = match ($equipe->statut) {
            StatutEquipe::Inscrite => ['Équipe inscrite : '.$equipe->nom, [$equipe->nom.' est inscrite à '.$tournoi.'.', 'Ajoutez maintenant vos joueurs dans votre espace.']],
            StatutEquipe::Refusee => ['Inscription refusée : '.$equipe->nom, ['L’inscription de '.$equipe->nom.' à '.$tournoi.' n’a pas été acceptée.', filled($equipe->motif_refus) ? 'Motif : '.$equipe->motif_refus : '']],
            StatutEquipe::Disqualifiee => ['Équipe disqualifiée : '.$equipe->nom, [$equipe->nom.' est disqualifiée de '.$tournoi.'.', 'Contactez l’organisation pour en savoir plus.']],
            default => [null, []],
        };

        if ($sujet !== null) {
            self::envoyer($equipe->president?->email, $sujet, $lignes, MesEquipes::getUrl('view', ['record' => $equipe], panel: 'equipe', tenant: $equipe->organisation), 'Voir mon équipe');
        }
    }

    public static function nouvelleDemande(DemandePresidence $demande): void
    {
        self::versLOrganisation($demande->organisation, 'Demande de présidence : '.$demande->user->name, [
            $demande->user->name.' ('.$demande->telephone.') demande à inscrire une équipe'.($demande->equipe ? ' : '.$demande->equipe : '').'.',
            (string) $demande->message,
        ], DemandePresidenceResource::getUrl('index', panel: 'organisateur', tenant: $demande->organisation), 'Répondre à la demande');
    }

    public static function decisionSurLaDemande(DemandePresidence $demande): void
    {
        $acceptee = $demande->statut === StatutDemandePresidence::Acceptee;

        self::envoyer($demande->user->email, $acceptee ? 'Demande acceptée : inscrivez votre équipe' : 'Votre demande n’a pas été acceptée', [
            $demande->organisation->nom.($acceptee ? ' a accepté votre demande. Vous pouvez inscrire votre équipe.' : ' n’a pas accepté votre demande.'),
            (string) $demande->reponse,
        ], MonEspace::getUrl(panel: 'equipe', tenant: $demande->organisation), 'Ouvrir mon espace');
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function versLOrganisation(Organisation $organisation, string $sujet, array $lignes, string $lien, string $bouton): void
    {
        self::envoyer($organisation->email ?: Moderation::proprietaire($organisation)?->email, $sujet, $lignes, $lien, $bouton);
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function envoyer(?string $email, string $sujet, array $lignes, string $lien, string $bouton): void
    {
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new MessagePlateforme($sujet, array_values(array_filter($lignes)), $lien, $bouton));
            EmailJournal::envoye($email, $sujet, 'Inscription');
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($email, $sujet, 'Inscription', $erreur);
        }
    }
}
