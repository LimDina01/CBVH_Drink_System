#!/usr/bin/env bash
set -e

echo "🚀 Deploying CBVH Drink System (Production)..."

# Enter brief maintenance mode so active polls don't hit partial compiled views, always restore on exit
trap 'php artisan up || true' EXIT
php artisan down --refresh=15 || true

# 1. Reset any local changes to tracked files (e.g. seeders) and pull latest code
git checkout -- database/seeders/DatabaseSeeder.php 2>/dev/null || true
git pull origin main

# 2. Ensure deploy user & web server have write access
mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views
touch storage/logs/laravel.log
sudo chown -R $USER:www-data storage bootstrap/cache database 2>/dev/null || true
sudo chmod -R 777 storage bootstrap/cache database 2>/dev/null || true

# 3. Install PHP production dependencies (skips dev tools)
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# 3. Build optimized frontend assets
npm ci || npm install
npm run build

# 4. Run database migrations safely
php artisan migrate --force

# 5. Ensure storage link exists
php artisan storage:link || true

# 6. Cache configuration, routes, and views for maximum performance
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 7. Ensure SQLite permanent WAL mode and permissions
php artisan tinker --execute="DB::statement('PRAGMA journal_mode=WAL;');" || true
sudo chown -R $USER:www-data storage bootstrap/cache database
sudo chmod -R 777 storage bootstrap/cache database
sudo chmod 666 database/database.sqlite* 2>/dev/null || true

# 8. Reload PHP-FPM
sudo systemctl reload php8.5-fpm || sudo systemctl reload php8.4-fpm || sudo systemctl reload php8.3-fpm || sudo systemctl reload php-fpm || true

# 9. Ensure Laravel scheduler cron is installed (idempotent)
#    Keeps every other crontab line; replaces any older schedule:run line for this app dir.
APP_DIR="$(pwd)"
PHP_BIN="$(command -v php || echo php)"
CRON_LINE="* * * * * cd ${APP_DIR} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1"
if command -v crontab >/dev/null 2>&1; then
    (crontab -l 2>/dev/null | awk -v d="cd ${APP_DIR} &&" '!(index($0, d) && index($0, "artisan schedule:run"))'; echo "${CRON_LINE}") | crontab - || true
fi

echo "✅ Deployment completed successfully!"

