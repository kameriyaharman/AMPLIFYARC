#!/bin/sh
# Starts the web server and the scheduler in one container.
set -e
cd /var/www/html
export PORT="${PORT:-8080}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf

# mod_php needs the prefork module and Apache refuses to start with two.
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
a2enmod -q mpm_prefork

# The storage volume is empty and owned by root on the first start.
mkdir -p storage/app/public storage/app/private storage/app/backups
chown www-data:www-data storage/app storage/app/*

run() { su -s /bin/sh -p www-data -c "$1"; }
tries=0
until run "php artisan migrate --force"; do
    tries=$((tries + 1))
    [ "$tries" -ge 15 ] && exit 1
    echo "Database is not ready, trying again"
    sleep 4
done
run "php artisan db:seed --force"
run "php artisan optimize"

# Reminders, alerts, email queue and nightly backups.
(while true; do run "php artisan schedule:run --no-interaction" > /dev/null || echo "Scheduled tasks failed"; sleep $((60 - $(date +%s) % 60)); done) &

exec apache2-foreground
