<?php

namespace App\Http\Controllers;

use App\Enums\Fonction;
use App\Models\Actualite;
use App\Models\Circuit;
use App\Models\OffreBillet;
use App\Models\OffrePartenaire;
use App\Models\Tournoi;
use App\Models\Vote;
use App\Support\Actualites;
use App\Support\Exploitation\Demo;
use App\Support\OrganisationCourante;
use App\Support\PagesOrganisateur;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Plan du site, robots.txt et flux des actualités de chaque organisation (repris de Mondialito Sports : SeoController).
 * Les moteurs de recherche découvrent les pages publiques, et laissent de côté les pages privées.
 */
class ReferencementController extends Controller
{
    private const ROBOTS_INTERDITS = ['/achats/', '/affiliation/', '/a/', '/annonce/', '/licence/', '/organisateur', '/espace', '/plateforme', '/factures/', '/webhooks/'];

    public function plan(OrganisationCourante $organisationCourante): Response
    {
        $organisation = $organisationCourante->get();
        /** @var Collection<int, array{0: string, 1?: mixed, 2?: ?string}> $pages */
        $pages = collect([['/'], ['/guide'], ['/contact'], ['/confidentialite'], ['/conditions-utilisation'], ['/cookies']]);

        if ($organisation->aLaFonction(Fonction::Palmares)) {
            $pages->push(['/historique'], ['/palmares'], ['/statistiques']);
        }

        Tournoi::query()->publics()->get(['id', 'slug', 'updated_at'])->each(function (Tournoi $tournoi) use ($pages, $organisation): void {
            foreach (['', '/comment-se-joue', ...($organisation->aLaFonction(Fonction::Classements) ? ['/statistiques'] : [])] as $suite) {
                $pages->push(['/tournois/'.$tournoi->slug.$suite, $tournoi->updated_at]);
            }
        });

        if (Actualites::ouvertes($organisation)) {
            $actualites = Actualite::query()->publiees()->latest('published_at')->limit(1000)->get();
            $pages->push(['/actualites']);
            $actualites->each(fn (Actualite $actualite) => $pages->push(['/actualites/'.$actualite->slug, $actualite->updated_at, $actualite->urlImage()]));
            $actualites->flatMap(fn (Actualite $actualite): array => array_keys($actualite->sujets()))->unique()
                ->each(fn (string $sujet) => $pages->push(['/actualites/sujet/'.$sujet]));
        }

        if ($organisation->aLaFonction(Fonction::Billetterie) && ($offres = OffreBillet::query()->enVente()->get(['id', 'ulid', 'updated_at']))->isNotEmpty()) {
            $pages->push(['/billets']);
            $offres->each(fn (OffreBillet $offre) => $pages->push(['/billets/'.$offre->ulid, $offre->updated_at]));
        }

        if ($organisation->aLaFonction(Fonction::VotesGratuits) && ($votes = Vote::query()->publies()->get(['id', 'slug', 'updated_at']))->isNotEmpty()) {
            $pages->push(['/votes']);
            $votes->each(fn (Vote $vote) => $pages->push(['/votes/'.$vote->slug, $vote->updated_at]));
        }

        if ($organisation->aLaFonction(Fonction::GrandsOrganisateurs)) {
            Circuit::query()->publies()->get(['id', 'slug', 'updated_at'])->each(fn (Circuit $circuit) => $pages->push(['/circuits/'.$circuit->slug, $circuit->updated_at]));
        }

        return $this->xml($pages);
    }

    /**
     * Pages du domaine principal. Chaque organisation a son propre plan, sur son adresse.
     */
    public function planDeLaPlateforme(): Response
    {
        $pages = collect([['/'], ['/organiser-un-tournoi'], ...array_map(fn (string $sujet): array => ['/organiser-un-tournoi/'.$sujet], array_keys(PagesOrganisateur::toutes()))]);

        if ($offre = OffrePartenaire::query()->enCours()->where('sur_le_site', true)->get()->sortByDesc('updated_at')->first()) {
            $pages->push(['/partenaires', $offre->updated_at]);
        }

        return $this->xml($pages);
    }

    /**
     * @param  Collection<int, array{0: string, 1?: mixed, 2?: ?string}>  $pages
     */
    private function xml(Collection $pages): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n"
            .$pages->map(fn (array $page): string => '  <url><loc>'.e(url($page[0])).'</loc>'
                .(($page[1] ?? null) ? '<lastmod>'.$page[1]->toAtomString().'</lastmod>' : '')
                .(($page[2] ?? null) ? '<image:image><image:loc>'.e(url($page[2])).'</image:loc></image:image>' : '')
                .'</url>')->implode("\n")."\n</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Hors production, et sur le site de démonstration, les moteurs sont priés de ne rien indexer.
     */
    public function robots(): Response
    {
        $contenu = app()->isProduction() && ! Demo::estActive()
            ? "User-agent: *\nAllow: /\n".implode('', array_map(fn (string $chemin): string => 'Disallow: '.$chemin."\n", self::ROBOTS_INTERDITS))
                ."\nSitemap: ".url('/sitemap.xml')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($contenu, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Flux RSS des 30 dernières actualités.
     */
    public function flux(OrganisationCourante $organisationCourante): Response
    {
        $organisation = $organisationCourante->get();
        abort_unless(Actualites::ouvertes($organisation), 404);

        $articles = Actualite::query()->publiees()->latest('published_at')->limit(30)->get()->map(function (Actualite $actualite): string {
            $adresse = e(url('/actualites/'.$actualite->slug));

            return '<item><title>'.e($actualite->titre).'</title><link>'.$adresse.'</link><guid isPermaLink="true">'.$adresse.'</guid>'
                .'<pubDate>'.$actualite->published_at?->toRssString().'</pubDate><description>'.e($actualite->extrait()).'</description>'
                .implode('', array_map(fn (string $mot): string => '<category>'.e($mot).'</category>', $actualite->sujets())).'</item>';
        })->implode("\n");

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            .'<title>'.e(Str::limit($organisation->nom, 100)).' | Actualités</title><link>'.e(url('/actualites')).'</link>'
            .'<atom:link href="'.e(url('/actualites/flux.xml')).'" rel="self" type="application/rss+xml"/>'
            .'<description>'.e('Résultats, annonces et temps forts de '.$organisation->nom.'.').'</description><language>fr</language>'
            .$articles.'</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}
