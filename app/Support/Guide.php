<?php

namespace App\Support;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Support\Push\AlertesPush;

/**
 * Guide d'utilisation du public et des présidents d'équipe, en mots simples (repris de Mondialito Sports). Un chapitre
 * n'apparaît que si l'organisation propose vraiment ce dont il parle.
 */
final class Guide
{
    /**
     * @return array<string, array{titre: string, intro: string, etapes: list<array{0: string, 1: string}>, astuce?: string}>
     */
    public static function chapitres(Organisation $organisation): array
    {
        $a = fn (Fonction $fonction): bool => $organisation->aLaFonction($fonction);

        return array_filter([
            'suivre' => [
                'titre' => 'Suivre un tournoi et ses matchs',
                'intro' => 'Pas besoin de compte : tout est ouvert.',
                'etapes' => [
                    ['Ouvrez le tournoi', 'Depuis l’accueil. Vous y trouvez les poules, les classements, les matchs et le tableau final.'],
                    ['Suivez le score en direct', 'Pendant un match, le score change tout seul à l’écran.'],
                    ['Touchez « Fiche »', 'À côté d’un match : les buteurs, les cartons et le partage.'],
                    ['Lisez « Comment se joue le tournoi »', 'Le règlement et le parcours jusqu’à la finale, en clair.'],
                ],
                'astuce' => 'Un match reporté affiche sa nouvelle date en haut de la page du tournoi.',
            ],
            'alertes' => AlertesPush::disponibles($organisation) ? [
                'titre' => 'Recevoir les alertes sur votre téléphone',
                'intro' => 'Buts, débuts et fins de match, nouveaux articles : vous choisissez.',
                'etapes' => [
                    ['Descendez en bas de la page', 'Cochez ce qui vous intéresse, puis touchez « Activer ».'],
                    ['Acceptez les notifications', 'Votre téléphone vous demande votre accord une seule fois.'],
                    ['Suivez un tournoi', 'Sur sa page, touchez « Suivre ce tournoi ».'],
                ],
                'astuce' => 'Sur iPhone, ajoutez d’abord le site à l’écran d’accueil. Vous arrêtez les alertes quand vous voulez, au même endroit.',
            ] : null,
            'billets' => $a(Fonction::Billetterie) ? [
                'titre' => 'Prendre un billet',
                'intro' => 'Sans créer de compte, depuis votre téléphone.',
                'etapes' => [
                    ['Ouvrez « Billetterie »', 'Choisissez votre billet et le nombre de places.'],
                    ['Donnez votre nom, votre e-mail et votre téléphone', 'Vous pouvez aussi mettre un nom sur chaque billet.'],
                    ['Payez si le billet est payant', 'Suivez les indications affichées à l’écran.'],
                    ['Recevez vos billets', 'Ils arrivent par e-mail, avec un QR code par personne.'],
                    ['Le jour du match', 'Montrez le QR code à l’entrée. Il ne sert qu’une fois.'],
                ],
                'astuce' => 'Ne publiez jamais la photo de votre QR code : quelqu’un pourrait entrer à votre place.',
            ] : null,
            'votes' => $a(Fonction::VotesGratuits) ? [
                'titre' => 'Voter',
                'intro' => 'Meilleur joueur, plus belle équipe : votre voix compte.',
                'etapes' => [
                    ['Ouvrez « Votes »', 'Choisissez un vote ouvert.'],
                    ['Vote gratuit', 'Une voix par compte : créez le vôtre en une minute.'],
                    ['Vote payant', 'Choisissez votre candidat et le nombre de voix, puis payez.'],
                ],
            ] : null,
            'partager' => [
                'titre' => 'Partager',
                'intro' => 'Faites vivre le tournoi autour de vous.',
                'etapes' => array_values(array_filter([
                    ['Touchez « Partager sur WhatsApp »', 'Sur la fiche d’un match ou sur une actualité.'],
                    $a(Fonction::PartageWhatsapp) ? ['Téléchargez l’affiche', 'Une image prête à publier, avec les équipes, la date ou le score.'] : null,
                    ['Téléchargez le calendrier des poules', 'Sur la page du tournoi, en image ou en PDF.'],
                ])),
            ],
            'president' => $a(Fonction::InscriptionEquipes) ? [
                'titre' => 'Président : inscrire votre équipe',
                'intro' => 'Tout se fait dans l’espace équipe, depuis votre téléphone.',
                'etapes' => [
                    ['Créez votre compte', 'Votre nom, votre e-mail et un mot de passe. Touchez ensuite le lien reçu par e-mail (regardez aussi les « indésirables »).'],
                    ['Demandez à devenir président', 'Dans « Mon espace ». '.$organisation->nom.' examine votre demande.'],
                    ['Inscrivez votre équipe', 'Quand les inscriptions sont ouvertes : son nom, son logo, et les frais s’il y en a.'],
                    ['Tournoi complet ?', 'Votre équipe entre en liste d’attente et prend la première place libérée.'],
                ],
                'astuce' => 'Un logo net et carré rend votre équipe plus belle sur les affiches.',
            ] : null,
            'effectif' => $a(Fonction::Effectifs) ? [
                'titre' => 'Président : vos joueurs',
                'intro' => 'Votre effectif doit être prêt avant le premier match.',
                'etapes' => array_values(array_filter([
                    ['Ajoutez vos joueurs', 'Prénom, nom, numéro et photo, dans la page de votre équipe.'],
                    $a(Fonction::Licences) ? ['Donnez une licence à chaque joueur', 'Si le tournoi en demande : chaque licence a son QR code, à montrer à l’arbitre.'] : null,
                    ['Un joueur s’en va ?', 'Demandez son retrait : l’organisation doit donner son accord.'],
                    ['Vous contestez un match ?', 'Écrivez votre réclamation dans « Réclamations ». La réponse arrive au même endroit.'],
                ])),
                'astuce' => 'Après le tirage au sort, le calendrier de vos matchs vous arrive par e-mail.',
            ] : null,
            'aide' => [
                'titre' => 'Besoin d’aide ?',
                'intro' => $organisation->nom.' vous répond.',
                'etapes' => [
                    ['Page Contact', 'Écrivez votre question : vous recevez une référence par e-mail.'],
                    ['Votre mot de passe', 'Oublié ? Touchez « Mot de passe oublié » à la connexion. Ne le donnez jamais à personne, même à quelqu’un qui dit travailler ici.'],
                ],
            ],
        ]);
    }
}
