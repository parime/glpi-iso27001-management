# shellcheck shell=bash
# Issue #1701 : rapport PDF de l'analyse des menaces et creation d'un risque depuis une menace.
# Page : front/threatmodel.pdf.php (GET) : droit Securite du parc, puis application visible (404 hors
# perimetre). Creation du risque : front/threatmodel.form.php (POST create_risk), memes controles,
# puis droit de creer un risque dans l'entite (refus = retour a l'onglet avec un message).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)    TMR_PDF_A=403; TMR_PDF_B=403; TMR_RISK_B=403 ;;
  reader)  TMR_PDF_A=200; TMR_PDF_B=404; TMR_RISK_B=404 ;;
  general) TMR_PDF_A=404; TMR_PDF_B=404; TMR_RISK_B=404 ;;
  limited) TMR_PDF_A=200; TMR_PDF_B=404; TMR_RISK_B=404 ;;
  *)       TMR_PDF_A=200; TMR_PDF_B=200; TMR_RISK_B=302 ;;
esac
expect "front/threatmodel.pdf.php : rapport PDF de l'analyse de l'application de A" $TMR_PDF_A \
  "$(code "$P/threatmodel.pdf.php?appliances_id=$(id appliance_A)")"
expect "analyse des menaces : rapport PDF de l'application de B" $TMR_PDF_B \
  "$(code "$P/threatmodel.pdf.php?appliances_id=$(id appliance_B)")"
expect "analyse des menaces : risque depuis une menace de l'application de B" $TMR_RISK_B \
  "$(code -d "create_risk=1&appliances_id=$(id appliance_B)&threats_id=0&_glpi_csrf_token=$(csrf)" \
    "$P/threatmodel.form.php")"
expect "analyse des menaces : risque depuis une menace sans jeton CSRF" 403 \
  "$(code -d "create_risk=1&appliances_id=$(id appliance_A)&threats_id=0" "$P/threatmodel.form.php")"
