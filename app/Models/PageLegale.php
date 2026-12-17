<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use App\Support\TextesLegaux;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Page légale d'une organisation (confidentialité, conditions, cookies), modifiable dans son espace
 * (reprise de Mondialito Sports).
 */
#[Fillable(['slug', 'titre', 'contenu'])]
class PageLegale extends Model
{
    use AppartientAOrganisation;

    protected $table = 'pages_legales';

    /**
     * La page enregistrée, ou à défaut le texte par défaut.
     */
    public static function trouver(string $slug): self
    {
        return static::query()->firstWhere('slug', $slug)
            ?? new static(['slug' => $slug, 'titre' => TextesLegaux::PAGES[$slug] ?? '', 'contenu' => TextesLegaux::defaut($slug)]);
    }

    /**
     * Crée les pages encore absentes de l'organisation courante, avec le texte par défaut.
     */
    public static function assurer(): void
    {
        foreach (array_keys(TextesLegaux::PAGES) as $slug) {
            static::query()->firstOrCreate(['slug' => $slug], ['titre' => TextesLegaux::PAGES[$slug], 'contenu' => TextesLegaux::defaut($slug)]);
        }
    }

    /**
     * Contenu prêt à afficher : repères {organisation}, {email}, {ville}, {contact} remplacés.
     */
    public function contenuAffiche(Organisation $organisation): string
    {
        // Même saisi par l'administration, le contenu est nettoyé : balises de mise en forme seulement, liens http(s),
        // aucun script ni attribut « on… » (protège même si un compte administrateur était compromis).
        $propre = strip_tags((string) $this->contenu, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote><a><table><thead><tbody><tr><th><td>');
        $propre = preg_replace_callback('/<(\w+)([^>]*)>/u', function (array $m): string {
            if (strtolower($m[1]) === 'a' && preg_match('/href\s*=\s*["\']?((?:https?:\/\/|mailto:|\/|\{contact\})[^"\'\s>]*)/i', $m[2], $h)) {
                return '<a href="'.e($h[1]).'" rel="noopener">';
            }

            return '<'.$m[1].'>';
        }, $propre);

        return strtr((string) $propre, [
            '{organisation}' => e($organisation->nom),
            '{email}' => e($organisation->email ?: 'notre adresse e-mail'),
            '{ville}' => e('Côte d’Ivoire'),
            '{contact}' => $organisation->email ? 'mailto:'.e($organisation->email) : '/',
        ]);
    }
}
