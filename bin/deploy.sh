#!/usr/bin/env bash
# Script de mise à jour du site EN PRODUCTION (à lancer sur le serveur, en SSH) :
#   bash bin/deploy.sh
# Il récupère la dernière version depuis GitHub puis prépare l'application.
set -euo pipefail

cd "$(dirname "$0")/.."

if ! grep -qs '^APP_ENV=prod' .env.local; then
    echo "ERREUR : .env.local doit contenir APP_ENV=prod (voir DEPLOIEMENT.md)." >&2
    exit 1
fi

echo "==> Récupération du code"
git pull --ff-only

echo "==> Dépendances PHP (sans les outils de développement)"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "==> Failles connues dans les dépendances"
composer audit --no-dev --locked || echo "ATTENTION : des failles sont signalées, mettez à jour les dépendances (voir SECURITE.md)." >&2

echo "==> Compression des données de symfony/intl (gain ~17 Mo sur le quota)"
php vendor/symfony/intl/Resources/bin/compress > /dev/null

echo "==> Dépendances JavaScript (Bootstrap, Stimulus, Turbo)"
php bin/console importmap:install

echo "==> Base de données"
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "==> CSS / JS versionnés dans public/assets"
php bin/console asset-map:compile

echo "==> Cache"
php bin/console cache:clear

echo "==> Dossier des images envoyées"
mkdir -p uploads/services
chmod 750 uploads uploads/services

echo "==> Nettoyage du cache Composer (compte dans le quota d'espace disque)"
composer clear-cache --quiet || true

echo "Déploiement terminé."
