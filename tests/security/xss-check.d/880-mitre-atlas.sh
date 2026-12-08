# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #880 : risque et commentaire de technique MITRE ATLAS pieges (onglet du risque, vue du catalogue).
check "front/riskcatalog.php?view=atlas (catalogue MITRE ATLAS)" "$P/riskcatalog.php?view=atlas"
check "onglet MITRE ATLAS du risque" \
  "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRiskAtlasTechnique$1' "$(xid atlas_risk)")"
