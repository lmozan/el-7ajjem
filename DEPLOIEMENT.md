# Mise en ligne sur AlwaysData (offre gratuite)

Ce guide met le site en ligne à l'adresse `https://COMPTE.alwaysdata.net`. Remplacez **`COMPTE`** par le nom de votre compte AlwaysData partout dans ce guide.

L'offre gratuite donne 100 Mo, PHP, une base MySQL/MariaDB, le HTTPS et un accès SSH. Une fois installé, le site occupe environ 50 Mo.

> Les noms de menus de l'interface AlwaysData peuvent légèrement changer. En cas de doute, la documentation officielle est sur https://help.alwaysdata.com.

---

## 0. Pré-requis : le code sur GitHub

Le serveur récupère le code depuis GitHub (`git clone`).

- **Dépôt public** (le plus simple) : le serveur peut cloner sans authentification, et l'enseignant voit l'historique des commits. Aucun secret n'est dans le dépôt : `.env` ne contient que des valeurs d'exemple, et les vrais mots de passe sont dans `.env.local`, ignoré par Git.
- **Dépôt privé** : il faut ajouter une *deploy key*. Générez une clé SSH sur le serveur (`ssh-keygen -t ed25519`), puis ajoutez la clé publique dans GitHub → *Settings* → *Deploy keys*, et clonez avec l'adresse `git@github.com:...`.

## 1. Créer le compte

1. Inscrivez-vous sur https://www.alwaysdata.com et choisissez l'offre gratuite (*Free*, 100 Mo).
2. Le nom du compte (`COMPTE`) donne l'adresse du site : `COMPTE.alwaysdata.net`.

## 2. Choisir la version de PHP

Dans l'administration, ouvrez **Environnement** → **PHP** et choisissez la version **8.3** (8.2 minimum).

## 3. Créer la base de données

1. Ouvrez **Bases de données** → **MySQL** → **Ajouter une base**. Nommez-la par exemple `COMPTE_barbershop`.
2. Ouvrez **Utilisateurs** → **Ajouter un utilisateur**. Donnez-lui les droits sur cette base et choisissez un mot de passe fort.
3. Notez trois informations :
   - L'hôte : en général `mysql-COMPTE.alwaysdata.net`.
   - La version du serveur, affichée dans l'interface (souvent **MariaDB 10.x** ou **11.x**).
   - Le nom d'utilisateur et le mot de passe.

## 4. Se connecter en SSH

1. Ouvrez **Accès distant** → **SSH**, modifiez l'utilisateur SSH et cochez *connexion par mot de passe*.
2. Depuis Windows (PowerShell) :

```powershell
ssh COMPTE@ssh-COMPTE.alwaysdata.net
```

## 5. Installer le projet (sur le serveur, en SSH)

```bash
cd ~/www
git clone https://github.com/UTILISATEUR/DEPOT.git barbershop
cd barbershop
nano .env.local
```

Contenu de `.env.local`. Adaptez les valeurs ; sous nano, `Ctrl+O` enregistre et `Ctrl+X` quitte.

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=COLLER_ICI_UNE_CHAINE_ALEATOIRE
DATABASE_URL="mysql://UTILISATEUR_BDD:MOT_DE_PASSE@mysql-COMPTE.alwaysdata.net:3306/COMPTE_barbershop?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
TRUSTED_HOSTS='^COMPTE\.alwaysdata\.net$'
```

- Pour `APP_SECRET`, générez une valeur avec `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.
- Dans `serverVersion`, mettez la version vue à l'étape 3 :
  - MariaDB : `10.11.2-MariaDB` ou `11.4.2-MariaDB`, par exemple.
  - MySQL : `8.0`.
- Si le mot de passe de la base contient des caractères spéciaux (`@ : / # ?`), encodez-les : `@` s'écrit `%40`, `#` s'écrit `%23`, etc.

Lancez ensuite l'installation, puis protégez le fichier `.env.local` :

```bash
bash bin/deploy.sh
chmod 600 .env.local
```

## 6. Faire pointer le site sur `public/`

1. Ouvrez **Web** → **Sites** et modifiez le site `COMPTE.alwaysdata.net` :
   - Type : **PHP**.
   - Répertoire racine : `/www/barbershop/public`.
2. Dans l'onglet **SSL** du site, cochez **Forcer le HTTPS** si l'option existe. Le fichier `public/.htaccess` redirige déjà le HTTP vers le HTTPS.

**Seul `public/` doit être visible depuis le web.** `.env.local`, `src/`, `var/` et `uploads/` restent inaccessibles.

## 7. Charger les données de démo et créer l'admin

```bash
php bin/console app:demo:load
```

**Notez les mots de passe affichés** : ils ne seront plus montrés. Pour créer votre propre compte admin à la place, inscrivez-vous sur le site puis lancez :

```bash
php bin/console app:user:promote votre@email.fr
```

## 8. Vérifications

Depuis votre PC (PowerShell) :

```powershell
curl.exe -sI https://COMPTE.alwaysdata.net/
```

Vous devez voir :

- `HTTP/... 200`
- `content-security-policy: default-src 'self'; script-src 'self' 'nonce-...'` (sans `unsafe-inline`)
- `x-frame-options: DENY`
- `strict-transport-security: max-age=31536000; includeSubDomains`

**Si `strict-transport-security` est absent**, Symfony ne voit pas que la requête est en HTTPS : le HTTPS est géré par un proxy devant le site. Le cookie de session ne serait alors pas marqué `Secure`. Ajoutez la ligne suivante dans `.env.local`, puis lancez `php bin/console cache:clear` :

```dotenv
SYMFONY_TRUSTED_PROXIES=REMOTE_ADDR
```

Ne l'ajoutez que si c'est nécessaire. Cette ligne fait confiance à l'en-tête `X-Forwarded-For`, qui n'est sûr que si le site est uniquement joignable à travers le proxy de l'hébergeur.

Autres contrôles :

| Test | Résultat attendu |
|---|---|
| `https://COMPTE.alwaysdata.net/.env` | 404 |
| `https://COMPTE.alwaysdata.net/_profiler` | 404 (pas de barre de debug en production) |
| `https://COMPTE.alwaysdata.net/page-inexistante` | page « Page introuvable » |
| Connexion, réservation, annulation, admin | fonctionnent |
| Quota (**Tableau de bord** AlwaysData) | environ 50 Mo utilisés |

## Mettre à jour le site plus tard

Sur votre PC, faites `git push`. Puis sur le serveur :

```bash
cd ~/www/barbershop && bash bin/deploy.sh
```

## En cas de problème

| Symptôme | Piste |
|---|---|
| Page blanche ou « Une erreur est survenue » | Lire `tail -n 50 var/log/prod-*.log` |
| `400 Bad Request` | `TRUSTED_HOSTS` ne correspond pas à l'adresse du site |
| Erreur de connexion à la base | Hôte, utilisateur, mot de passe (caractères spéciaux encodés ?) et `serverVersion` dans `.env.local` |
| CSS absent | `public/assets/` manquant : relancer `bash bin/deploy.sh` |
| Quota dépassé | `composer clear-cache`, puis vérifier `du -sh ~/* ~/.cache` |
