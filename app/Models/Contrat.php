<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use LogicException;

/**
 * Contrat organisateur (cahier des charges, risques) : une version publiée ne change plus, on en publie une nouvelle.
 */
#[Fillable(['version', 'contenu'])]
class Contrat extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['publie_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (Contrat $contrat): void {
            if ($contrat->getOriginal('publie_at') !== null) {
                throw new LogicException('Un contrat publié ne se modifie plus : publiez une nouvelle version.');
            }
        });
    }

    /**
     * Version à signer aujourd'hui, ou null tant qu'aucune n'est publiée.
     */
    public static function enVigueur(): ?self
    {
        return static::query()->whereNotNull('publie_at')->orderByDesc('publie_at')->orderByDesc('id')->first();
    }

    public function empreinte(): string
    {
        return hash('sha256', $this->version."\n".$this->contenu);
    }

    /**
     * Texte écrit en Markdown ; aucune balise HTML n'est gardée.
     */
    public function html(): HtmlString
    {
        return new HtmlString(Str::markdown($this->contenu, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }

    /**
     * @return HasMany<SignatureContrat, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(SignatureContrat::class);
    }
}
