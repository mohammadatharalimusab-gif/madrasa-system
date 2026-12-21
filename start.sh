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
# Only generate a key when none is set; regenerating on every boot logs everyone out.
if ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
  php artisan key:generate --force --no-interaction || true
fi
# Never wipe on boot: migrate (not migrate:fresh), and seed demo data only
# when the database is empty, so test entries survive a sleep/wake cycle
# for as long as the free host keeps the filesystem.
php artisan migrate --force --no-interaction
php artisan tinker --execute="if (\\App\\Models\\User::count() === 0) { \\Illuminate\\Support\\Facades\\Artisan::call('db:seed', ['--force' => true]); }" --no-interaction
php artisan storage:link --no-interaction || true
php artisan config:clear --no-interaction || true
exec php -S 0.0.0.0:${PORT:-10000} -t public public/index.php
