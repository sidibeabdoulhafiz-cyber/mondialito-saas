# Mondialito SaaS (nom provisoire)

Plateforme SaaS de gestion de tournois de football amateur, pensée d'abord pour le téléphone.
Chaque organisateur ouvre son propre espace et y gère ses compétitions, ses équipes, sa billetterie et ses paiements Mobile Money.

> Le nom commercial, la charte graphique et les couleurs sont **en attente** (voir [docs/CHARTE_GRAPHIQUE.md](docs/CHARTE_GRAPHIQUE.md)).

## Pile technique

- PHP 8.4, Laravel 13
- Livewire 4, Filament 5 (deux panneaux : `plateforme` pour les super-administrateurs, `organisateur` pour chaque organisation)
- Laravel Fortify (authentification, double authentification)
- Laravel Pennant (drapeaux de fonctionnalités par plateforme, organisation et offre)
- Pest 4 pour les tests

## Démarrer en local

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer run dev
```

- Site public : http://localhost:8000
- Console plateforme : http://localhost:8000/plateforme
- Espace organisateur : http://localhost:8000/organisateur

## Tests

```bash
./vendor/bin/pest
```

## Documentation

- [Cahier des charges](docs/CAHIER_DES_CHARGES.md)
- [Reprise du code existant](docs/REPRISE_EXISTANT.md)
- [Charte graphique (en attente)](docs/CHARTE_GRAPHIQUE.md)

## Règles du projet

- Aucun fichier construit (`public/build`) dans le dépôt : la CI construit les styles et scripts.
- Chaque donnée métier porte son organisation ; le filtre par organisation est appliqué par défaut et vérifié par les tests.
- Aucun tarif ni aucune limite d'offre écrits en dur : tout se règle depuis la console plateforme.
- Interface utilisable dès 360 px de large, boutons d'au moins 44 px.
