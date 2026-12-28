# shellcheck shell=bash
# Issue #1906 : canal d'equipe (adresse, entite, evenements), onglet general de la configuration du
# plugin, reserve au droit de modifier la configuration. Fragment charge par access-matrix.sh.
# Aucun reglage n'est enregistre ici : seuls les envois refuses sont tentes.
case $ROLE in
  none|reader)
    expect "front/config.php : canal d'equipe sans droit de modifier" 403 \
      "$(code -d "update_channel_notification=1&channel_email=canal%40example.org&channel_events%5B%5D=risk&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
expect "front/config.php : canal d'equipe sans jeton CSRF" 403 \
  "$(code -d "update_channel_notification=1&channel_email=canal%40example.org" "$P/config.php")"
case $ROLE in
  reader|admin)
    page=$(body "$P/config.php?tab=general")
    contains "configuration, onglet general : bloc du canal d'equipe" 'id="grc-channel-config"' oui "$page"
    contains "configuration : rien n'est envoye par defaut" 'data-channel-state="off"' oui "$page"
    EDIT=oui; [ "$ROLE" = reader ] && EDIT=non
    contains "configuration : adresse du canal montree a qui peut la modifier" 'name="channel_email"' $EDIT "$page"
    contains "configuration : canal d'equipe modifiable" 'name="update_channel_notification"' $EDIT "$page" ;;
esac
