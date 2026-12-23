# shellcheck shell=bash
# Issue #1618 : copies hors ligne des sauvegardes de l'entite A seulement, y compris avec le filtre
# des actifs sans copie hors ligne recente.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable "front/backupcoverage.php?offline=missing"
if [ "$ROLE" = reader ]; then
  contains "copies hors ligne : copie de A" "Copie hors ligne securite A" oui "$(body "$P/backupcoverage.php")"
  contains "copies hors ligne : copie de B absente" "Copie hors ligne securite B" non "$(body "$P/backupcoverage.php")"
  contains "copies hors ligne : copie de B absente du filtre" "Copie hors ligne securite B" non \
    "$(body "$P/backupcoverage.php?offline=missing")"
  expect "front/config.php : anciennete des copies hors ligne en lecture seule" 403 \
    "$(code -d "save_backup_settings=1&backup_offline_days=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
