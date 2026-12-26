#!/usr/bin/env bash
# Essaie mettre-en-ligne.sh dans un dossier temporaire, avec un faux « php » : mise en ligne, puis retour arrière.
set -euo pipefail

ici=$(cd "$(dirname "$0")" && pwd)
racine=$(mktemp -d); trap 'rm -rf "$racine"' EXIT
mkdir -p "$racine/partage" "$racine/code/storage"
echo "APP_ENV=essai" > "$racine/partage/.env"
echo "<?php" > "$racine/code/artisan"

# Faux php : note chaque commande ; le contrôle échoue quand le fichier « casse » existe.
cat > "$racine/php" <<'F'
#!/usr/bin/env bash
echo "$*" >> "$JOURNAL"
[[ "$*" == *mise-en-ligne:verifier* && -f $CASSE ]] && exit 1
exit 0
F
chmod +x "$racine/php"
export PHP="$racine/php" JOURNAL="$racine/journal" CASSE="$racine/casse"

publier() { tar -czf "$racine/$1.tar.gz" -C "$racine/code" .; "$ici/mettre-en-ligne.sh" "$racine" "$racine/$1.tar.gz" "$1" https://essai.test /tournois/essai; }
exiger() { [[ $1 == "$2" ]] || { echo "ÉCHEC : $3 ($1 au lieu de $2)" >&2; exit 1; }; }

publier aaaaaaa
exiger "$(basename "$(readlink "$racine/actuelle")")" aaaaaaa "première version en ligne"
exiger "$(cat "$racine/actuelle/VERSION")" aaaaaaa "version écrite"
exiger "$(readlink "$racine/actuelle/.env")" "$racine/partage/.env" "réglages partagés"

publier bbbbbbb
exiger "$(basename "$(readlink "$racine/actuelle")")" bbbbbbb "deuxième version en ligne"
exiger "$(grep -c sauvegarde:faire "$JOURNAL")" 1 "sauvegarde avant la mise à jour"

touch "$CASSE"
if publier ccccccc 2>/dev/null; then echo "ÉCHEC : une version ratée est acceptée" >&2; exit 1; fi
exiger "$(basename "$(readlink "$racine/actuelle")")" bbbbbbb "retour à la version précédente"
rm "$CASSE"

for version in 1111111 2222222 3333333 4444444 5555555 6666666; do publier $version >/dev/null; sleep 0.05; done
exiger "$(ls "$racine/versions" | wc -l | tr -d ' ')" 5 "cinq versions gardées"
exiger "$(basename "$(readlink "$racine/actuelle")")" 6666666 "dernière version en ligne"
echo "Mise en ligne et retour arrière : bons."
