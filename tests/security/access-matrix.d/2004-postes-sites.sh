# shellcheck shell=bash
# Issue #2004 : export CSV des ecarts de chiffrement (front/diskencryption.export.php) et rapport de site
# archive comme preuve (front/physicalsecurityassessment.form.php, archive_report).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).

ENC_CSV="$P/diskencryption.export.php"
SITE_FORM="$P/physicalsecurityassessment.form.php"
archive_site() { # evaluation
  code -d "plugin_grcmanager_physicalsecurityassessments_id=$1&archive_report=1&_glpi_csrf_token=$(csrf)" "$SITE_FORM"
}

readable front/diskencryption.export.php

case $ROLE in
  none)
    expect "archivage du rapport de site sans droit" 403 "$(archive_site "$(id physical_A)")"
    ;;
  reader)
    contains "export des ecarts de chiffrement : poste de A" "PC securite A" oui "$(body "$ENC_CSV")"
    contains "export des ecarts de chiffrement : aucun poste de B" "PC securite B" non "$(body "$ENC_CSV")"
    expect "archivage du rapport de site en lecture seule" 403 "$(archive_site "$(id physical_A)")"
    ;;
  limited|general)
    expect "archivage du rapport de site sans droit de creer un document" 403 "$(archive_site "$(id physical_A)")"
    ;;
  admin)
    contains "export des ecarts de chiffrement : poste de B" "PC securite B" oui "$(body "$ENC_CSV")"
    expect "archivage du rapport de site, super-admin" 302 "$(archive_site "$(id physical_A)")"
    expect "archivage du rapport de site sans jeton CSRF" 403 \
      "$(code -d "plugin_grcmanager_physicalsecurityassessments_id=$(id physical_A)&archive_report=1" "$SITE_FORM")"
    ;;
esac
