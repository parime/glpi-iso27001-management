# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1181 : famille, sous-categorie et declaration d'appetence piegees (page d'appetence en arbre,
# taxonomie de la configuration), risque range dans la sous-categorie (fiche, registre).
check "appetence et tolerance (taxonomie en arbre)" "$P/riskappetite.php"
check "configuration, onglet risks (taxonomie des risques)" "$P/config.php?tab=risks"
check "fiche du risque (sous-categorie, appetence applicable)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRisk$main' "$(xid taxonomy_risk)")"
check "registre des risques (colonnes sous-categorie et position)" \
  "$P/risk.php?criteria%5B0%5D%5Bfield%5D=1&criteria%5B0%5D%5Bsearchtype%5D=contains&criteria%5B0%5D%5Bvalue%5D=&forcedisplay%5B0%5D=21&forcedisplay%5B1%5D=22&forcedisplay%5B2%5D=23&forcedisplay%5B3%5D=24"
