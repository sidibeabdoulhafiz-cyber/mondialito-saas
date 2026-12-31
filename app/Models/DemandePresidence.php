<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use App\Enums\StatutDemandePresidence;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Equipes\SuiviInscriptions;
use App\Support\OrganisationCourante;
use Database\Factories\DemandePresidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Un compte demande à devenir président d'équipe dans une organisation ; l'organisation accepte ou refuse.
 * Seul un président accepté inscrit des équipes aux tournois de l'organisation.
 */
#[Fillable(['telephone', 'equipe', 'message'])]
class DemandePresidence extends Model
{
    /** @use HasFactory<DemandePresidenceFactory> */
    use AppartientAOrganisation, HasFactory;

    protected $table = 'demandes_presidence';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutDemandePresidence::class,
            'traitee_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }

    /**
     * Dépose la demande de ce compte dans l'organisation courante.
     *
     * @param  array{telephone: string, equipe?: ?string, message?: ?string}  $donnees
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function deposer(User $user, array $donnees): self
    {
        $organisation = app(OrganisationCourante::class)->get();
        $role = $organisation?->roleDe($user);

        if ($role === RoleOrganisation::PresidentEquipe) {
            throw new RegleTournoiEnfreinte('Vous êtes déjà président d’équipe dans cette organisation.');
        }

        if ($role !== null) {
            throw new RegleTournoiEnfreinte('Vous faites déjà partie de l’équipe d’organisation : inscrivez vos équipes depuis l’espace organisateur.');
        }

        if (static::query()->where('user_id', $user->getKey())->where('statut', StatutDemandePresidence::EnAttente)->exists()) {
            throw new RegleTournoiEnfreinte('Votre demande est déjà en cours d’examen.');
        }

        $demande = new self($donnees);
        $demande->user()->associate($user);
        $demande->statut = StatutDemandePresidence::EnAttente;
        $demande->save();
        SuiviInscriptions::nouvelleDemande($demande);

        return $demande;
    }

    /**
     * Ce compte peut-il inscrire une équipe ? Un président, ou un compte sans rôle que l'organisation n'a pas refusé.
     */
    public static function peutInscrire(User $user, Organisation $organisation): bool
    {
        $role = $organisation->roleDe($user);

        return $role === RoleOrganisation::PresidentEquipe || ($role === null && ! static::estRefuse($user, $organisation));
    }

    /**
     * Refusé une fois, le compte attend que l'organisation accepte une nouvelle demande.
     */
    private static function estRefuse(User $user, Organisation $organisation): bool
    {
        $demandes = static::query()->where('organisation_id', $organisation->getKey())->where('user_id', $user->getKey())->oldest('id')->get();

        return $demandes->contains('statut', StatutDemandePresidence::Refusee) && $demandes->last()->statut !== StatutDemandePresidence::Acceptee;
    }

    /**
     * La première équipe inscrite donne le rôle de président ; une demande encore en attente n'a plus d'objet.
     */
    public static function reconnaitre(User $user, Organisation $organisation): void
    {
        if ($organisation->roleDe($user) !== null) {
            return;
        }

        $organisation->ajouterMembre($user, RoleOrganisation::PresidentEquipe);
        static::query()->where('organisation_id', $organisation->getKey())->where('user_id', $user->getKey())
            ->where('statut', StatutDemandePresidence::EnAttente)
            ->update(['statut' => StatutDemandePresidence::Acceptee, 'traitee_at' => now()]);
        JournalAction::noter((int) $organisation->getKey(), 'role', 'Devenu président d’équipe en inscrivant son équipe', $user);
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    public function accepter(User $par): void
    {
        $this->verifierEnAttente();

        DB::transaction(function () use ($par): void {
            $this->organisation->ajouterMembre($this->user, RoleOrganisation::PresidentEquipe);
            JournalAction::noter((int) $this->organisation_id, 'role', 'Accepté comme président d’équipe', $this->user);
            $this->traiter(StatutDemandePresidence::Acceptee, $par, null);
        });
        SuiviInscriptions::decisionSurLaDemande($this);
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    public function refuser(User $par, ?string $reponse): void
    {
        $this->verifierEnAttente();
        $this->traiter(StatutDemandePresidence::Refusee, $par, $reponse);
        SuiviInscriptions::decisionSurLaDemande($this);
    }

    private function verifierEnAttente(): void
    {
        if ($this->statut !== StatutDemandePresidence::EnAttente) {
            throw new RegleTournoiEnfreinte('Cette demande a déjà été traitée.');
        }

        // Un membre de l'organisation garde son rôle : il ne devient pas président.
        if ($this->organisation->roleDe($this->user)?->estStaff()) {
            throw new RegleTournoiEnfreinte('Ce compte fait déjà partie de l’équipe d’organisation.');
        }
    }

    private function traiter(StatutDemandePresidence $statut, User $par, ?string $reponse): void
    {
        $this->statut = $statut;
        $this->reponse = $reponse;
        $this->traiteePar()->associate($par);
        $this->traitee_at = now();
        $this->save();
    }
}
