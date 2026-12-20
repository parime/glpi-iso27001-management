# shellcheck shell=bash
# Issue #1635 : plusieurs connexions Proxmox VE / vCenter dans l'onglet Connecteurs de la configuration.
# Ajout, essai et suppression refuses en lecture seule ; jamais sans jeton CSRF ; secret jamais reaffiche.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader)
    contains "configuration, onglet Connecteurs : pas d'ajout de connexion de virtualisation" \
      'name="add_virt_connection"' non "$(body "$P/config.php?tab=connectors")"
    expect "front/config.php : ajout d'une connexion de virtualisation en lecture seule" 403 \
      "$(code -d "add_virt_connection=1&virt_source=proxmox&virt_name=x&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : suppression d'une connexion de virtualisation en lecture seule" 403 \
      "$(code -d "delete_virt_connection=1&virt_connection_id=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  admin)
    connectors=$(body "$P/config.php?tab=connectors")
    contains "configuration, onglet Connecteurs : connexion de virtualisation du jeu de donnees" \
      'Proxmox securite' oui "$connectors"
    contains "configuration, onglet Connecteurs : secret de la connexion jamais reaffiche" \
      'secret-fictif-securite' non "$connectors"
    expect "front/config.php : suppression d'une connexion de virtualisation sans jeton CSRF" 403 \
      "$(code -d "delete_virt_connection=1&virt_connection_id=1" "$P/config.php")"
    # Connexion inexistante : rien n'est fait, retour a la page.
    expect "front/config.php : essai d'une connexion de virtualisation inexistante" 302 \
      "$(code -d "test_virt_connection=1&virt_connection_id=999999&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
