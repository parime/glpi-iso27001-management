# shellcheck shell=bash
# Issue #1898 : analyse d'interet legitime d'un traitement (onglet, front/legitimateinterest.form.php et
# front/legitimateinterest.report.php). Droit du registre des traitements et entite de la fiche ; sans ce
# droit, ni l'analyse ni son existence ne sont visibles.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
LIF="$P/legitimateinterest.form.php"
LIR="$P/legitimateinterest.report.php"
LIT='GlpiPlugin%5CGrcmanager%5CLegitimateInterest$1'
LIA_FK=plugin_grcmanager_processingactivities_id
case $ROLE in
  none|general) LIA_TAB=non; LIA_READ=403; LIA_A=403; LIA_B=403; LIA_NONE=403 ;;
  reader)       LIA_TAB=oui; LIA_READ=200; LIA_A=403; LIA_B=403; LIA_NONE=404 ;;
  limited)      LIA_TAB=oui; LIA_READ=200; LIA_A=302; LIA_B=403; LIA_NONE=404 ;;
  *)            LIA_TAB=oui; LIA_READ=200; LIA_A=302; LIA_B=302; LIA_NONE=404 ;;
esac
contains "onglet interet legitime du traitement de A" "Interet fictif securite A" $LIA_TAB \
  "$(tab GlpiPlugin%5CGrcmanager%5CProcessingActivity "$LIT" "$(id lia_activity_A)")"
contains "onglet interet legitime du traitement de B" "Interet fictif securite B" "$SEE_B" \
  "$(tab GlpiPlugin%5CGrcmanager%5CProcessingActivity "$LIT" "$(id lia_activity_B)")"
expect "front/legitimateinterest.report.php : analyse de A" $LIA_READ "$(code "$LIR?id=$(id lia_activity_A)")"
expect "front/legitimateinterest.report.php : analyse de B" "$DENY" "$(code "$LIR?id=$(id lia_activity_B)")"
expect "front/legitimateinterest.report.php : version inconnue" $LIA_NONE \
  "$(code "$LIR?id=$(id lia_activity_A)&version=999")"
expect "front/legitimateinterest.form.php : enregistrer l'analyse de A" $LIA_A \
  "$(code -g -d "save=1&$LIA_FK=$(id lia_activity_A)&answers[interest]=Interet fictif securite A&_glpi_csrf_token=$(csrf)" "$LIF")"
expect "front/legitimateinterest.form.php : enregistrer l'analyse de B" $LIA_B \
  "$(code -g -d "save=1&$LIA_FK=$(id lia_activity_B)&answers[interest]=Interet fictif securite B&_glpi_csrf_token=$(csrf)" "$LIF")"
expect "front/legitimateinterest.form.php : approuver l'analyse de B" $LIA_B \
  "$(code -d "approve=1&$LIA_FK=$(id lia_activity_B)&_glpi_csrf_token=$(csrf)" "$LIF")"
expect "front/legitimateinterest.form.php : sans jeton CSRF" 403 \
  "$(code -d "save=1&$LIA_FK=$(id lia_activity_A)" "$LIF")"
contains "coherence : interet legitime sans analyse, traitement de B" "Traitement LIA securite B" "$SEE_B" \
  "$(curl -s -c "$JAR" -b "$JAR" "$P/consistencycheck.export.php?format=csv&rule=processing_lia_missing")"
