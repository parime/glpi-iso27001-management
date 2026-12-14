# shellcheck shell=bash
# Issue #1586 : l'exposition a Internet deduite de la matrice des flux est reservee a son droit. Un flux
# de publication vers Internet vise « PC garantie securite A », sans exposition saisie
# (setup.d/1586-exposition-internet.php). Marqueurs independants de la langue (icones).
# - iso-general (droit commun, sans le droit des registres sensibles) : indicateur reserve, pas de badge
#   « joignable depuis Internet » ;
# - lecteur (droit des registres sensibles) : badge « joignable depuis Internet ».
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
exposure_tab() {
  tab Computer 'GlpiPlugin%5CGrcmanager%5CAssetClassification$1' "$(id computer_flow_A)"
}
case $ROLE in
  general)
    exposure_general=$(exposure_tab)
    contains "classification sans le droit des flux : exposition deduite cachee" "ti-world-up me-1" non \
      "$exposure_general"
    contains "classification sans le droit des flux : indicateur reserve" "ti-lock me-1" oui "$exposure_general"
    ;;
  reader)
    contains "classification avec le droit des flux : exposition deduite" "ti-world-up me-1" oui "$(exposure_tab)"
    ;;
esac
