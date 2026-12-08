# shellcheck shell=bash
# Issue #832, lot 2 : bloc du protocole applicatif et des sites de la fiche d'un flux, vue par site
# de la matrice. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader|admin)
    contains "matrice des flux : regroupement par lieu GLPI et filtre de site" 'name="site"' oui \
      "$(body "$P/networkflow.matrix.php?group=site")" ;;
esac
case $ROLE in
  admin)
    contains "fiche d'un flux : bloc protocole applicatif et sites" '_detail[app_protocol]' oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CNetworkFlow' 'GlpiPlugin%5CGrcmanager%5CNetworkFlow%24main' "$(id flow_detail_A)")" ;;
esac
