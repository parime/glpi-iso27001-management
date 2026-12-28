# shellcheck shell=bash
# Issue #1889 : evaluation d'impact d'un systeme d'IA (onglet, front/aisystemimpact.form.php et
# front/aisystemimpact.report.php). Droit et entite de la fiche du registre des systemes d'IA ; ce qui vient de
# l'AIPD demande en plus le droit du registre des traitements : le profil general ne l'a pas.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
AIF="$P/aisystemimpact.form.php"
AIR="$P/aisystemimpact.report.php"
AIT='GlpiPlugin%5CGrcmanager%5CAiSystemImpact$1'
AI_FK=plugin_grcmanager_aisystems_id
case $ROLE in
  none)    AI_TAB=non; AI_DPIA=non; AI_READ=403; AI_A=403; AI_B=403; AI_NONE=403 ;;
  reader)  AI_TAB=oui; AI_DPIA=oui; AI_READ=200; AI_A=403; AI_B=403; AI_NONE=404 ;;
  limited) AI_TAB=oui; AI_DPIA=oui; AI_READ=200; AI_A=302; AI_B=403; AI_NONE=404 ;;
  general) AI_TAB=oui; AI_DPIA=non; AI_READ=200; AI_A=302; AI_B=403; AI_NONE=404 ;;
  *)       AI_TAB=oui; AI_DPIA=oui; AI_READ=200; AI_A=302; AI_B=302; AI_NONE=404 ;;
esac
ai_tab_a=$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$AIT" "$(id aisystem_1889_A)")
contains "impact IA : onglet du systeme de A" "Usage impact securite A" $AI_TAB "$ai_tab_a"
contains "impact IA : AIPD du traitement lie" "Description AIPD 1889 securite A" $AI_DPIA "$ai_tab_a"
contains "impact IA : nom du traitement lie" "Traitement impact IA securite A" $AI_DPIA "$ai_tab_a"
contains "impact IA : onglet du systeme de B" "Usage impact securite B" "$SEE_B" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$AIT" "$(id aisystem_1889_B)")"
expect "front/aisystemimpact.report.php : evaluation de A" $AI_READ \
  "$(code "$AIR?id=$(id aisystem_1889_A)&kind=fria")"
expect "front/aisystemimpact.report.php : evaluation de B" "$DENY" \
  "$(code "$AIR?id=$(id aisystem_1889_B)&kind=fria")"
expect "front/aisystemimpact.report.php : version inconnue" $AI_NONE \
  "$(code "$AIR?id=$(id aisystem_1889_A)&kind=fria&version=999")"
expect "front/aisystemimpact.form.php : enregistrer l'evaluation de A" $AI_A \
  "$(code -g -d "save=1&kind=fria&$AI_FK=$(id aisystem_1889_A)&answers[process]=Usage impact securite A&_glpi_csrf_token=$(csrf)" "$AIF")"
expect "front/aisystemimpact.form.php : enregistrer l'evaluation de B" $AI_B \
  "$(code -g -d "save=1&kind=fria&$AI_FK=$(id aisystem_1889_B)&answers[process]=Usage impact securite B&_glpi_csrf_token=$(csrf)" "$AIF")"
expect "front/aisystemimpact.form.php : approuver l'evaluation de B" $AI_B \
  "$(code -d "approve=1&kind=fria&$AI_FK=$(id aisystem_1889_B)&_glpi_csrf_token=$(csrf)" "$AIF")"
expect "front/aisystemimpact.form.php : sans jeton CSRF" 403 \
  "$(code -d "save=1&kind=fria&$AI_FK=$(id aisystem_1889_A)" "$AIF")"
contains "coherence : systeme d'IA de B sans evaluation d'impact" "Systeme IA impact securite B" "$SEE_B" \
  "$(curl -s -c "$JAR" -b "$JAR" "$P/consistencycheck.export.php?format=csv&rule=aisystem_impact_missing")"
