# shellcheck shell=bash
# Issue #1531 : normes actives (reglage global, onglet general de la configuration du plugin),
# reserve au droit de modifier la configuration. Fragment charge par tests/security/access-matrix.sh.
# Aucun reglage n'est enregistre ici : seuls les envois refuses sont tentes.
case $ROLE in
  none|reader)
    expect "front/config.php : normes actives sans droit de modifier" 403 \
      "$(code -d "update_active_standards=1&active_standards%5B%5D=iso9001&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
expect "front/config.php : normes actives sans jeton CSRF" 403 \
  "$(code -d "update_active_standards=1&active_standards%5B%5D=iso9001" "$P/config.php")"
case $ROLE in
  reader|admin)
    page=$(body "$P/config.php?tab=general")
    contains "configuration, onglet general : bloc des normes actives" 'id="grc-active-standards-config"' oui "$page"
    contains "configuration : case de la norme ISO 9001" 'value="iso9001"' oui "$page"
    EDIT=oui; [ "$ROLE" = reader ] && EDIT=non
    contains "configuration : normes actives modifiables" 'name="update_active_standards"' $EDIT "$page" ;;
esac
