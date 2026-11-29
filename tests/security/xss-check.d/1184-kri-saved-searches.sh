# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1184 : KRI alimente par une recherche enregistree au nom piege, et rapport au comite des risques.
check "fiche d'un KRI de recherche enregistree" "$P/riskindicator.form.php?id=$(xid kri_search)"
check "rapport au comite des risques" "$P/riskcommitteereport.php"
check "onglet principal d'un KRI de recherche enregistree (liste des recherches)" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRiskIndicator' 'GlpiPlugin%5CGrcmanager%5CRiskIndicator$main' "$(xid kri_search)")"
