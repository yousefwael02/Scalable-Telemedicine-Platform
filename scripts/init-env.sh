#!/usr/bin/env bash
# Creates .env from .env.example, replacing every CHANGE_ME with a random secret.
# Refuses to overwrite an existing .env (secrets would no longer match the data
# already stored in ./data).
set -euo pipefail
cd "$(dirname "$0")/.."

if [[ -f .env ]]; then
  echo ".env already exists; delete it first if you really want new secrets." >&2
  exit 1
fi

gen() { openssl rand -hex 24; }

while IFS= read -r line; do
  if [[ "$line" == *=CHANGE_ME ]]; then
    printf '%s=%s\n' "${line%%=*}" "$(gen)"
  else
    printf '%s\n' "$line"
  fi
done < .env.example > .env

mkdir -p data/jitsi/{web,transcripts,prosody/config,prosody/prosody-plugins-custom,jicofo,jvb,storage/web,storage/transcripts,tmp/web-load-test}
echo "Wrote .env with fresh secrets. OpenEMR admin password: grep OPENEMR_ADMIN_PASSWORD .env"
