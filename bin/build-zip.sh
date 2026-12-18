#!/usr/bin/env bash
# Construit le zip installable du plugin dans build/.
# Le zip contient le code, les traductions et vendor-prefixed/ (dépendances
# préfixées). vendor/ (outils de développement) et tout ce que liste
# .distignore en sont exclus.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
slug="markdown-git-publisher"
version="$(sed -n 's/^ \* Version: *//p' "$root/$slug.php")"
out="$root/build"

cd "$root"
composer install --quiet          # régénère vendor-prefixed/ avec Strauss

# Mise à jour sur place (--delete) plutôt que suppression du dossier, pour
# ne pas casser un site wp-env qui le monte.
mkdir -p "$out/$slug"
rm -f "$out/$slug"-*.zip
rsync -a --delete --exclude-from="$root/.distignore" "$root/" "$out/$slug/"

(cd "$out" && zip -qr "$slug-$version.zip" "$slug")
echo "$out/$slug-$version.zip"
