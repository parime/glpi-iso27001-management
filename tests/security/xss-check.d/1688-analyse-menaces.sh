# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1688 : menace STRIDE et revue piegees sur l'application de A (onglet Analyse des menaces).
check "onglet Analyse des menaces d'une application" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CThreatModel$1' "$(id appliance_A)")"
