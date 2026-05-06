#!/bin/sh
set -e

# Initialize storage directory if empty
# -----------------------------------------------------------
# If the storage directory is empty, copy the initial contents
# and set the correct permissions.
# -----------------------------------------------------------
if [ ! "$(ls -A /var/www/storage)" ]; then
  echo "Initializing storage directory..."
  cp -R /var/www/storage-init/. /var/www/storage
  chown -R www-data:www-data /var/www/storage
fi

# Remove storage-init directory
rm -rf /var/www/storage-init

# Run Laravel migrations
# -----------------------------------------------------------
# Ensure the database schema is up to date.
# -----------------------------------------------------------
php artisan migrate --force

# Minimal auth bootstrap
# -----------------------------------------------------------
# Safe to run on every boot: creates only the demo auth rows that are
# missing, without duplicating records.
# -----------------------------------------------------------
php artisan app:ensure-demo-auth --no-interaction
php artisan db:seed --force --class=Database\\Seeders\\CategorySeeder
php artisan db:seed --force --class=Database\\Seeders\\DealerAccountsSeeder
php artisan db:seed --force --class=Database\\Seeders\\ListingDemoSeeder


# Clear and cache configurations
# -----------------------------------------------------------
# Improves performance by caching config and routes.
# -----------------------------------------------------------
# php artisan config:cache
# php artisan route:cache

php artisan optimize:clear

# Run the default command
exec "$@"
