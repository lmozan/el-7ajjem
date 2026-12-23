# 💈 El 7ajjem — réservation de services de barbier

Application Symfony 7 de réservation pour un salon de barbier, avec un espace client et un espace administrateur.
Projet du module « Développement des applications sécurisées ».
Les protections de sécurité sont détaillées dans [SECURITE.md](SECURITE.md).
Mise en ligne pas à pas sur AlwaysData : [DEPLOIEMENT.md](DEPLOIEMENT.md) · Scénario de démo : [DEMO.md](DEMO.md).

## Fonctionnalités

**Client** : inscription / connexion, catalogue filtrable (catégorie, prix, durée), réservation d'un créneau libre, liste de ses réservations, annulation (jusqu'à 2 h avant).

**Admin** (`/admin`) : tableau de bord (rendez-vous du jour, chiffre d'affaires, réservations par jour et par mois, services les plus demandés), gestion des réservations (confirmer / terminer / annuler), des services (avec image) et des clients.

## Prérequis

- PHP 8.2+ avec les extensions `pdo_mysql`, `intl`, `gd`, `fileinfo`
- Composer
- MySQL 8 / MariaDB (par exemple avec Laragon : bouton **Start All**)
- [Symfony CLI](https://symfony.com/download) (facultatif, pour le serveur de développement)

## Installation (développement)

```bash
composer install
php bin/console importmap:install
```

Créer un fichier `.env.local` (jamais commité) avec vos paramètres :

```dotenv
DATABASE_URL="mysql://root:@127.0.0.1:3306/barbershop?serverVersion=8.4.3&charset=utf8mb4"
APP_SECRET=une_longue_chaine_aleatoire
```

Pour générer un `APP_SECRET` : `php -r "echo bin2hex(random_bytes(32));"`

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console app:demo:load        # données de démonstration (facultatif)
symfony serve                        # puis ouvrir http://127.0.0.1:8000
```

`app:demo:load` crée 6 services avec image, 1 administrateur, 8 clients et environ 3 mois de réservations.
**Les mots de passe sont générés au hasard et affichés une seule fois** : notez-les.
Pour tout recommencer : `php bin/console app:demo:load --reset` (efface toutes les données).

### Créer un administrateur

Il est impossible de devenir admin depuis le site. Il faut s'inscrire normalement, puis lancer sur le serveur :

```bash
php bin/console app:user:promote email@exemple.com
php bin/console app:user:promote email@exemple.com --revoke   # retirer le rôle
```

## Tests de sécurité automatiques

19 tests (`tests/Security/`) prouvent que les protections fonctionnent : accès par rôle,
voter des réservations, jetons CSRF, XSS, injection SQL, mots de passe hachés, upload piégé, en-têtes HTTP.
Ils utilisent une base séparée, `barbershop_test`, vidée avant chaque test.

```bash
# Une seule fois : créer la base de test (même DATABASE_URL que .env.local, dans .env.test.local)
php bin/console doctrine:database:create --env=test
php bin/console doctrine:schema:create --env=test

# Lancer les tests
php bin/phpunit
```

## Mise en production

Dans `.env.local` (ou dans les variables d'environnement de l'hébergeur) :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=une_autre_longue_chaine_aleatoire
DATABASE_URL="mysql://utilisateur:motdepasse@hote:3306/barbershop?serverVersion=8.0&charset=utf8mb4"
```

Ajoutez aussi `TRUSTED_HOSTS='^votre-domaine\.fr$'` (seuls ces noms de domaine sont acceptés).

Puis lancez le script de déploiement, qui fait tout dans l'ordre (git pull, `composer install --no-dev`, compression des données intl, importmap, migrations, `asset-map:compile`, cache) :

```bash
bash bin/deploy.sh
```

Points importants :

- Le serveur web doit pointer sur le dossier **`public/`** (et seulement lui).
- Les dossiers `var/` et `uploads/` doivent être accessibles en écriture par PHP. `uploads/` est **hors de `public/`** : les images ne sont servies que par l'application.
- En production, les erreurs affichent une page simple (`templates/bundles/TwigBundle/Exception/error.html.twig`) sans détail technique ; le détail est écrit dans `var/log/prod-AAAA-MM-JJ.log`.
- En développement, **ne laissez pas** de dossier `public/assets/` (créé par `asset-map:compile`) : le site servirait d'anciennes versions des CSS/JS. Supprimez-le après un test en mode production.

## Règles du salon (modifiables dans `src/Service/BookingManager.php`)

| Règle | Valeur |
|---|---|
| Jours d'ouverture | du lundi au samedi |
| Horaires | 9 h – 19 h, créneaux de 30 min |
| Délai minimum | 1 h avant le rendez-vous |
| Réservation possible jusqu'à | 60 jours à l'avance |
| Réservations à venir par client | 3 maximum |
| Annulation par le client | jusqu'à 2 h avant |

## Structure

```
src/
  Command/        app:user:promote, app:demo:load
  Controller/     pages publiques, espace client, Admin/
  Entity/         User, Service, Reservation
  Enum/           ServiceCategory, ReservationStatus (transitions autorisées)
  EventSubscriber/ en-têtes HTTP de sécurité (CSP...)
  Repository/     requêtes Doctrine (paramètres liés)
  Security/Voter/ ReservationVoter (un client ne voit que ses réservations)
  Service/        BookingManager (créneaux), ImageUploader, DashboardStats
templates/        vues Twig (Bootstrap 5)
assets/           JS (Stimulus) et CSS
uploads/          images envoyées (hors public/, ignoré par Git)
```
