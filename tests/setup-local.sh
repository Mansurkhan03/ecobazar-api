#!/bin/sh
# Exercise the same tracked defaults as a fresh Actions checkout.
set -eu
cd "$(dirname "$0")/.."
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/bin"
cp bin/setup-local "$tmp/bin/"
cp .env.example "$tmp/"
cd "$tmp"

(umask 077; bin/setup-local)
cmp -s .env.example .env
test "$(stat -c %a .env)" = 644
test "$(stat -c %a .env.compose)" = 600
for name in DATABASE_PASSWORD APP_SECRET JWT_PASSPHRASE; do
    grep -Eq "^${name}=[a-f0-9]{64}$" .env.compose
done
cp .env.compose original-secrets

# A rerun must never overwrite or widen a developer's private configuration.
printf '%s\n' 'APP_ENV=test' > .env
chmod 0600 .env
(umask 022; bin/setup-local)
test "$(cat .env)" = APP_ENV=test
test "$(stat -c %a .env)" = 600
test "$(stat -c %a .env.compose)" = 600
cmp -s original-secrets .env.compose
echo 'Verified fresh defaults, private credentials and preserved local overrides.'
