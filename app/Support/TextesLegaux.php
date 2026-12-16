<?php

namespace App\Support;

/**
 * Textes légaux par défaut (politique de confidentialité, conditions d'utilisation, cookies).
 * Modifiables dans l'administration (Pages légales). Langage simple, sans termes techniques ni noms de prestataires.
 * Reprise de Mondialito Sports. Repères remplacés à l'affichage : {organisation}, {email}, {ville}, {contact}.
 */
final class TextesLegaux
{
    public const PAGES = [
        'confidentialite' => 'Politique de confidentialité',
        'conditions' => 'Conditions générales d’utilisation',
        'cookies' => 'Politique de cookies',
    ];

    public static function defaut(string $slug): string
    {
        return match ($slug) {
            'confidentialite' => <<<'HTML'
<h2>Qui est responsable de vos informations</h2>
<p>Le site est édité par {organisation}, {ville}. Pour toute question sur vos informations, écrivez-nous à {email} ou passez par <a href="{contact}">notre adresse de contact</a>.</p>
<p>Nous respectons la loi ivoirienne n° 2013-450 du 19 juin 2013 relative à la protection des données à caractère personnel. L’autorité de contrôle est l’ARTCI.</p>
<h2>Les informations que nous recueillons</h2>
<ul>
<li><strong>Votre compte</strong> : nom, adresse e-mail, téléphone (facultatif), photo (facultative) et mot de passe, gardé secret et illisible, même pour nous.</li>
<li><strong>Vos paiements Wave</strong> : montant, numéro de transaction et capture du reçu que vous envoyez. Nous ne recevons jamais votre code Wave.</li>
<li><strong>Vos billets</strong> : nom du titulaire et code d’accès, contrôlé à l’entrée.</li>
<li><strong>Les équipes et les joueurs</strong>, saisis par le président : nom, prénom, poste, numéro, date de naissance et photo des joueurs.</li>
<li><strong>Vos votes</strong> : votre choix et, si le vote est payant, le paiement.</li>
<li><strong>Les alertes</strong>, si vous les activez, pour vous prévenir des buts et des résultats.</li>
<li><strong>Vos messages</strong> envoyés par la page Contact.</li>
</ul>
<h2>Pourquoi nous les utilisons</h2>
<ul>
<li>Gérer votre compte, vos billets, vos paiements, vos votes et vos licences.</li>
<li>Organiser les tournois : inscriptions, effectifs, feuilles de match, classements.</li>
<li>Vous envoyer les messages utiles (code de confirmation, reçus, billets) et les alertes que vous avez demandées.</li>
<li>Protéger le site et ses utilisateurs contre la fraude.</li>
</ul>
<p>Nous ne vendons pas vos informations et nous ne faisons pas de publicité ciblée.</p>
<h2>Ce qui est public</h2>
<p>Les noms des équipes, les compositions, les buteurs, les cartons, les scores et les classements sont publiés : c’est le principe d’une compétition. Les licences d’une équipe ne sont visibles que de son président et de l’organisation.</p>
<h2>Avec qui nous les partageons</h2>
<p>Uniquement avec les prestataires qui nous aident à faire fonctionner le site (hébergement, envoi des e-mails), tenus à la confidentialité, et avec les autorités si la loi nous y oblige.</p>
<h2>Combien de temps nous les gardons</h2>
<ul>
<li>Votre compte : tant qu’il est ouvert. Vous pouvez le supprimer à tout moment depuis Mon espace.</li>
<li>Paiements et reçus : le temps exigé par nos obligations comptables.</li>
<li>Résultats sportifs : conservés comme archives des compétitions.</li>
</ul>
<h2>Vos droits</h2>
<p>Vous pouvez consulter, corriger ou supprimer vos informations, et refuser leur utilisation. Beaucoup de choses se font directement dans Mon espace. Pour le reste, écrivez-nous à {email} : nous répondons dans un délai d’un mois. Vous pouvez aussi saisir l’ARTCI.</p>
<h2>Les mineurs</h2>
<p>Un joueur mineur peut figurer dans un effectif : son président d’équipe s’engage à avoir l’accord de ses parents. Les parents peuvent demander le retrait de ses informations à tout moment.</p>
<h2>Sécurité</h2>
<p>Connexion protégée, mots de passe illisibles, double vérification possible à la connexion, et reçus de paiement visibles par l’organisation seulement.</p>
HTML,
            'conditions' => <<<'HTML'
<h2>Objet</h2>
<p>Ces conditions encadrent l’utilisation du site {organisation} : actualités, tournois, billetterie, votes et licences. En créant un compte ou en effectuant un achat, vous les acceptez.</p>
<h2>Votre compte et votre rôle</h2>
<ul>
<li>Les informations de votre compte doivent être exactes. Vous gardez votre mot de passe secret.</li>
<li>Tout compte est d’abord <strong>spectateur</strong> : il achète des billets et vote.</li>
<li>Le rôle de <strong>président d’équipe</strong> se demande depuis Mon espace et est validé par l’organisation. Seul un président inscrit une équipe, gère ses joueurs et achète des licences.</li>
</ul>
<h2>Inscription d’une équipe et effectif</h2>
<ul>
<li>Le président certifie l’exactitude des informations de ses joueurs et leur accord (et celui des parents pour un mineur).</li>
<li>Il ajoute et corrige ses joueurs ; le retrait d’un joueur se fait sur demande, acceptée ou refusée par l’organisation.</li>
<li>Le règlement de chaque tournoi s’applique en plus de ces conditions.</li>
<li>L’organisation peut refuser une inscription ou disqualifier une équipe qui ne respecte pas le règlement.</li>
</ul>
<h2>Paiements</h2>
<p>Les paiements se font avec Wave, au montant indiqué. Vous envoyez ensuite le reçu ; le paiement est validé après vérification. Un achat peut être annulé tant que le reçu n’a pas été envoyé. Un paiement validé n’est remboursé qu’en cas d’annulation de l’événement.</p>
<h2>Billets</h2>
<p>Un billet est nominatif et ne sert qu’une fois : il est contrôlé à l’entrée. Toute copie ou revente le rend invalide.</p>
<h2>Votes</h2>
<p>Les règles de chaque vote (durée, gratuit ou payant, nombre de voix) sont affichées sur sa page. Toute fraude entraîne l’annulation des voix concernées.</p>
<h2>Contenus et comportement</h2>
<p>Les textes, photos, logos et vidéos du site ne peuvent pas être repris sans autorisation. En envoyant un logo ou une photo, vous confirmez en avoir le droit. Les propos injurieux ou les tentatives de fraude entraînent la fermeture du compte.</p>
<h2>Responsabilité</h2>
<p>Nous faisons de notre mieux pour publier des scores et des horaires exacts ; en cas de différence, la feuille de match officielle fait foi.</p>
<h2>Contact</h2>
<p>Pour une question ou une réclamation, utilisez <a href="{contact}">notre adresse de contact</a>. Ces conditions relèvent du droit ivoirien.</p>
HTML,
            'cookies' => <<<'HTML'
<h2>En bref</h2>
<p>{organisation} n’utilise <strong>aucun cookie publicitaire ni outil de mesure d’audience</strong>. Seuls les petits fichiers nécessaires au fonctionnement du site sont enregistrés dans votre navigateur. C’est pourquoi nous ne vous demandons pas votre accord.</p>
<h2>À quoi ils servent</h2>
<ul>
<li><strong>Vous garder connecté</strong> pendant votre visite.</li>
<li><strong>Protéger vos formulaires</strong> contre les envois frauduleux.</li>
<li><strong>Se souvenir de vous</strong>, seulement si vous cochez cette case à la connexion.</li>
<li><strong>Retenir vos préférences</strong>, comme les annonces que vous avez fermées.</li>
</ul>
<h2>Gérer ou supprimer</h2>
<p>Vous pouvez les supprimer dans les réglages de votre navigateur : vous serez simplement déconnecté. Les alertes se désactivent avec la cloche du tournoi ou dans les réglages du navigateur.</p>
HTML,
            default => '',
        };
    }
}
