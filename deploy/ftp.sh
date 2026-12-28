#!/usr/bin/env bash
# Sends the built site to ordinary web hosting over FTP with TLS, then lets the site finish the update.
# Only changed files are sent. .env, uploads, backups and logs on the server are never touched.
# Needs FTP_HOST, FTP_USER, FTP_PASSWORD and SITE_URL. FTP_DIR is the project folder as the FTP account sees it.
set -euo pipefail
cd "$(dirname "$0")/.."
FTP_DIR="${FTP_DIR:-.}"
export LFTP_PASSWORD="$FTP_PASSWORD"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

ftp() {
    {
        echo "set cmd:fail-exit yes; set net:max-retries 4; set net:timeout 30; set net:reconnect-interval-base 3"
        echo "set ftp:ssl-force yes; set ftp:ssl-protect-data yes; set ssl:verify-certificate yes; set ssl:ca-file ${FTP_CA_FILE:-/etc/ssl/certs/ca-certificates.crt}"
        echo "open --env-password -u \"$FTP_USER\" \"ftp://$FTP_HOST\""
        echo "cd \"$FTP_DIR\""
        cat
    } > "$work/commands"
    lftp -f "$work/commands"
}

echo "Looking at the server"
if ! ftp <<< "cls -1 artisan public/index.php .env" > "$work/seen" 2> "$work/error"; then
    # The reason lands in a public log, so the account name is left out of it.
    reason=$(tr '\n' ' ' < "$work/error" | sed "s/$(printf '%s' "$FTP_USER" | sed 's/[][\/.*^$]/\\&/g')/USER/g")
    echo "::error::Could not open the site over FTP: $reason"
    exit 1
fi

folders=(app bootstrap config database public resources routes vendor)
files=(artisan composer.json composer.lock .htaccess)
find "${folders[@]}" "${files[@]}" -type f \
    ! -path 'bootstrap/cache/*' ! -path 'public/storage/*' ! -path 'public/hot' ! -name '.user.ini' -print0 \
    | sort -z | xargs -0 sha256sum > "$work/new"

: > "$work/old"
ftp <<< "get storage/app/deploy-manifest.txt -o $work/found" > /dev/null 2>&1 && mv "$work/found" "$work/old" || echo "First update from here, so every file is sent"

mkdir "$work/send"
comm -23 <(sort "$work/new") <(sort "$work/old") | cut -c67- > "$work/changed"
comm -13 <(cut -c67- "$work/new" | sort) <(cut -c67- "$work/old" | sort) > "$work/removed"
tar -cf - -T "$work/changed" | tar -xf - -C "$work/send"
echo "$(wc -l < "$work/changed") files to send, $(wc -l < "$work/removed") to remove"

token=$(openssl rand -hex 32)
printf '%s' "$token" | sha256sum | cut -c1-64 > "$work/deploy-key"
{
    echo "set cmd:fail-exit no"
    # Saved copies of the old settings and routes would hide the new code.
    for name in config routes-v7 events packages services; do echo "rm -f bootstrap/cache/$name.php"; done
    echo "set cmd:fail-exit yes"
    echo "mirror --reverse --parallel=6 --no-perms --no-symlinks \"$work/send\" ."
    echo "set cmd:fail-exit no"
    while IFS= read -r name; do echo "rm -f \"$name\""; done < "$work/removed"
    echo "set cmd:fail-exit yes"
    echo "put -O storage/app \"$work/deploy-key\""
} | ftp

echo "Finishing on the server"
code=$(curl -sS -m 300 -o "$work/answer" -w '%{http_code}' -X POST -d "key=$token" "$SITE_URL/hooks/deploy")
[ "$code" = 200 ] || { echo "::error::The site answered $code while finishing the update"; exit 1; }
cp "$work/new" "$work/deploy-manifest.txt"
ftp <<< "put -O storage/app \"$work/deploy-manifest.txt\""

for path in / /login /properties; do
    code=$(curl -sS -m 60 -o /dev/null -w '%{http_code}' "$SITE_URL$path")
    echo "$code $path"
    [ "$code" = 200 ] || { echo "::error::$path answered $code after the update"; exit 1; }
done
echo "Live: $SITE_URL"
