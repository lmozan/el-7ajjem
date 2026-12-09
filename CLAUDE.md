# Projet : Barbershop — Réservation de services (Symfony)

## Contexte

Projet pour le module "développement des applications sécurisées". Application Symfony permettant aux clients de réserver des services dans un barbershop, avec un espace client et un dashboard admin.

**Thème "barbershop" non listé dans le sujet officiel — à faire valider par l'enseignant avant de commencer.** Il est proche des thèmes "Cabinet" ou "Resto" (solo ou 2 max).

## Équipe

- Nombre de personnes : **1** → 2 entités CRUD minimum : **Service** et **Reservation**
- Nombre d'entités CRUD minimum requis (hors entité User) :
  - 1 personne → 2 entités
  - 2 personnes → 4 entités
  - 3 personnes → 6 entités
  - 4 personnes → 8 entités

## Stack

- Symfony 7 (webapp skeleton), Doctrine ORM, Twig
- Base de données : MySQL/MariaDB
- Front : Bootstrap (ou maquette HTML/CSS/JS faite maison)
- Authentification : Symfony Security (make:user, make:auth)

## Entités prévues

1. **User** (fourni par make:user — ne compte pas dans le quota)
2. **Service** — nom, description, prix, durée, image (upload obligatoire), catégorie
3. **Reservation** — client (User), service, date/heure, statut (en attente / confirmée / terminée / annulée)
4. **Barber** — nom, photo, spécialité, disponibilités *(si 2+ personnes)*
5. **Review** ou **Product** (ex. cire, huile à barbe) *(si 3+ personnes)*
6. *(ajouter selon la taille de l'équipe)*

## Fonctionnalités — Espace Admin

1. Gérer les services/produits (CRUD + upload d'image obligatoire)
2. Gérer les réservations (confirmer, annuler, marquer comme terminée)
3. Gérer les clients
4. Dashboard de statistiques (réservations par jour/mois, service le plus demandé, chiffre d'affaires)

## Fonctionnalités — Espace Client

1. Inscription, connexion, consultation du compte
2. Liste de ses réservations
3. Parcourir/filtrer les services (prix, durée, coiffeur)
4. Prendre une réservation (choix du service, du coiffeur, du créneau)

## Exigences de sécurité (point central de l'évaluation)

- **XSS** : ne jamais utiliser `|raw` dans Twig sauf nécessité justifiée ; laisser l'auto-échappement actif ; valider toutes les entrées utilisateur.
- **Injection SQL** : utiliser uniquement le Query Builder / repositories Doctrine avec des paramètres liés, jamais de requêtes SQL concaténées.
- **CSRF** : jetons CSRF sur tous les formulaires, y compris les actions de suppression/annulation (pas seulement les forms Symfony Form, aussi les boutons d'action).
- **Contrôle d'accès** : `ROLE_USER` / `ROLE_ADMIN`, règles `access_control` dans `security.yaml`, voters pour qu'un client ne voie que ses propres réservations.
- **Upload sécurisé** : valider le type MIME réel (pas juste l'extension), limiter la taille, renommer les fichiers (uuid), stocker hors de `public/` si possible ou dans un dossier dédié non exécutable.
- **Mots de passe** : hashage via le hasher Symfony natif (bcrypt/argon2i), jamais en clair.

## Exigences de livraison

- Application en **mode production**, **responsive**.
- Hébergement (même gratuit) à prévoir.
- **Git obligatoire pour chaque membre** — chaque personne doit avoir ses propres commits visibles dans l'historique.
- Si travail en équipe, chaque membre doit pouvoir présenter sa partie en démo.
- Démo de validation sur PC en dernière semaine du module.

## Plan de développement (ordre conseillé)

1. Installation Symfony, premier contrôleur + template de test.
2. `make:user`, `make:auth`, `make:registration-form` — inscription/connexion.
3. Entité `Service` : make:entity → make:migration → migrate → make:crud ; ajouter l'upload d'image.
4. Entité `Reservation` avec relations (User, Service) ; formulaire de réservation côté client.
5. Entités additionnelles selon taille d'équipe (Barber, Review, Product...).
6. Espace admin protégé par `ROLE_ADMIN` (access_control) + dashboard statistiques.
7. Passe de sécurité complète : CSRF, validation stricte, voters, upload sécurisé.
8. Intégration Bootstrap / responsive, mode production (`APP_ENV=prod`, cache, assets).
9. Déploiement/hébergement, test final, préparation démo.

## Instructions pour Claude Code

- Avancer étape par étape dans l'ordre ci-dessus ; ne pas tout générer d'un coup.
- Après chaque étape : lancer le serveur, vérifier que ça fonctionne, corriger les erreurs avant de passer à la suite.
- Expliquer en langage simple ce qui est fait à chaque étape (l'utilisateur apprend Symfony en même temps).
- Committer après chaque étape fonctionnelle avec un message clair en français ou anglais.
- Toujours appliquer les règles de sécurité ci-dessus par défaut, sans attendre qu'on le demande (auto-échappement Twig, requêtes paramétrées, CSRF, access_control).
- Ne jamais désactiver une vérification de sécurité Symfony pour "aller plus vite".
