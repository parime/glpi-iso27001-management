# shellcheck shell=bash
# Issue #1688 : analyse des menaces (STRIDE) d'une application. Onglet : droit Securite du parc ET
# lecture des applications, application visible (entite) ; ajout, modification et revue : droits de la
# rubrique en plus, verifies apres la visibilite de l'application (404 hors perimetre).
# Page : front/threatmodel.form.php (envois de l onglet, POST seulement).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)    TM_TAB=non; TM_POST_A=403; TM_POST_B=403 ;;
  reader)  TM_TAB=oui; TM_POST_A=403; TM_POST_B=404 ;;
  general) TM_TAB=non; TM_POST_A=404; TM_POST_B=404 ;;
  limited) TM_TAB=oui; TM_POST_A=302; TM_POST_B=404 ;;
  *)       TM_TAB=oui; TM_POST_A=302; TM_POST_B=302 ;;
esac
tm_tab() {
  tab Appliance 'GlpiPlugin%5CGrcmanager%5CThreatModel$1' "$(id "appliance_$1")"
}
tm_add() {
  code -d "add_threat=1&appliances_id=$(id "appliance_$1")&category=spoofing&component=Portail&description=Usurpation&status=open&_glpi_csrf_token=$(csrf)" \
    "$P/threatmodel.form.php"
}
contains "onglet Analyse des menaces : menace de A" "Menace STRIDE securite A" $TM_TAB "$(tm_tab A)"
contains "onglet Analyse des menaces : menace de B" "Menace STRIDE securite B" $SEE_B "$(tm_tab B)"
expect "front/threatmodel.form.php : ajout d'une menace a l'application de A" $TM_POST_A "$(tm_add A)"
expect "analyse des menaces : ajout d'une menace a l'application de B" $TM_POST_B "$(tm_add B)"
expect "analyse des menaces : revue sans jeton CSRF" 403 \
  "$(code -d "record_review=1&appliances_id=$(id appliance_A)" "$P/threatmodel.form.php")"
