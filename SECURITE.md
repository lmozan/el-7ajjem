# Sécurité de l'application Barbershop

Ce document résume, pour chaque risque, **ce qui est mis en place**, **où se trouve le code** et **comment le montrer en démo**.

## 1. XSS (injection de JavaScript)

| Protection | Où | Démo |
|---|---|---|
| Auto-échappement Twig actif, **aucun `\|raw`** dans les templates | `templates/` | Mettre `<script>alert(1)</script>` dans la note d'une réservation : il s'affiche en texte |
| Description de service affichée avec `\|e\|nl2br` (échappe **puis** ajoute les retours à la ligne) | `templates/catalog/show.html.twig` | Description avec `<b>` : affiché tel quel |
| **Content-Security-Policy** stricte : scripts autorisés seulement s'ils viennent du site **et** portent un *nonce* aléatoire, différent à chaque requête | `src/EventSubscriber/SecurityHeadersSubscriber.php`, `src/Security/CspNonceGenerator.php` | Outils développeur → Réseau → en-tête `Content-Security-Policy` |
| Aucun JavaScript ni style inline (`onclick`, `style="..."`) : remplacés par des classes CSS et des contrôleurs Stimulus | `assets/controllers/viz_controller.js`, `assets/styles/app.css` | Console : `document.body.setAttribute('style','background:red')` est bloqué |
| Validation de toutes les entrées (longueur, format, regex) | Contraintes `#[Assert\...]` dans `src/Entity/`, `src/Form/` | Prénom `<b>` refusé à l'inscription |

## 2. Injection SQL

| Protection | Où |
|---|---|
| Toutes les requêtes passent par Doctrine (Query Builder) avec **paramètres liés** (`:param` + `setParameter`) ; aucune requête SQL concaténée | `src/Repository/*.php` |
| Recherche client : les caractères `%` et `_` sont échappés avant le `LIKE` | `UserRepository::search()` |
| Filtres d'URL validés (`ServiceCategory::tryFrom`, `filter_var`) avant d'être utilisés | `src/Controller/CatalogController.php` |

Démo : `/admin/clients?q=' OR '1'='1` → 0 résultat.

## 3. CSRF (requêtes forgées)

| Protection | Où |
|---|---|
| Jeton CSRF sur **tous** les formulaires Symfony (inscription, service) et sur la connexion / déconnexion | `config/packages/csrf.yaml`, `security.yaml` (`enable_csrf: true`) |
| Jeton **propre à chaque action et à chaque objet** sur les boutons : `delete-service-{id}`, `cancel-reservation-{id}`, `reservation-status-{id}`, `delete-client-{id}`, `book-reservation` | Contrôleurs (`isCsrfTokenValid`) + templates (`csrf_token(...)`) |
| Actions sensibles uniquement en **POST** (un lien GET ne peut rien supprimer) | `methods: ['POST']` sur les routes |
| Déconnexion en POST avec jeton | `templates/base.html.twig` |
| Cookie de session `SameSite=Lax` | `config/packages/framework.yaml` |

Démo : modifier la valeur du champ caché `_token` dans les outils développeur, puis valider : « Jeton de sécurité invalide ».

## 4. Contrôle d'accès

| Protection | Où |
|---|---|
| Rôles `ROLE_USER` / `ROLE_ADMIN` (l'admin hérite des droits client) | `security.yaml` → `role_hierarchy` |
| `access_control` : `/admin` réservé aux admins, `/compte` aux connectés | `security.yaml` |
| Double vérification dans chaque contrôleur : `#[IsGranted('ROLE_ADMIN')]` | `src/Controller/Admin/*.php` |
| **Voter** : un client ne voit / n'annule **que ses propres** réservations (protection IDOR) | `src/Security/Voter/ReservationVoter.php` |
| Un compte admin ne peut pas être supprimé depuis le site | `Admin/ClientController::delete()` |
| Passage en admin uniquement en ligne de commande (pas d'escalade de privilèges via le site) | `php bin/console app:user:promote email` |

Démo : connecté en client A, ouvrir `/compte/reservations/{id d'une réservation de B}` → **403**. Client sur `/admin` → **403**.

## 5. Upload de fichiers

| Protection | Où |
|---|---|
| Type MIME **réel** vérifié (lecture du contenu, pas l'extension) : JPG / PNG / WEBP uniquement | `src/Form/ServiceType.php` (contrainte `Image`) |
| Taille max 10 Mo, dimensions max 5000 px (limites PHP alignées dans `public/.user.ini`) | idem |
| Image **ré-encodée** par GD (WEBP) et réduite à 1600 px (512 px pour une photo de profil) : le fichier d'origine n'est jamais gardé, donc tout contenu caché et les métadonnées EXIF/GPS disparaissent | `src/Service/ImageUploader.php` |
| Fichier **renommé** avec un UUID aléatoire, extension choisie d'après le vrai type | `src/Service/ImageUploader.php` |
| Stockage **hors de `public/`** (`uploads/services/`) : impossible d'exécuter un fichier envoyé | `config/services.yaml` |
| Images servies par un contrôleur qui n'accepte que le format `uuid.(jpg\|png\|webp)` (pas de `../`), avec `X-Content-Type-Options: nosniff` | `src/Controller/MediaController.php` |
| **Photos de profil** : mêmes contrôles (`src/Form/ProfileType.php`), dossier séparé `uploads/avatars/`, visibles **seulement par leur propriétaire et l'admin** (404 pour un autre client), jamais en cache partagé (`Cache-Control: private`) ; suppression en POST + jeton CSRF ; fichier effacé du disque quand la photo ou le compte est supprimé | `src/Controller/AccountController.php`, `MediaController::avatar()` |
| Le formulaire de profil ne contient ni l'email ni les rôles : ajouter un champ `roles` au HTML est refusé (« extra fields ») | `src/Form/ProfileType.php` |

Démo : renommer un fichier PHP en `photo.jpg` et l'envoyer → « Formats acceptés : JPG, PNG ou WEBP ».

## 6. Mots de passe et authentification

| Protection | Où |
|---|---|
| Hachage natif Symfony (`auto` → bcrypt coût 13), jamais en clair | `security.yaml` → `password_hashers` |
| Mot de passe fort exigé : 8 caractères min., minuscule + majuscule + chiffre | `src/Form/RegistrationFormType.php` |
| **Anti force brute** : 5 essais ratés → blocage 15 min | `security.yaml` → `login_throttling` |
| Même message pour « email inconnu » et « mauvais mot de passe » (on ne peut pas deviner quels emails sont inscrits) | comportement par défaut de Symfony |
| Cookie de session `HttpOnly` (illisible en JavaScript), `Secure` en HTTPS, `SameSite=Lax`, expiration après 2 h d'inactivité | `config/packages/framework.yaml` |

Démo : `SELECT email, password FROM user;` → `$2y$13$...`

## 7. En-têtes HTTP de sécurité

Ajoutés à chaque réponse par `src/EventSubscriber/SecurityHeadersSubscriber.php` :

| En-tête | Rôle |
|---|---|
| `Content-Security-Policy` | Limite les scripts, styles, images… à notre site (voir XSS) ; `frame-ancestors 'none'`, `form-action 'self'`, `object-src 'none'` |
| `X-Frame-Options: DENY` | Interdit d'afficher le site dans une iframe (clickjacking) |
| `X-Content-Type-Options: nosniff` | Le navigateur ne « devine » pas le type d'un fichier |
| `Referrer-Policy: strict-origin-when-cross-origin` | N'envoie pas l'URL complète aux autres sites |
| `Permissions-Policy` | Coupe caméra, micro, géolocalisation, paiement |
| `Cross-Origin-Opener-Policy: same-origin` | Isole la fenêtre des autres sites |
| `Strict-Transport-Security` | Force le HTTPS (envoyé seulement quand le site est en HTTPS) |
| *(retrait de)* `X-Powered-By` | Ne révèle pas la version de PHP |

## 8. Règles métier qui protègent aussi les données

- Réservation : créneau vérifié côté serveur (horaires, jours ouverts, pas dans le passé, pas de chevauchement), verrou (`symfony/lock`) contre deux réservations simultanées du même créneau, 3 réservations à venir max par client.
- Le **prix est copié** au moment de la réservation : modifier le prix d'un service ne change pas les réservations existantes.
- Statuts : seuls les changements logiques sont acceptés (en attente → confirmée → terminée, annulation possible avant) ; « terminée » seulement après l'heure du rendez-vous.
- Un service déjà réservé ne peut pas être supprimé (seulement désactivé).

## 9. Dépendances à jour

- `composer audit` compare les versions installées aux failles publiées (base de données Packagist / FriendsOfPHP).
- Le 22/12/2026, il signalait 67 failles dans Symfony 7.4.25 et Twig 3.31 (dont une fixation de session, un fichier uploadé pointant vers n'importe quel fichier du serveur, un contournement d'`access_control`).
- Correction : `composer update "symfony/*" "twig/*" --with-all-dependencies` → Symfony 7.4.27, Twig 3.32.1. `composer audit` : aucune faille.
- À relancer avant chaque mise en ligne : une application sûre aujourd'hui peut devenir vulnérable demain sans changer une ligne de code.

## 10. Preuves automatiques (tests)

Chaque protection ci-dessus est vérifiée par un test dans `tests/Security/` (`php bin/phpunit`) :

| Fichier | Ce qui est prouvé |
|---|---|
| `AccessControlTest` | visiteur redirigé vers la connexion ; client refusé (403) sur `/admin` ; un client ne peut ni voir ni annuler la réservation d'un autre ; id non numérique → 404 |
| `CsrfTest` | annulation, changement de statut et suppression de client refusés sans jeton valide ; annulation acceptée avec le jeton de la page ; déconnexion par lien GET refusée (405) |
| `InputSecurityTest` | un nom `<script>` est affiché échappé ; injections SQL dans les filtres sans effet ; mot de passe haché à l'inscription et jamais `ROLE_ADMIN` ; en-têtes CSP, X-Frame-Options, nosniff |
| `ImageUploaderTest` | un script PHP envoyé comme « photo.jpg » est refusé ; une vraie image est renommée en UUID |

Vérification de la vérification : en ajoutant `|raw` sur le nom d'un client, le test XSS échoue.

## Note sur l'environnement de développement

En mode `dev`, la barre de debug Symfony ajoute ses propres nonces et `'unsafe-inline'` à la CSP (les navigateurs ignorent `'unsafe-inline'` dès qu'un nonce est présent). En **production**, la CSP est exactement celle définie dans `SecurityHeadersSubscriber`.
