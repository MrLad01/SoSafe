# #!/bin/sh
# php artisan migrate --force
# php artisan config:cache
# php -S 0.0.0.0:$PORT -t public

#!/bin/sh

echo "===== migrate:status (before) ====="
php artisan migrate:status

echo "===== migrating ====="
php artisan migrate --force || echo "!!!!! MIGRATION FAILED - see the error above !!!!!"

php artisan storage:link --force
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan config:cache
php artisan view:cache

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisor.conf