# shellcheck shell=bash
# Issue #832 : politique de cryptographie des VPN dans l'onglet Parc de la configuration du plugin,
# bloc VPN de la fiche d'un VPN d'acces a distance. Fragment charge par tests/security/access-matrix.sh
# (memes fonctions et variables).
case $ROLE in
  reader)
    contains "configuration, onglet Parc : politique de cryptographie non modifiable" \
      'name="save_network_crypto_policy"' non "$(body "$P/config.php?tab=assets")"
    expect "front/config.php : politique de cryptographie en lecture seule" 403 \
      "$(code -d "save_network_crypto_policy=1&crypto_policy%5Bmax_lifetime_phase2%5D=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : retour aux valeurs ANSSI en lecture seule" 403 \
      "$(code -d "reset_network_crypto_policy=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  admin)
    contains "configuration, onglet Parc : politique de cryptographie" 'id="grc-network-crypto-policy"' oui \
      "$(body "$P/config.php?tab=assets")"
    # Retour aux valeurs ANSSI (valeurs du jeu de donnees, rien ne change), jamais sans jeton CSRF.
    expect "front/config.php : retour aux valeurs ANSSI" 302 \
      "$(code -d "reset_network_crypto_policy=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : politique de cryptographie sans jeton CSRF" 403 \
      "$(code -d "reset_network_crypto_policy=1" "$P/config.php")"
    contains "fiche du VPN d'acces a distance : bloc VPN" '_vpn[technology]' oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CNetworkFlow' 'GlpiPlugin%5CGrcmanager%5CNetworkFlow%24main' "$(id flow_vpn_A)")" ;;
esac
