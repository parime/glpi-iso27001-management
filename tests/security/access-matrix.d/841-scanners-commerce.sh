# shellcheck shell=bash
# Issue #841 : import des rapports Nessus et InsightVM refuse en lecture seule ; fichier d'exemple
# choisi dans une liste fixe (aucun chemin repris de la requete).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ]; then
  expect "front/scannerimport.php : importer un .nessus en lecture seule" 403 \
    "$(code -F import_scanner=1 -F "scanner_file=@$EVIDENCE_PDF;filename=rapport.nessus" -F "_glpi_csrf_token=$(csrf)" "$P/scannerimport.php")"
  expect "front/scannerimport.php : importer un CSV en lecture seule" 403 \
    "$(code -F import_scanner=1 -F "scanner_file=@$EVIDENCE_PDF;filename=rapport.csv" -F "_glpi_csrf_token=$(csrf)" "$P/scannerimport.php")"
  contains "scanners : exemple par chemin refuse" "root:" non "$(body "$P/scannerimport.php?example=../../../../etc/passwd")"
fi
