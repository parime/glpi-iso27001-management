# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #832 : fiche d'un VPN d'acces a distance piege (suites TLS saisies librement) et liste des flux.
check "onglet d'un VPN d'acces a distance piege" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CNetworkFlow' 'GlpiPlugin%5CGrcmanager%5CNetworkFlow$main' "$(xid flow_vpn)")"
check "front/networkflow.php (VPN piege)" "$P/networkflow.php"
