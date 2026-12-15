#!/usr/bin/env bash
# Deploy one commit of Pixelforge Studio to the VPS as a new release, with an
# atomic switch, and only if the GitHub Actions "tests" workflow passed on it.
#
# Server layout (docs/deploy-vps.md, "This demo"):
#   $DEPLOY_PATH/releases/<UTC stamp>-<sha>/   one directory per deploy
#   $DEPLOY_PATH/shared/.env                     linked into every release
#   $DEPLOY_PATH/shared/storage/                 linked into every release
#   $DEPLOY_PATH/current -> releases/<id>        nginx root, queue worker, cron
#
# Usage: scripts/deploy-vps.sh [commit]        deploy (default: origin/main)
#        scripts/deploy-vps.sh --seed [commit]  same, then db:seed (first deploy)
#        scripts/deploy-vps.sh --env            upload .env.production as shared/.env
#        scripts/deploy-vps.sh --rollback       switch back to the previous release
#        scripts/deploy-vps.sh --list           releases on the server
#
# Needs: gh (any account: the repository is public), ssh to the VPS with
# passwordless sudo, git, tar, composer, php, node + npm. The server has no
# node, so the assets are built here; Wayfinder runs `php artisan` during the
# build, hence the full composer install in the build directory.
set -euo pipefail

HOST=${DEPLOY_HOST:-WoWSkill}
BASE=${DEPLOY_PATH:-/var/www/pixelforge}
URL=${DEPLOY_URL:-https://pixelforge.vittoriobarile.com}
APP_USER=${DEPLOY_USER:-pixelforge}
DB=${DEPLOY_DB:-pixelforge}
KEEP=${KEEP_RELEASES:-3}
LOCK=/run/pixelforge-deploy.lock
WORKFLOW=tests.yml
REQUIRED_JOB=ci

die() { echo "deploy-vps: $*" >&2; exit 1; }
step() { printf '\n==> %s\n' "$*"; }

cd "$(git rev-parse --show-toplevel)"

# Steps that run on the server, as the app user under umask 027 where they
# write files: the caches in bootstrap/cache hold every secret of .env.
remote_lib=$(cat <<'LIB'
set -euo pipefail
base=$1 app_user=$2
# $base is 750 pixelforge:www-data: the ssh user goes in only through sudo.
www() { local dir=$1; shift; sudo -n -u "$app_user" env COMPOSER_HOME="/var/cache/composer-$app_user" sh -c 'umask 027 && cd "$0" && exec "$@"' "$dir" "$@" </dev/null; }
current_id() { local t; t=$(sudo -n readlink "$base/current" || true); echo "${t#releases/}"; }
releases() { sudo -n find "$base/releases" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | LC_ALL=C sort; }
switch_to() {
  sudo -n ln -sfn "releases/$1" "$base/current.next"
  sudo -n mv -T "$base/current.next" "$base/current"
  sudo -n php-fpm8.4 -t >/dev/null 2>&1 || { echo "php-fpm8.4 -t failed: PHP-FPM not reloaded" >&2; exit 1; }
  sudo -n systemctl reload php8.4-fpm
  www "$base/releases/$1" php artisan queue:restart >/dev/null
  sudo -n systemctl restart pixelforge-queue
}
LIB
)

case ${1:-} in
--env)
  [ -f .env.production ] || die ".env.production is missing (gitignored, never committed)"
  grep -q '^APP_KEY=base64:' .env.production || die ".env.production has no APP_KEY"
  step "Uploading .env.production to $HOST:$BASE/shared/.env"
  # Over stdin, never as an argument: it holds the secrets.
  ssh "$HOST" "sudo -n sh -c 'umask 077 && cat > \"\$0\" && chown $APP_USER:$APP_USER \"\$0\"' '$BASE/shared/.env'" < .env.production
  # The cached config of the live release still has the old values.
  ssh "$HOST" bash -s -- "$BASE" "$APP_USER" <<REMOTE
$remote_lib
id=\$(current_id)
if [ -n "\$id" ]; then
  www "\$base/releases/\$id" php artisan optimize >/dev/null
  sudo -n systemctl reload php8.4-fpm
  sudo -n systemctl restart pixelforge-queue
  echo "   release \$id reloaded with the new .env"
else
  echo "   no release yet: the next deploy reads it"
fi
REMOTE
  exit 0 ;;
--list)
  ssh "$HOST" bash -s -- "$BASE" "$APP_USER" <<REMOTE
$remote_lib
cur=\$(current_id)
releases | while read -r d; do [ "\$d" = "\$cur" ] && echo "   * \$d" || echo "     \$d"; done
REMOTE
  exit 0 ;;
--rollback)
  step "Rolling back on $HOST"
  ssh "$HOST" bash -s -- "$BASE" "$APP_USER" <<REMOTE
$remote_lib
cur=\$(current_id)
prev=\$(releases | awk -v c="\$cur" '\$0 < c' | tail -n 1)
[ -n "\$prev" ] || { echo "no release older than \$cur" >&2; exit 1; }
switch_to "\$prev"
echo "   current -> releases/\$prev (migrations are not rolled back)"
REMOTE
  exit 0 ;;
esac

SEED=0
if [ "${1:-}" = --seed ]; then SEED=1; shift; fi

origin_url=$(git remote get-url origin)
REPO=$(printf '%s' "${origin_url%.git}" | sed -E 's#^(https://github\.com/|[^:]+:)##')
git fetch --quiet origin
SHA=$(git rev-parse --verify --quiet "${1:-origin/main}^{commit}") || die "unknown commit: ${1:-origin/main}"
SHORT=$(git rev-parse --short=7 "$SHA")
git branch -r --contains "$SHA" | grep -q 'origin/' || die "$SHORT is not pushed, so the CI never tested it"

# 1. CI gate: a push run of the tests workflow on this commit, job "ci" green.
step "Checking CI for $SHORT ($REPO)"
green=""
for id in $(gh run list -R "$REPO" --workflow "$WORKFLOW" --commit "$SHA" --event push --limit 10 --json databaseId -q '.[].databaseId'); do
  if gh run view -R "$REPO" "$id" --json jobs -q '.jobs[] | "\(.conclusion)|\(.name)"' | grep -qx "success|$REQUIRED_JOB"; then green=$id; break; fi
done
[ -n "$green" ] || die "no green '$WORKFLOW' push run on $SHORT (still running? gh run watch). Refusing to deploy."
echo "   CI green: https://github.com/$REPO/actions/runs/$green"

ssh "$HOST" "sudo -n test -f '$BASE/shared/.env'" || die "$BASE/shared/.env is missing on $HOST: run scripts/deploy-vps.sh --env first"

# 2. Build the release here: the commit's tree plus production assets.
step "Building $SHORT"
BUILD=$(mktemp -d "${TMPDIR:-/tmp}/pixelforge-$SHORT.XXXXXX")
LOCKED=0
cleanup() {
  rm -rf "$BUILD"
  if [ "$LOCKED" = 1 ]; then ssh "$HOST" "sudo -n rmdir '$LOCK'" || true; fi
}
trap cleanup EXIT
git archive "$SHA" | tar -x -C "$BUILD"
(cd "$BUILD" \
  && composer install --no-interaction --no-progress --quiet \
  && cp .env.example .env && php artisan key:generate --quiet \
  && npm ci --no-audit --no-fund --loglevel=error && npm run build >/dev/null)
echo "$SHORT" > "$BUILD/REVISION"
ID="$(date -u +%Y%m%d-%H%M%S)-$SHORT"

# 3. One deploy at a time.
ssh "$HOST" "sudo -n mkdir '$LOCK'" 2>/dev/null \
  || die "another deploy is running ($HOST:$LOCK). If none is: ssh $HOST sudo rmdir $LOCK"
LOCKED=1

step "Backing up the database"
ssh "$HOST" bash -s -- "$DB" "$SHORT" <<'REMOTE'
set -euo pipefail
f=~/backups/pixelforge/pre-$2-$(date -u +%Y%m%d-%H%M%S).sql.gz
sudo -n -u postgres pg_dump "$1" | gzip > "$f"
test -s "$f" && echo "   $f ($(du -h "$f" | cut -f1))"
REMOTE

step "Uploading releases/$ID"
ssh "$HOST" "sudo -n install -d -o $APP_USER -g www-data -m 750 '$BASE/releases/$ID'"
tar -C "$BUILD" -czf - --exclude=./vendor --exclude=./node_modules --exclude=./.env --exclude=./storage --exclude=./public/hot \\
  --exclude='./bootstrap/cache/*.php' . \
  | ssh "$HOST" "sudo -n tar -xzf - -C '$BASE/releases/$ID' --no-same-owner"

# 4. Install, migrate, cache, switch.
step "Installing and switching"
ssh "$HOST" bash -s -- "$BASE" "$APP_USER" "$ID" "$SEED" "$KEEP" <<REMOTE
$remote_lib
id=\$3 seed=\$4 keep=\$5
rel=\$base/releases/\$id
sudo -n ln -s ../../shared/.env "\$rel/.env"
sudo -n ln -s ../../shared/storage "\$rel/storage"
sudo -n ln -sfn ../storage/app/public "\$rel/public/storage"
sudo -n chown -R "\$app_user:www-data" "\$rel"
sudo -n chown -h "\$app_user:www-data" "\$rel/.env" "\$rel/storage" "\$rel/public/storage"
sudo -n install -d -o "\$app_user" -g "\$(id -gn "\$app_user")" -m 700 "/var/cache/composer-\$app_user"
www "\$rel" composer install --no-dev --optimize-autoloader --no-interaction --no-progress 2>&1 | tail -n 1
# Migrations run before the switch: they must not break the live release.
www "\$rel" php artisan migrate --force
if [ "\$seed" = 1 ]; then www "\$rel" php artisan db:seed --force; fi
www "\$rel" php artisan optimize >/dev/null
sudo -n find "\$rel/bootstrap/cache" -type d -exec chmod 750 {} +
sudo -n find "\$rel/bootstrap/cache" -type f -exec chmod 640 {} +
sudo -n chgrp -R "\$(id -gn "\$app_user")" "\$rel/bootstrap/cache"
for d in app/private framework logs; do sudo -n chmod 750 "\$base/shared/storage/\$d"; done
switch_to "\$id"
echo "   current -> releases/\$id"
# Keep the newest \$keep releases (the live one is always the newest here).
releases | sort -r | tail -n +\$((keep + 1)) | while read -r old; do sudo -n rm -rf -- "\$base/releases/\${old:?}"; done
REMOTE

# 5. Smoke check.
step "Checking $URL"
deployed=$(ssh "$HOST" "sudo -n cat '$BASE/current/REVISION'")
[ "$deployed" = "$SHORT" ] || die "REVISION on the server is '$deployed', expected $SHORT"
code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 "$URL/up")
[ "$code" = 200 ] || die "$URL/up answered HTTP $code: check $BASE/shared/storage/logs, roll back with --rollback"
echo "   live at $SHORT, /up 200"
