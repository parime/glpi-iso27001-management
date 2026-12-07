# shellcheck shell=bash
# Issue #933 : resultats Lynis (entite A seulement), liste filtree de la carte du tableau de bord,
# reglages du dossier surveille et import du dossier refuses en lecture seule.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/configcompliance.php
if [ "$ROLE" = reader ]; then
  contains "conformite Lynis : avertissement de A" "Avertissement Lynis securite A" oui \
    "$(body "$P/configcompliance.php?report=$(id configscan_lynis_A)")"
  expect "conformite Lynis : analyse de B" 404 "$(code "$P/configcompliance.php?report=$(id configscan_lynis_B)")"
  high=$(body "$P/configcompliance.php?high=1")
  contains "liste gravite haute : ordinateur de A" "PC securite A" oui "$high"
  contains "liste gravite haute : rien de B" "PC securite B" non "$high"
  expect "front/config.php : dossier surveille en lecture seule" 403 \
    "$(code -d "save_configscan_watch=1&configscan_watch_dir=scans&configscan_watch_enabled=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "front/configcompliance.php : importer le dossier en lecture seule" 403 \
    "$(code -d "run_configscan_watch=1&_glpi_csrf_token=$(csrf)" "$P/configcompliance.php")"
  contains "carte gravite haute : lien vers la liste filtree" "high=1" oui \
    "$(body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_config_high_failures&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice933&args%5Bforce%5D=1")"
fi
if [ "$ROLE" = none ]; then
  contains "carte gravite haute : aucun lien sans droit" "high=1" non \
    "$(body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_config_high_failures&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice933&args%5Bforce%5D=1")"
fi
