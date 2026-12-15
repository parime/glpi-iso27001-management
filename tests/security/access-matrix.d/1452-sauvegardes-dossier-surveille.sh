# shellcheck shell=bash
# Issue #1452 : reglages du dossier surveille des exports de sauvegarde et import du dossier
# refuses en lecture seule.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ]; then
  expect "front/config.php : dossier surveille des sauvegardes en lecture seule" 403 \
    "$(code -d "save_backup_watch=1&backup_watch_dir=backups&backup_watch_enabled=1&backup_watch_entities_id=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "front/backupcoverage.php : importer le dossier en lecture seule" 403 \
    "$(code -d "run_backup_watch=1&_glpi_csrf_token=$(csrf)" "$P/backupcoverage.php")"
fi
