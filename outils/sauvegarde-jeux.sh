#!/usr/bin/env bash
# sauvegarde-jeux — sauvegarde le CATALOGUE seul (game, mechanic_mapping, theme_mapping, reference_game) de la base de
# développement : l'enrichissement BGG complet, les mécaniques et les thèmes, sans les comptes ni les
# données des membres. Le fichier est écrit hors du dépôt, puis relu dans une base jetable dont les
# effectifs sont comparés.
#
#   Usage : outils/sauvegarde-jeux.sh [dossier]    (défaut : ~/Sauvegardes/<projet>/catalogue)
#
# Restauration dans une base déjà migrée (les tables doivent exister) :
#   docker compose exec -T database sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --data-only --disable-triggers --no-owner' < fichier.dump
# Vider d'abord les tables (TRUNCATE game, mechanic_mapping, theme_mapping CASCADE (reference_game suit game) : CASCADE efface
# aussi les tables qui référencent game). Puis recaler les séquences (setval) si l'on ajoute des jeux.
set -uo pipefail
# Un dump contient les comptes et les hachages de mot de passe : fichiers et dossier lisibles par moi seul.
umask 077

cd "$(dirname "$0")/.." || exit 1
projet=$(basename "$PWD")
dossier=${1:-$HOME/Sauvegardes/$projet/catalogue}
base_jetable=restauration_catalogue
tables=(game mechanic_mapping theme_mapping reference_game)

dc() { docker compose exec -T database sh -c "$1"; }

dc 'command -v pg_dump > /dev/null' 2> /dev/null \
	|| { echo "sauvegarde-jeux : pas de PostgreSQL derrière le service « database » (stack lancé ?)." >&2; exit 2; }

mkdir -p "$dossier" || exit 1
chmod 700 "$dossier" || exit 1
fichier="$dossier/$projet-catalogue-$(date +%Y%m%d-%H%M%S).dump"
options=""
for t in "${tables[@]}"; do options="$options -t public.$t"; done

echo "── Sauvegarde du catalogue : $fichier"
dc "pg_dump -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\" -Fc $options" > "$fichier" \
	|| { echo "ÉCHEC pg_dump" >&2; rm -f "$fichier"; exit 1; }
[ -s "$fichier" ] || { echo "ÉCHEC : sauvegarde vide" >&2; rm -f "$fichier"; exit 1; }
echo "   $(du -h "$fichier" | cut -f1)"

echo "── Restauration d'essai dans une base jetable"
dc "psql -U \"\$POSTGRES_USER\" -d postgres -qc 'SET client_min_messages = warning' -c 'DROP DATABASE IF EXISTS $base_jetable WITH (FORCE)' -c 'CREATE DATABASE $base_jetable'" > /dev/null || exit 1
dc "pg_restore -U \"\$POSTGRES_USER\" -d $base_jetable --no-owner" < "$fichier" > /dev/null 2>&1 \
	|| echo "   (avertissements pg_restore ignorés : on juge sur les effectifs)"

compter=""
for t in "${tables[@]}"; do compter="$compter SELECT '$t=' || count(*) FROM $t UNION ALL"; done
compter="${compter% UNION ALL} ORDER BY 1"
origine=$(dc "psql -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\" -tAc \"$compter\"")
copie=$(dc "psql -U \"\$POSTGRES_USER\" -d $base_jetable -tAc \"$compter\"")
dc "psql -U \"\$POSTGRES_USER\" -d postgres -qc 'DROP DATABASE IF EXISTS $base_jetable WITH (FORCE)'" > /dev/null

printf '%s\n' "$copie" | sed 's/^/   /'
if [ -n "$origine" ] && [ "$origine" = "$copie" ]; then
	echo "── Sauvegarde relue avec succès."
	exit 0
fi
echo "── Les effectifs diffèrent : la sauvegarde n'est pas fiable." >&2
diff <(printf '%s\n' "$origine") <(printf '%s\n' "$copie") | sed 's/^/   /' >&2
exit 1
