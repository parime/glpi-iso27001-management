# shellcheck shell=bash
# Issue #1794 : nombre maximal de machines liees a un ticket de vulnerabilite du parc, regle dans le
# bloc « Vulnerabilites du parc » de l'onglet Parc de la configuration : reglage reserve au droit de
# modifier la configuration du plugin (refuse sans droit et en lecture seule, refuse sans jeton CSRF).
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  none|reader)
    expect "front/config.php : regler le nombre maximal de machines liees a un ticket" 403 \
      "$(code -d "update_nvd_config=1&park_ticket_max_items=500&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  admin)
    assets=$(body "$P/config.php?tab=assets")
    contains "onglet Parc : champ du nombre maximal de machines liees a un ticket" 'name="park_ticket_max_items"' oui "$assets"
    contains "onglet Parc : borne haute de 500 machines liees" 'max="500"' oui "$assets"
    expect "front/config.php : nombre maximal de machines liees sans jeton CSRF" 403 \
      "$(code -d "update_nvd_config=1&park_ticket_max_items=500" "$P/config.php")"
    ;;
esac
