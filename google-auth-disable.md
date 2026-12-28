sudo -u www-data php artisan security:2fa-disable \
  --user=admin@example.com \
  --reason="Lost authenticator"