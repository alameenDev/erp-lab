#!/usr/bin/env bash
set -euo pipefail
repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php_bin=/opt/alt/php84/usr/bin/php
public_dir="${1:?Pass the full public_html path}"
site_url="${2:?Pass the HTTPS website URL}"
cd "$repo_dir"
# Composer subprocesses must use the same PHP binary as Artisan.
export PATH="$(dirname "$php_bin"):$PATH"
hash -r
"$php_bin" -r 'if (!function_exists("proc_open")) { fwrite(STDERR, "PHP proc_open is disabled.\n"); exit(1); }'
if [[ ! -d "$public_dir" || ! -w "$public_dir" ]]; then
  echo 'Invalid or unwritable public directory.' >&2
  exit 1
fi
if [[ -e "$public_dir/.git" || -d "$public_dir/backend" || -d "$public_dir/frontend" ]]; then
  echo 'WARNING: Source checkout detected in public_html. Disable Hostinger Git auto-deployment; use only this script.' >&2
fi
# Serialize deployments from this checkout.
exec 9>"$repo_dir/.hostinger-deploy.lock"
flock -n 9 || { echo 'Another deployment is running.' >&2; exit 1; }
git fetch origin hostinger-build
build_commit="$(git rev-parse origin/hostinger-build)"
source_commit="$(git show "$build_commit:SOURCE_COMMIT")"
if [[ "$source_commit" != "$(git rev-parse HEAD)" ]]; then
  echo 'The frontend build does not match this checkout. Wait for Build Hostinger frontend to succeed, then retry.'
  exit 1
fi
stage_dir="$(mktemp -d)"
trap 'rm -rf "$stage_dir"' EXIT
git archive "$build_commit" dist | tar -x -C "$stage_dir"
# Reject incomplete builds before touching the live site.
test -s "$stage_dir/dist/index.html"
test -d "$stage_dir/dist/assets"
if ! find "$stage_dir/dist/assets" -type f -name '*.js' -print -quit | grep -q .; then
  echo 'Frontend build has no JavaScript assets.' >&2
  exit 1
fi
# Hostinger can disable PHP symlink(); provision the public storage link with Linux.
storage_target="$repo_dir/backend/storage/app/public"
storage_link="$public_dir/storage"
if [[ ! -d "$storage_target" ]]; then
  echo 'Missing backend public storage directory.' >&2
  exit 1
fi
if [[ ! -e "$storage_link" && ! -L "$storage_link" ]]; then
  ln -s -- "$storage_target" "$storage_link"
fi
if [[ "$(realpath "$storage_link")" != "$(realpath "$storage_target")" ]]; then
  echo 'Public storage points to a different location; refusing to publish.' >&2
  exit 1
fi
# Install the pinned server dependencies before publishing features that use them.
portal_composer_bin="${COMPOSER_BIN:-$(command -v composer || true)}"
if [[ -z "$portal_composer_bin" ]]; then
  echo 'Composer is required. Set COMPOSER_BIN to its full path, then retry.'
  exit 1
fi
"$php_bin" "$portal_composer_bin" install --working-dir=backend --no-dev --prefer-dist --optimize-autoloader --no-interaction
# Apply safe pending migrations before switching the public frontend.
"$php_bin" backend/artisan migrate --force
"$php_bin" backend/artisan migrate:status
"$php_bin" -d display_errors=stderr -d error_reporting=-1 scripts/publish-hostinger.php "$public_dir" "$site_url" "$stage_dir/dist"
cd backend
"$php_bin" artisan config:clear
"$php_bin" artisan portal:push-setup
# Verify every published build file, including dynamically imported chunks.
while IFS= read -r -d '' file; do
  relative="${file#"$stage_dir/dist/"}"
  if ! cmp -s "$file" "$public_dir/$relative"; then
    echo "Deployment verification failed: $relative" >&2
    exit 1
  fi
done < <(find "$stage_dir/dist" -type f -print0)
# Check actual HTTP responses, not just file existence.
site_url="${site_url%/}"
curl -fsS --connect-timeout 10 --max-time 30 "$site_url/" -o "$stage_dir/live-index.html"
cmp -s "$stage_dir/dist/index.html" "$stage_dir/live-index.html" || { echo 'Live HTML differs from this build (check CDN cache or auto-deployment).' >&2; exit 1; }
curl -fsS --connect-timeout 10 --max-time 30 "$site_url/up" -o /dev/null
# Verify each JavaScript entry referenced by the HTML.
mapfile -t entries < <(grep -oE '/assets/[^"[:space:]<>]+\.js' "$stage_dir/dist/index.html" | sort -u)
if (( ${#entries[@]} == 0 )); then
  echo 'No JavaScript entry found in frontend HTML.' >&2
  exit 1
fi
for asset in "${entries[@]}"; do
  mime="$(curl -fsS --connect-timeout 10 --max-time 30 -o /dev/null -w '%{content_type}' "$site_url$asset")"
  case "$mime" in
    application/javascript*|text/javascript*|application/x-javascript*|text/ecmascript*|application/ecmascript*) ;;
    *) echo "Invalid JavaScript MIME type: $asset ($mime)" >&2; exit 1 ;;
  esac
done
echo "Published. Frontend files, live HTML, JavaScript MIME and Laravel health verified."
echo 'For background patient notifications, keep a Hostinger cron running every minute:'
echo "* * * * * $php_bin $repo_dir/backend/artisan schedule:run >/dev/null 2>&1"
