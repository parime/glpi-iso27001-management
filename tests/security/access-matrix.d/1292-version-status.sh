# shellcheck shell=bash
# Issues #1350 et #1351 : statut des versions installees (versions des editeurs, delai de
# deploiement), regle dans l'onglet Parc de la configuration : reglage reserve au droit de modifier
# la configuration du plugin (refuse sans droit et en lecture seule). La carte du statut des
# versions s'affiche dans la page des vulnerabilites du parc, sans rien ecrire.
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  none|reader)
    expect "front/config.php : regler le statut des versions installees" 403 \
      "$(code -d "update_park_version_status=1&park_vendor_versions=1&park_update_delay_days=3&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  admin)
    assets=$(body "$P/config.php?tab=assets")
    contains "onglet Parc : bloc du statut des versions installees" "grc-park-version-status" oui "$assets"
    expect "front/config.php : statut des versions sans jeton CSRF" 403 \
      "$(code -d "update_park_version_status=1&park_update_delay_days=3" "$P/config.php")"
    ;;
esac
