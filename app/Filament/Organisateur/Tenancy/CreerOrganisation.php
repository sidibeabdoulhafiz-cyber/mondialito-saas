<?php

namespace App\Filament\Organisateur\Tenancy;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Support\UtiliserUnCode;
use App\Models\CodePromo;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Support\Facturation\Avantages;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\Parrainage;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Inscription en libre-service : l'organisateur crée son organisation et en devient propriétaire.
 * Elle s'ouvre tout de suite, ou attend l'accord de la plateforme selon le réglage de la console.
 */
class CreerOrganisation extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Créer mon organisation';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nom')
                    ->label('Nom de l\'organisation')
                    ->required()
                    ->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                        if (blank($get('slug'))) {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),
                TextInput::make('slug')
                    ->label('Adresse de votre espace')
                    ->helperText(fn (?string $state): string => ($state ?: 'mon-tournoi').'.'.config('app.domaine'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(40)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->validationMessages([
                        'regex' => 'Utilisez seulement des lettres minuscules, des chiffres et des tirets.',
                        'unique' => 'Cette adresse est déjà prise.',
                        'not_in' => 'Cette adresse est réservée.',
                    ])
                    ->rules([Rule::notIn(Organisation::SLUGS_RESERVES)])
                    ->unique(Organisation::class, 'slug'),
                TextInput::make('telephone')
                    ->label('Téléphone')
                    ->tel()
                    ->maxLength(30),
                TextInput::make('ville')
                    ->label('Ville')
                    ->required()
                    ->maxLength(80),
                Textarea::make('presentation')
                    ->label('Présentez votre organisation et vos tournois')
                    ->helperText(fn (): string => DemandeAcces::ouvertureImmediate(auth()->user()) ? 'Votre espace s’ouvre tout de suite.' : 'La plateforme lit cette présentation avant d’ouvrir vos pages au public.')
                    ->required()
                    ->minLength(20)
                    ->maxLength(1000)
                    ->rows(4),
                TextInput::make('code')
                    ->label('Code de parrainage ou code promo (facultatif)')
                    ->default(fn (): ?string => Parrainage::parrain(request()->cookie(Parrainage::COOKIE))?->code_parrainage)
                    ->maxLength(30)
                    ->rule(fn (): Closure => function (string $attribut, mixed $valeur, Closure $refuser): void {
                        if (Parrainage::parrain(Str::lower(trim((string) $valeur)))) {
                            return;
                        }

                        if (! UtiliserUnCode::peutEssayer()) {
                            $refuser('Trop d’essais : laissez ce champ vide, vous pourrez utiliser votre code plus tard.');
                        } elseif (! CodePromo::query()->where('code', CodePromo::normaliser((string) $valeur))->first()?->estValable()) {
                            $refuser('Ce code n’existe pas ou n’est plus valable.');
                        }
                    }),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(array $data): Model
    {
        $immediate = DemandeAcces::ouvertureImmediate(auth()->user());
        $code = trim((string) Arr::pull($data, 'code'));
        $organisation = DB::transaction(function () use ($data, $immediate): Organisation {
            $organisation = Organisation::create([
                ...$data,
                'statut' => $immediate ? StatutOrganisation::Active : StatutOrganisation::EnAttente,
                'email' => auth()->user()->email,
            ]);

            // Toute nouvelle organisation part du forfait par défaut (Gratuit), réglé dans la console plateforme.
            $organisation->forceFill(['forfait_id' => Forfait::parDefaut()?->id, 'valide_at' => $immediate ? now() : null])->save();
            $organisation->ajouterMembre(auth()->user(), RoleOrganisation::Proprietaire);

            return $organisation;
        });

        $parrain = Parrainage::parrain(Str::lower($code));
        Parrainage::rattacher($organisation, auth()->user(), $parrain ? $parrain->code_parrainage : request()->cookie(Parrainage::COOKIE));

        if ($code !== '' && ! $parrain) {
            // Un code épuisé entre-temps n'empêche pas de créer l'organisation.
            rescue(fn () => Avantages::utiliserUnCode($organisation, auth()->user(), $code), report: false);
        }

        DemandeAcces::annoncer($organisation);

        if ($immediate) {
            Avantages::recompenserLeParrainage($organisation->refresh(), 'validation');
        }

        return $organisation;
    }
}
