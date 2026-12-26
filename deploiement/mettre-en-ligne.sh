#!/usr/bin/env bash
# Met une version en ligne sur le serveur, sans coupure, et revient à la précédente si le contrôle échoue.
# Lancé par .github/workflows/deploiement.yml :
#   mettre-en-ligne.sh <racine> <archive.tar.gz> <version> <adresse> [page à ouvrir…]
#
# Rangement sur le serveur :
#   <racine>/partage/.env, <racine>/partage/storage   gardés d'une version à l'autre
#   <racine>/versions/<version>                       une version par dossier, 5 gardées
#   <racine>/actuelle -> versions/<version>           le serveur web sert <racine>/actuelle/public
#
# La base ne revient pas en arrière : une migration doit donc rester compatible avec la version précédente. Une
# sauvegarde est faite juste avant.
set -euo pipefail

racine=$1; archive=$2; version=$3; adresse=$4; shift 4
php=${PHP:-php}
nouvelle="$racine/versions/$version"
actuelle="$racine/actuelle"

[[ $version =~ ^[0-9a-f]{7,40}$ ]] || { echo "Version incorrecte : $version" >&2; exit 2; }
[[ -f "$racine/partage/.env" ]] || { echo "Il manque $racine/partage/.env" >&2; exit 2; }

precedente=""
[[ -L $actuelle ]] && precedente=$(readlink "$actuelle")

pointer() {
    # Remplacement en une seule opération : aucun visiteur ne tombe entre deux versions.
    ln -sfn "$1" "$actuelle.nouveau"
    mv -Tf "$actuelle.nouveau" "$actuelle"
}

relancer() {
    # Les programmes qui tournent en continu gardent l'ancien code tant qu'on ne les relance pas.
    "$php" "$actuelle/artisan" queue:restart || true
    "$php" "$actuelle/artisan" reverb:restart || true
    if [[ -n ${RELANCER_PHP:-} ]]; then $RELANCER_PHP; fi
}

if [[ $nouvelle == "$precedente" ]]; then
    echo "La version $version est déjà en ligne."
else
    rm -rf "$nouvelle"
    mkdir -p "$nouvelle" "$racine/partage/storage"/{app/public,app/private,framework/cache/data,framework/sessions,framework/views,logs}
    tar -xzf "$archive" -C "$nouvelle"
    rm -rf "$nouvelle/storage"
    ln -s "$racine/partage/storage" "$nouvelle/storage"
    ln -s "$racine/partage/.env" "$nouvelle/.env"
    echo "$version" > "$nouvelle/VERSION"

    cd "$nouvelle"
    "$php" artisan storage:link --force
    if [[ -n $precedente ]]; then "$php" artisan sauvegarde:faire; fi
    "$php" artisan migrate --force
    "$php" artisan optimize
    "$php" artisan filament:optimize
    pointer "$nouvelle"
    relancer
fi

pages=()
for page in "$@"; do pages+=("--page=$page"); done

if ! "$php" "$nouvelle/artisan" mise-en-ligne:verifier "$adresse" "${pages[@]}"; then
    if [[ -n $precedente && $precedente != "$nouvelle" ]]; then
        pointer "$precedente"
        relancer
        echo "Contrôle raté : retour à la version $(basename "$precedente")." >&2
    else
        echo "Contrôle raté, et aucune version précédente où revenir." >&2
    fi
    exit 1
fi

# Garde les 5 dernières versions, jamais celle qui est en ligne ni la précédente.
cd "$racine/versions"
ls -1t | tail -n +6 | while read -r ancienne; do
    [[ "$racine/versions/$ancienne" == "$nouvelle" || "$racine/versions/$ancienne" == "$precedente" ]] || rm -rf -- "${ancienne:?}"
done

rm -f "$archive"
echo "Version $version en ligne."
