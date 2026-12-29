# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1900 : application, commentaires, arret, source d'un taux et ressource pieges.
check "onglet Disponibilite et capacite d'une application" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CServiceAssurance$1' "$(xid appliance_1900)")"
