# shellcheck shell=bash
# Issue #1531 : GRC sans ISO 27001 (ISO 9001 seule). Le super-admin n'active que l'ISO 9001, verifie
# que les pages de la Declaration d'applicabilite et du RGPD sont refusees avec le lien vers le
# reglage, que les modules communs restent ouverts, puis remet le reglage du jeu de donnees.
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  admin)
    only_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "normes actives : ISO 9001 seule" 302 "$(only_standards iso9001)"
    for page in soascoping.php soaapproval.php processingactivity.php; do
      expect "ISO 9001 seule : $page refusee" 403 "$(code "$P/$page")"
    done
    contains "ISO 9001 seule : message de la SoA avec le lien vers le reglage" 'grc-active-standards-config' oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/soascoping.php")"
    for page in risk.php control.php audit.php nonconformity.php "config.php?tab=general"; do
      expect "ISO 9001 seule : $page toujours ouverte" 200 "$(code "$P/$page")"
    done
    expect "normes actives : SMSI et RGPD remis" 302 "$(only_standards iso27001 gdpr)"
    expect "SMSI actif : cadrage de la SoA ouvert" 200 "$(code "$P/soascoping.php")" ;;
esac
