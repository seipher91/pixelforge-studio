# Deploying to an Ubuntu VPS

A plain, single-server setup: Nginx + PHP-FPM, PostgreSQL (or MySQL), Supervisor
for the queue worker and cron for the scheduler, HTTPS from Let's Encrypt.
Written for Ubuntu 24.04; replace `example.com` with your domain and adjust the
PHP version if you install a different one.

## This demo: pixelforge.vittoriobarile.com

The live demo runs on a VPS shared with other sites, so it differs from the
generic steps below in a few places:

- **Own system user** `pixelforge` (no shell) with its own PHP-FPM pool
  (`/etc/php/8.4/fpm/pool.d/pixelforge.conf`, socket `/run/php/pixelforge.sock`),
  its own PostgreSQL role and database, and its own nginx file
  (`/etc/nginx/sites-available/zz-pixelforge`). Run `nginx -t` and `php-fpm8.4 -t`
  before every reload: a broken file stops the other sites too.
- **HTTPS** with `certbot certonly --webroot -w /var/www/letsencrypt`, not
  `certbot --nginx`, which could rewrite the other sites' files.
- **Queue worker** as the systemd unit `pixelforge-queue` (instead of Supervisor),
  **scheduler** in `/etc/cron.d/pixelforge-scheduler`, both as `pixelforge`.
- **Release directories**: `/var/www/pixelforge/releases/<stamp>-<sha>`,
  `shared/.env` and `shared/storage` linked into each one, and `current` switched
  atomically. The server has no Node: assets are built locally.

Deploys run from a developer machine with `scripts/deploy-vps.sh`:

```bash
scripts/deploy-vps.sh --env          # upload .env.production (gitignored) as shared/.env
scripts/deploy-vps.sh --seed         # first deploy: origin/main, then db:seed
scripts/deploy-vps.sh [commit]       # later deploys (default: origin/main)
scripts/deploy-vps.sh --rollback     # back to the previous release
scripts/deploy-vps.sh --list
```

The script refuses a commit without a green push run of the `tests` workflow,
takes a lock on the server, dumps the database to `~/backups/pixelforge/`, runs
`composer install --no-dev`, `migrate --force` and `optimize` in the new release,
then switches `current`, reloads PHP-FPM, restarts the worker and checks `/up`.

## 1. Packages

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip nginx supervisor
sudo add-apt-repository -y ppa:ondrej/php      # PHP 8.4 (the dependencies need 8.4.1 or later)
sudo apt install -y php8.4-fpm php8.4-cli php8.4-pgsql php8.4-mysql php8.4-sqlite3 \
    php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
```

## 2. Database

PostgreSQL:

```bash
sudo apt install -y postgresql
sudo -u postgres psql -c "CREATE USER pixelforge_studio WITH PASSWORD 'choose-a-strong-password';"
sudo -u postgres psql -c "CREATE DATABASE pixelforge_studio OWNER pixelforge_studio;"
```

or MySQL / MariaDB:

```bash
sudo apt install -y mysql-server
sudo mysql -e "CREATE DATABASE pixelforge_studio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'pixelforge_studio'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
  GRANT ALL ON pixelforge_studio.* TO 'pixelforge_studio'@'localhost';"
```

## 3. The application

```bash
sudo mkdir -p /var/www/pixelforge-studio && sudo chown $USER:www-data /var/www/pixelforge-studio
git clone https://github.com/seipher91/pixelforge-studio.git /var/www/pixelforge-studio
cd /var/www/pixelforge-studio

composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME="Pixelforge Studio"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com

DB_CONNECTION=pgsql            # or mysql
DB_HOST=127.0.0.1
DB_PORT=5432                   # 3306 for MySQL
DB_DATABASE=pixelforge_studio
DB_USERNAME=pixelforge_studio
DB_PASSWORD=choose-a-strong-password

PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=            # the production key, see step 8
PIXELFORGE_WEBHOOK_SECRET=     # its whsec_... secret, see step 8

SEED_ADMIN_EMAIL=admin@example.com
SEED_ADMIN_PASSWORD=a-long-random-password
SEED_DEMO_EMAIL=demo@example.com
SEED_DEMO_PASSWORD=another-long-random-password
```

Then build and migrate. The frontend build runs `php artisan` (Wayfinder generates
the TypeScript route helpers), so it has to happen after `composer install` and
with a working `.env`:

```bash
npm ci
npm run build
php artisan migrate --force
php artisan db:seed --force
php artisan optimize           # caches config, routes, views and events

sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

In production, registration requires strong passwords (12+ characters with mixed
case, numbers and symbols). Seeded accounts are created directly.

## 4. Nginx

`/etc/nginx/sites-available/pixelforge-studio`:

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/pixelforge-studio/public;
    index index.php;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        # Inertia + Vite preload Link headers exceed the 4k default:
        # without these, /login answers 502 "upstream sent too big header".
        fastcgi_buffer_size 32k;
        fastcgi_buffers 16 16k;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/pixelforge-studio /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

## 5. HTTPS

Point the domain's DNS A record at the server first, then:

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d example.com --redirect
```

Certbot renews automatically (`systemctl list-timers | grep certbot`). Pixelforge
doesn't follow redirects, so always give it the final `https://` URL.

## 6. Queue worker (Supervisor)

Submissions to Pixelforge and webhook processing run in queued jobs.
`/etc/supervisor/conf.d/pixelforge-studio-worker.conf`:

```ini
[program:pixelforge-studio-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/pixelforge-studio/artisan queue:work --sleep=1 --tries=3 --max-time=3600
user=www-data
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/www/pixelforge-studio/storage/logs/worker.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status
```

(`SubmitGeneration` manages its own retries by time and attempt count, so the
`--tries` flag doesn't cut its retries short.)

## 7. Scheduler (cron)

The scheduler runs `pixelforge:poll` every minute, the fallback for lost webhooks.

```bash
sudo crontab -u www-data -e
```

```cron
* * * * * cd /var/www/pixelforge-studio && php artisan schedule:run >> /dev/null 2>&1
```

## 8. Pixelforge: production key and webhook

1. In the Pixelforge dashboard create a **new API key for production**. Don't reuse
   the development key: each key has its own webhook URL, signing secret and usage
   report, and the admin report reconciles against the key the app uses.
2. On the Webhooks page, set that key's webhook URL to
   `https://example.com/webhooks/pixelforge`.
3. Copy the key's signing secret (`whsec_...`).
4. Put both in `.env`:
    ```dotenv
    PIXELFORGE_API_KEY=pf_...
    PIXELFORGE_WEBHOOK_SECRET=whsec_...
    ```
5. Apply the change:
    ```bash
    php artisan optimize
    sudo supervisorctl restart all
    ```
6. Press "Send test event" in the dashboard. The delivery log should show a `204`
   response. A `500` means the secret isn't set; a `400` means it doesn't match the key.

## 9. Check it works

- Log in as the demo user, generate an image with `[succeed]` in the prompt and
  watch it move to _Succeeded_ in History.
- Try `[fail]`, `[blocked]`, `[duplicate]` and `[slow]`; compare the delivery
  attempts in the Pixelforge dashboard with what the app shows.
- Log in as the admin and open **Cost report**: every day should say it matches
  Pixelforge.
- Logs: `storage/logs/laravel.log` and `storage/logs/worker.log`.

## Updating

```bash
cd /var/www/pixelforge-studio
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```
