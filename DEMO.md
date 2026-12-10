# Scénario de démonstration (environ 15 minutes)

## Avant la démo (la veille)

- [ ] Le site en ligne répond : `https://COMPTE.alwaysdata.net`
- [ ] Données de démo chargées (`php bin/console app:demo:load --reset`) et **mots de passe notés** :
  - l'admin `admin@barbershop.test` ;
  - deux clients, `lucas.martin@example.com` et `hugo.bernard@example.com`.
- [ ] Plan B en local : Laragon lancé (*Start All*), puis `symfony serve`. Le site doit répondre sur http://127.0.0.1:8000.
- [ ] Deux navigateurs prêts (par exemple Chrome et Edge, ou une fenêtre privée) : un pour le client, un pour l'admin.
- [ ] Préparer une vraie image JPG et un « faux » fichier image (un `.txt` renommé en `.jpg`) pour le test d'upload.
- [ ] `git log --oneline` : l'historique des commits est visible (une étape par commit).

---

## 1. Présentation rapide (1 min)

« Application de réservation pour un barbershop. Symfony 7, Doctrine, Twig, Bootstrap. Deux espaces : client et administrateur. Deux entités CRUD en plus de User : **Service** et **Reservation**. »

## 2. Parcours client (4 min)

1. **Accueil**, puis **Services** : filtrer par catégorie, prix max et durée max.
2. **Inscription** : montrer les règles du mot de passe (8 caractères minimum, une majuscule, une minuscule, un chiffre), puis la connexion automatique.
3. **Prendre rendez-vous** : choisir un service et un jour. Seuls les créneaux libres sont proposés : horaires d'ouverture, pas de chevauchement, au moins 1 h à l'avance, pas le dimanche.
4. **Mes réservations** : la réservation est « En attente ». **Annuler** affiche une confirmation.
5. Réduire la fenêtre ou passer en vue mobile (F12, icône téléphone) : le site est **responsive**.

## 3. Parcours admin (4 min)

1. Se connecter en admin, puis ouvrir le **tableau de bord** : rendez-vous du jour, réservations à confirmer, chiffre d'affaires, graphiques (survol d'une barre, vue « tableau »), services les plus demandés.
2. **Réservations** : confirmer la réservation faite par le client. Dans l'autre navigateur, le client la voit « Confirmée ».
3. **Services** :
   - Créer un service avec une **vraie image** : l'image est renommée avec un identifiant aléatoire.
   - Essayer avec le **faux fichier image** : il est refusé (« Formats acceptés : JPG, PNG ou WEBP »).
   - Essayer de supprimer un service déjà réservé : c'est refusé, il faut le désactiver.
4. **Clients** : recherche, fiche d'un client avec son historique.

## 4. Démonstrations de sécurité (5 min)

Le détail de chaque protection est dans [SECURITE.md](SECURITE.md).

| Attaque | Comment la montrer | Résultat |
|---|---|---|
| **Accès admin par un client** | Connecté en client, taper `/admin` dans l'adresse | Page **403 Accès refusé** |
| **IDOR** (voir la réservation d'un autre) | Client Hugo, ouvrir `/compte/reservations/{id}` d'une réservation de Lucas | **403** (voter) |
| **XSS** | Réserver avec la note `<script>alert('xss')</script>` | La note s'affiche en texte, aucune alerte |
| **CSP** | F12, onglet Console, taper `document.body.setAttribute('style','background:red')` | Bloqué : message « violates the following Content Security Policy » |
| **Injection SQL** | Admin, Clients, rechercher `' OR '1'='1` | 0 résultat, aucune erreur |
| **CSRF** | F12, modifier la valeur du champ caché `_token` d'un bouton « Annuler », puis cliquer | « Jeton de sécurité invalide » |
| **Force brute** | Se tromper 6 fois de mot de passe sur un même email | « Trop de tentatives… 15 minutes » |
| **Énumération de comptes** | Mauvais mot de passe, puis email inexistant | Même message « Identifiants invalides » |
| **Mots de passe** | Montrer la table `user` (phpMyAdmin d'AlwaysData ou Laragon) | `$2y$13$…` (bcrypt), jamais en clair |
| **Fichiers sensibles** | Ouvrir `/.env` et `/_profiler` | 404 |
| **En-têtes** | F12, Réseau, cliquer la page, En-têtes de réponse | CSP, X-Frame-Options, HSTS… |

## 5. Questions fréquentes de l'enseignant

- **« Pourquoi pas de `|raw` ? »** Twig échappe tout automatiquement. La description d'un service utilise `|e|nl2br` : on échappe d'abord, puis on ajoute les retours à la ligne.
- **« Où sont stockées les images ? »** Dans `uploads/`, hors de `public/`. Elles sont servies par un contrôleur qui accepte seulement un nom de la forme `uuid.jpg|png|webp`. Un fichier envoyé ne peut donc jamais être exécuté.
- **« Comment devient-on admin ? »** Uniquement en ligne de commande sur le serveur : `app:user:promote`. Aucune route du site ne permet de changer de rôle.
- **« Que se passe-t-il si deux clients réservent le même créneau en même temps ? »** Un verrou (`symfony/lock`) entoure la vérification et l'enregistrement : le deuxième client reçoit « créneau indisponible ».
- **« Le prix change, que deviennent les réservations ? »** Le prix est copié dans la réservation au moment où elle est faite.
- **« Pourquoi un client ne peut-il pas mettre une réservation en "terminée" ? »** Seul l'admin change les statuts, et seulement selon les transitions prévues (`ReservationStatus::allowedTransitions()`). « Terminée » n'est possible qu'après l'heure du rendez-vous.
