# shellcheck shell=bash
# Issue #1813 : referentiel SecNumCloud (ANSSI), active par setup.d/1813-secnumcloud.php. Sa carte est
# lisible avec la page des referentiels ; la perspective (prestataire ou client) se regle avec le droit
# de modifier la configuration, avec un jeton CSRF.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    expect "front/config.php : perspective SecNumCloud sans droit" 403 \
      "$(code -d "update_secnumcloud=1&secnumcloud_perspective=customer&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  reader)
    contains "front/referentiels.php : carte SecNumCloud (lecture)" 'id="grcmanager-secnumcloud-body"' oui \
      "$(body "$P/referentiels.php")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : perspective SecNumCloud (lecture)" 'id="grc-secnumcloud-config"' oui "$page"
    contains "configuration, onglet frameworks : pas d'enregistrement de la perspective en lecture" \
      'name="update_secnumcloud"' non "$page"
    expect "front/config.php : perspective SecNumCloud en lecture" 403 \
      "$(code -d "update_secnumcloud=1&secnumcloud_perspective=customer&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  admin)
    expect "front/config.php : perspective SecNumCloud sans jeton CSRF" 403 \
      "$(code -d "update_secnumcloud=1&secnumcloud_perspective=customer" "$P/config.php")"
    contains "configuration, onglet frameworks : enregistrement de la perspective" 'name="update_secnumcloud"' oui \
      "$(body "$P/config.php?tab=frameworks")" ;;
esac
