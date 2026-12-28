# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1904 : calcul piege du risque piege (page des methodes de cotation et resume sur la fiche).
check "front/riskscoringmethod.form.php (methodes de cotation)" \
  "$P/riskscoringmethod.form.php?risks_id=$(id risk)&method=dread"
check "front/riskscoringmethod.form.php (CVE piegee dans l'adresse)" \
  "$P/riskscoringmethod.form.php?risks_id=$(id risk)&method=cvss&cve=%22%3E%3Cimg%20src%3Dx%20onerror%3Dalert(1)%3E"
check "fiche du risque : dernier calcul" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRisk$main' "$(id risk)")"
