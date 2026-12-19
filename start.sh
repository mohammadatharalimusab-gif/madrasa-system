#!/bin/sh
set -e
cd /app
# Demo-only ephemeral SQLite on Render free (data resets on restart/redeploy).
export DB_CONNECTION=sqlite
export DB_DATABASE=/app/database/database.sqlite
export SESSION_DRIVER=database
export CACHE_STORE=database
export QUEUE_CONNECTION=database
export APP_ENV=production
export APP_DEBUG=false
touch database/database.sqlite
php artisan key:generate --force --no-interaction || true
php artisan migrate:fresh --seed --force --no-interaction
php artisan config:clear --no-interaction || true
exec php -S 0.0.0.0:${PORT:-10000} -t public public/index.php
