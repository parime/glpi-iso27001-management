# shellcheck shell=bash
# Issue #885 : validation des modifications de cotation (donnees de setup.d/0885-risk-rating-validation.php).
# Onglet du risque lisible avec le droit du registre des risques, dans les entites de la session ;
# trancher : membre du groupe de l'etape (le gestionnaire limite a A, pas le lecteur), jeton CSRF
# verifie par GLPI. Aucun cas n'ecrit : refus sans motif, ou personne hors du groupe.
# Fragment charge par tests/security/access-matrix.sh.
RT='GlpiPlugin%5CGrcmanager%5CRiskRatingRequest$1'
RK='GlpiPlugin%5CGrcmanager%5CRisk'
see_rt=non; case $ROLE in reader|limited|admin) see_rt=oui ;; esac
contains "onglet Validation de la cotation du risque de A" 'Motif cotation securite A' $see_rt \
  "$(tab "$RK" "$RT" "$(id rating_risk_A)")"
contains "onglet Validation de la cotation du risque de B" 'Motif cotation securite B' $SEE_B \
  "$(tab "$RK" "$RT" "$(id rating_risk_B)")"
expect "front/riskratingrequest.form.php : decision sans jeton CSRF" 403 \
  "$(code -d "decide=approve&risks_id=$(id rating_risk_A)&requests_id=$(id rating_request_A)" "$P/riskratingrequest.form.php")"
case $ROLE in
  none|general)
    expect "front/riskratingrequest.form.php : sans le droit des risques" 403 \
      "$(code "$P/riskratingrequest.form.php")" ;;
  reader)
    contains "lecteur hors du groupe valideur : pas de bouton de decision" 'name="decide"' non \
      "$(tab "$RK" "$RT" "$(id rating_risk_A)")"
    code -d "decide=approve&risks_id=$(id rating_risk_A)&requests_id=$(id rating_request_A)&_glpi_csrf_token=$(csrf)" \
      "$P/riskratingrequest.form.php" > /dev/null
    contains "lecteur : demande de A toujours en attente" 'id="grc-risk-rating-pending"' oui \
      "$(tab "$RK" "$RT" "$(id rating_risk_A)")" ;;
  limited)
    contains "valideur du groupe : bouton de decision sur le risque de A" 'name="decide"' oui \
      "$(tab "$RK" "$RT" "$(id rating_risk_A)")"
    code -d "decide=reject&comment=&risks_id=$(id rating_risk_A)&requests_id=$(id rating_request_A)&_glpi_csrf_token=$(csrf)" \
      "$P/riskratingrequest.form.php" > /dev/null
    contains "refus sans motif : demande de A toujours en attente" 'id="grc-risk-rating-pending"' oui \
      "$(tab "$RK" "$RT" "$(id rating_risk_A)")"
    expect "front/riskratingrequest.form.php : demande de B (autre entite)" 403 \
      "$(code -d "decide=approve&risks_id=$(id rating_risk_B)&requests_id=$(id rating_request_B)&_glpi_csrf_token=$(csrf)" "$P/riskratingrequest.form.php")" ;;
  admin)
    expect "front/riskratingrequest.form.php : sans decision, retour au registre" 302 \
      "$(code "$P/riskratingrequest.form.php")" ;;
esac
