<?php

namespace App\Support\Organisations;

use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un super administrateur entre dans l'espace d'une organisation pour l'aider. Il y agit comme un administrateur, jamais
 * comme le propriétaire (contrat, encaissement, retraits et identité lui restent fermés). L'accès dure une heure, et son
 * entrée, sa sortie et chaque modification s'inscrivent dans le journal que l'organisation consulte.
 */
final class Assistance
{
    public const MINUTES = 60;

    private const CLE = 'assistance';

    public static function entrer(Organisation $organisation, User $par, string $motif): void
    {
        abort_unless($par->estSuperAdmin(), 403);

        self::quitter();
        session()->put(self::CLE, ['organisation' => $organisation->id, 'compte' => $par->id, 'jusqua' => now()->addMinutes(self::MINUTES)->timestamp]);
        JournalAction::noter($organisation, 'assistance', 'La plateforme entre dans l’espace : '.trim($motif));
    }

    public static function quitter(): void
    {
        $acces = session()->pull(self::CLE);
        $organisation = $acces ? Organisation::query()->find($acces['organisation']) : null;

        if ($organisation) {
            JournalAction::noter($organisation, 'assistance', 'La plateforme quitte l’espace');
        }
    }

    public static function estEnCours(Organisation $organisation, ?User $user): bool
    {
        return self::accesDe($user) === $organisation->id;
    }

    public static function organisation(?User $user): ?Organisation
    {
        $id = self::accesDe($user);

        return $id ? Organisation::query()->find($id) : null;
    }

    public static function jusqua(): ?CarbonImmutable
    {
        $acces = session()->get(self::CLE);

        return $acces ? CarbonImmutable::createFromTimestamp($acces['jusqua'], config('app.timezone')) : null;
    }

    /**
     * Inscrit au journal une donnée ajoutée, changée ou supprimée pendant l'assistance. Seuls les nombres sont recopiés :
     * un nom, un téléphone ou un message n'y entre jamais.
     */
    public static function tracer(Model $modele, bool $supprime = false): void
    {
        $organisation = $modele instanceof Organisation ? $modele->id : (int) $modele->getAttribute('organisation_id');

        if ($modele instanceof JournalAction || self::accesDe(auth()->user()) !== $organisation) {
            return;
        }

        $objet = Str::lower(Str::headline(class_basename($modele))).' n° '.$modele->getKey();

        if ($supprime || $modele->wasRecentlyCreated) {
            JournalAction::noter($organisation, 'assistance', ($supprime ? 'Supprimé : ' : 'Ajouté : ').$objet);

            return;
        }

        $changements = collect($modele->getChanges())->except('updated_at')
            ->map(function (mixed $valeur, string $champ) use ($modele): string {
                $ancienne = $modele->getRawOriginal($champ);

                return str_replace('_', ' ', $champ).(is_numeric($valeur) && ($ancienne === null || is_numeric($ancienne)) ? ' '.($ancienne ?? 'vide').' → '.$valeur : '');
            });

        if ($changements->isNotEmpty()) {
            JournalAction::noter($organisation, 'assistance', 'Changé : '.$objet.' ('.$changements->implode(', ').')');
        }
    }

    private static function accesDe(?User $user): ?int
    {
        $acces = $user?->estSuperAdmin() && ! $user->estBloque() ? session()->get(self::CLE) : null;

        return $acces && $acces['compte'] === $user->id && $acces['jusqua'] > now()->timestamp ? $acces['organisation'] : null;
    }
}
