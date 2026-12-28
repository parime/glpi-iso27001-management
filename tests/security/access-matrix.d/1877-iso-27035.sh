# shellcheck shell=bash
# Issue #1877 : registre ISO/IEC 27035, onglet de Incidents de securite. Un point appartient au registre
# de son entite ; les indicateurs demandent le droit de lire tous les incidents.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/iso27035requirement.php front/iso27035requirement.export.php?format=csv \
  front/iso27035requirement.export.php?format=pdf "front/iso27035requirement.form.php?id=$(id iso27035_A)"
iso27035_update() { # $1 : fiche
  code -d "update=1&id=$1&comment=securite&_glpi_csrf_token=$(csrf)" "$P/iso27035requirement.form.php"
}
case $ROLE in
  none)
    expect "point 27035 de A, sans droit" 403 "$(iso27035_update "$(id iso27035_A)")"
    expect "entites 27035 sans droit" 403 \
      "$(code -d "update_iso27035_entities=1&iso27035_followed[$(id iso27035_entity_A)]=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  reader)
    expect "point 27035 de A en lecture seule" 403 "$(iso27035_update "$(id iso27035_A)")"
    expect "entites 27035 en lecture seule" 403 \
      "$(code -d "update_iso27035_entities=1&iso27035_followed[$(id iso27035_entity_A)]=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  limited|admin)
    expect "point 27035 de B" "$DENY" "$(code "$P/iso27035requirement.form.php?id=$(id iso27035_B)")"
    expect "modifier un point 27035 de A" 302 "$(iso27035_update "$(id iso27035_A)")"
    expect "modifier un point 27035 de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(iso27035_update "$(id iso27035_B)")"
    contains "export 27035 : registre de B" "registre-27035-B" "$SEE_B" \
      "$(body "$P/iso27035requirement.export.php?format=csv&entities_id=$(id iso27035_entity_B)")"
    contains "Incidents de securite : onglet ISO/IEC 27035" 'iso27035requirement.php' oui \
      "$(body "$P/securityincident.php")"
    ;;
esac
