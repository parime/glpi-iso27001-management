# shellcheck shell=bash
# Issue #541 : estimation financiere des risques (activee par setup.d/541-financial-estimate.php).
# Onglet du risque lisible avec le droit du registre des risques (registre sensible), dans les
# entites de la session ; enregistrement avec le droit de modifier le risque, jeton CSRF verifie par
# GLPI. Un profil en lecture seule n'ecrit rien. Fragment charge par tests/security/access-matrix.sh.
see_fe=non; case $ROLE in reader|limited|admin) see_fe=oui ;; esac
contains "onglet Estimation financiere du risque de A" 'value="4321"' $see_fe \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskFinancialEstimate$1' "$(id risk)")"
contains "onglet Estimation financiere du risque de B" 'value="8765"' $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskFinancialEstimate$1' "$(id risk_B)")"
expect "front/riskfinancialestimate.form.php : enregistrement sans jeton CSRF" 403 \
  "$(code -d "save_financial_estimate=1&id=$(id risk)&financial_loss_likely=1" "$P/riskfinancialestimate.form.php")"
case $ROLE in
  none|general)
    expect "front/riskfinancialestimate.form.php : sans le droit des risques" 403 \
      "$(code "$P/riskfinancialestimate.form.php")" ;;
  reader)
    expect "front/riskfinancialestimate.form.php : lecteur, enregistrement refuse" 403 \
      "$(code -d "save_financial_estimate=1&id=$(id risk)&financial_loss_likely=1&_glpi_csrf_token=$(csrf)" "$P/riskfinancialestimate.form.php")"
    contains "lecteur : estimation du risque de A inchangee" 'value="4321"' oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskFinancialEstimate$1' "$(id risk)")" ;;
  limited)
    expect "front/riskfinancialestimate.form.php : risque de B (autre entite)" 403 \
      "$(code -d "save_financial_estimate=1&id=$(id risk_B)&financial_loss_likely=1&_glpi_csrf_token=$(csrf)" "$P/riskfinancialestimate.form.php")" ;;
  admin)
    expect "front/riskfinancialestimate.form.php : sans enregistrement, retour au registre" 302 \
      "$(code "$P/riskfinancialestimate.form.php")" ;;
esac
