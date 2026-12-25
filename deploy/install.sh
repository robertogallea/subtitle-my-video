#!/usr/bin/env bash
# Sets up the app on a fresh Ubuntu 24.04 server. Run it again after `git pull` to update.
#   sudo git clone https://github.com/robertogallea/subtitle-my-video.git /var/www/subtitles
#   sudo /var/www/subtitles/deploy/install.sh subtitles.example.com
set -euo pipefail

DOMAIN="${1:?Usage: sudo deploy/install.sh subtitles.example.com}"
APP="$(cd "$(dirname "$0")/.." && pwd)"
PHP=8.3
[ "$(id -u)" = 0 ] || { echo 'Run this script with sudo.' >&2; exit 1; }
cd "$APP"

export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
apt-get update -qq
apt-get install -y -qq nginx supervisor cron ffmpeg composer unzip curl ca-certificates \
    php$PHP-{cli,fpm,sqlite3,mbstring,xml,curl}

# Vite needs a newer Node than Ubuntu ships.
if ! node -e 'process.exit(+process.versions.node.split(".")[0] >= 22 ? 0 : 1)' 2>/dev/null; then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y -qq nodejs
fi

if [ ! -f .env ]; then
    cp .env.example .env
    sed -i "s|^APP_ENV=.*|APP_ENV=production|; s|^APP_DEBUG=.*|APP_DEBUG=false|; s|^APP_URL=.*|APP_URL=https://$DOMAIN|" .env
    echo 'SESSION_SECURE_COOKIE=true' >> .env
fi

composer install --no-dev --optimize-autoloader --no-interaction --quiet
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
npm ci --ignore-scripts --silent
npm run build --silent

touch database/database.sqlite
chown -R www-data:www-data storage database bootstrap/cache
chown root:www-data .env && chmod 640 .env

as_app() { runuser -u www-data -- php artisan "$@"; }
as_app migrate --force
as_app whisper:install --model="$(sed -n 's/^WHISPER_MODEL=//p' .env)"
as_app optimize

cp php/uploads.ini "/etc/php/$PHP/fpm/conf.d/99-subtitles.ini"
fill() { sed "s|__DOMAIN__|$DOMAIN|g; s|__APP__|$APP|g; s|__PHP__|$PHP|g" "$1"; }
# Certbot edits the nginx file to add HTTPS: don't overwrite it on updates.
[ -f /etc/nginx/sites-available/subtitles ] || fill deploy/nginx.conf > /etc/nginx/sites-available/subtitles
ln -sf /etc/nginx/sites-available/subtitles /etc/nginx/sites-enabled/subtitles
fill deploy/supervisor.conf > /etc/supervisor/conf.d/subtitles.conf
echo "* * * * * www-data cd $APP && php artisan schedule:run > /dev/null 2>&1" > /etc/cron.d/subtitles

nginx -t
service php$PHP-fpm restart
service nginx restart
service supervisor start || true
service cron start || true
supervisorctl reread
supervisorctl update
as_app queue:restart

cat <<DONE

Installed. Two things left:
  1. HTTPS (required: cookies are secure-only):
       apt install certbot python3-certbot-nginx && certbot --nginx -d $DOMAIN
  2. Set SUBTITLES_CONTACT in $APP/.env, then run: runuser -u www-data -- php artisan optimize
DONE
