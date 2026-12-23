#!/bin/bash
# Deploy the last COMMIT of this project to the live server over SSH (rsync).
#
#   scripts/deploy.sh --dry-run    show what would change, change nothing
#   scripts/deploy.sh              deploy (asks you to confirm first)
#
# Settings live in scripts/deploy.env (copy scripts/deploy.env.example). That file stays on
# this machine and is never committed.
#
# Only committed files are ever sent. The script exports the last commit with `git archive`, so
# uncommitted edits, your local manage/config.php and the manage/uploads photos cannot go live
# by accident. Setup files (install.sql, migrations, docs, the demo walkthrough) and the design
# mockup in assets/ are left out.
# Nothing is deleted on the server: the live config.php and photos are never touched, and a file
# you remove from the project has to be removed on the server by hand.
set -euo pipefail

cd "$(dirname "$0")/.."
ENV_FILE="${DEPLOY_ENV_FILE:-scripts/deploy.env}"   # DEPLOY_ENV_FILE lets tests use another file
LAST_FILE="scripts/.last_deployed"

[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE. Copy scripts/deploy.env.example to scripts/deploy.env and fill it in."; exit 1; }
# shellcheck disable=SC1090
source "$ENV_FILE"

DRY=""
case "${1:-}" in
    --dry-run) DRY="--dry-run" ;;
    "") ;;
    *) echo "Unknown option '$1'. Use --dry-run or no option."; exit 1 ;;
esac

# ---- safety checks
if [ -z "${DEPLOY_TARGET_OVERRIDE:-}" ]; then   # (the override exists only for testing this script on this machine)
    for v in DEPLOY_USER DEPLOY_HOST DEPLOY_PORT DEPLOY_KEY DEPLOY_PATH; do
        [ -n "${!v:-}" ] || { echo "$v is not set in $ENV_FILE."; exit 1; }
    done
    case "$DEPLOY_PATH" in
        /|/home|/home/|"~"|"~/") echo "DEPLOY_PATH ($DEPLOY_PATH) looks too broad. It should be the site's own folder, such as /home/USER/public_html."; exit 1 ;;
    esac
    [ -f "$DEPLOY_KEY" ] || { echo "SSH key not found: $DEPLOY_KEY"; exit 1; }
fi

branch=$(git rev-parse --abbrev-ref HEAD)
[ "$branch" = "main" ] || { echo "You are on '$branch'. Deploy from the main branch."; exit 1; }
if [ -n "$(git status --porcelain)" ]; then
    echo "You have uncommitted changes. Commit them first; only committed code is deployed:"
    git status --short
    exit 1
fi
if git rev-parse -q --verify origin/main >/dev/null && [ "$(git rev-list --count origin/main..HEAD)" != "0" ]; then
    echo "Note: your latest commit(s) are not pushed to GitHub yet. Run 'git push' too, so GitHub matches the live site."
fi

COMMIT=$(git rev-parse --short HEAD)
SUBJECT=$(git log -1 --format=%s)

# ---- export exactly what was committed
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
git archive HEAD | tar -x -C "$TMP"

# Files that must never be on the live site
rm -rf "$TMP/scripts" "$TMP/docs" "$TMP/assets" "$TMP/README.md" "$TMP/.gitignore" \
       "$TMP/manage/install.sql" "$TMP/manage/migrations" "$TMP/manage/walkthrough.php" "$TMP/manage/config.example.php"

# ---- where to
if [ -n "${DEPLOY_TARGET_OVERRIDE:-}" ]; then
    TARGET="${DEPLOY_TARGET_OVERRIDE%/}/"
    DESC="$TARGET (local test folder)"
    RSYNC_RSH=()
else
    TARGET="${DEPLOY_USER}@${DEPLOY_HOST}:${DEPLOY_PATH%/}/"
    DESC="$TARGET (port $DEPLOY_PORT)"
    RSYNC_RSH=(-e "ssh -i $DEPLOY_KEY -p $DEPLOY_PORT -o IdentitiesOnly=yes")
fi

echo "Commit : $COMMIT  $SUBJECT"
echo "Target : $DESC"
[ -n "$DRY" ] && echo "Mode   : DRY RUN (nothing will be changed)"
echo

if [ -z "$DRY" ] && [ -z "${DEPLOY_YES:-}" ]; then
    read -r -p "Deploy this to the live site? [y/N] " answer
    [ "$answer" = "y" ] || [ "$answer" = "Y" ] || { echo "Cancelled."; exit 0; }
fi

# Permissions: the exported copy is set to 644 (files) and 755 (folders) here, and rsync is NOT asked
# to preserve or change permissions on the server. New files and folders arrive 644/755, while
# folders that already exist (including public_html itself, which cPanel keeps at 750) are left
# exactly as they are.
find "$TMP" -type d -exec chmod 755 {} +
find "$TMP" -type f -exec chmod 644 {} +

# No --delete: the live config.php and photos can never be removed by a deploy.
# --checksum: compare file contents, so a re-deploy of unchanged files copies nothing.
# --omit-dir-times: do not touch the modified time of folders that already exist.
rsync -rltz --omit-dir-times --checksum --itemize-changes \
      --exclude 'manage/config.php' --exclude 'manage/uploads' \
      ${RSYNC_RSH[@]+"${RSYNC_RSH[@]}"} $DRY "$TMP"/ "$TARGET"

echo
if [ -n "$DRY" ]; then
    echo "Dry run finished. Nothing was changed."
    exit 0
fi

echo "Deployed $COMMIT."

# ---- remind about database changes (a deploy never touches the database)
LAST=""
[ -f "$LAST_FILE" ] && LAST=$(cat "$LAST_FILE")
if [ -n "$LAST" ] && git cat-file -e "$LAST^{commit}" 2>/dev/null; then
    NEW=$(git diff --name-only --diff-filter=A "$LAST" HEAD -- manage/migrations || true)
    if [ -n "$NEW" ]; then
        echo
        echo "DATABASE: run these new migration files on the live database, in order:"
        echo "$NEW" | sed 's/^/  /'
    else
        echo "No new database migrations since the last deploy."
    fi
else
    echo
    echo "DATABASE: this is the first deploy from here. Make sure every file in manage/migrations has"
    echo "been run on the live database if it was created from an older install.sql."
fi
[ -z "${DEPLOY_TARGET_OVERRIDE:-}" ] && echo "$COMMIT" > "$LAST_FILE" || true
