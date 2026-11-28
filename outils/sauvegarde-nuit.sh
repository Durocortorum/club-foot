#!/bin/bash
# Sauvegarde automatique de la base, chaque nuit (tâche planifiée dans hPanel : Avancé → Tâches Cron,
# commande « bash /home/u267661776/sauvegarde-nuit.sh », tous les jours à 3 h).
# Fichiers : ~/sauvegardes-nuit/base-AAAAMMJJ.sql.gz, gardés 30 jours (les plus vieux de ce dossier seulement
# sont effacés ; les sauvegardes faites avant les mises à jour, ~/sauvegarde-base-*, ne sont jamais touchées).
# Restaurer un seul club : php bin/console app:club-restaurer (voir RestaurerClubCommand).
cd ~/domains/club.descotesmichel.com/public_html || exit 1
DOSSIER=~/sauvegardes-nuit
mkdir -p "$DOSSIER"
U=$(grep "^DATABASE_URL" .env.local | tail -1 | cut -d= -f2- | tr -d '"')
eval $(/opt/alt/php83/usr/bin/php -r '$u=parse_url($argv[1]); printf("H=%s;PO=%s;US=%s;PW=%s;DB=%s", escapeshellarg($u["host"]), escapeshellarg($u["port"]??3306), escapeshellarg(urldecode($u["user"])), escapeshellarg(urldecode($u["pass"])), escapeshellarg(ltrim($u["path"],"/")));' "$U")
F="$DOSSIER/base-$(date +%Y%m%d).sql.gz"
MYSQL_PWD="$PW" mysqldump -h "$H" -P "$PO" -u "$US" --single-transaction --no-tablespaces "$DB" | gzip > "$F.tmp" && mv "$F.tmp" "$F" \
  && echo "$(date '+%d/%m/%Y %H:%M') sauvegarde $F ($(stat -c %s "$F") octets)" >> "$DOSSIER/journal.txt"
find "$DOSSIER" -name 'base-*.sql.gz' -mtime +30 -delete
