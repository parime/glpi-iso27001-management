# shellcheck shell=bash
# Issue #1361 : decision « pour le compte de » un valideur absent (donnees de
# setup.d/0885-risk-rating-validation.php). Le titulaire cite, le gestionnaire limite a A (membre du
# groupe valideur), n'a declare ni absence ni suppleant : une decision forgee pour son compte par le
# lecteur est refusee et la demande reste en attente. Aucun cas n'ecrit.
# Fragment charge par tests/security/access-matrix.sh.
RT='GlpiPlugin%5CGrcmanager%5CRiskRatingRequest$1'
RK='GlpiPlugin%5CGrcmanager%5CRisk'
case $ROLE in
  reader)
    code -d "decide=approve&holders_id=$(id manager)&risks_id=$(id rating_risk_A)&requests_id=$(id rating_request_A)&_glpi_csrf_token=$(csrf)" \
      "$P/riskratingrequest.form.php" > /dev/null
    contains "lecteur sans delegation : decision forgee pour le compte d'un valideur refusee" \
      'id="grc-risk-rating-pending"' oui "$(tab "$RK" "$RT" "$(id rating_risk_A)")" ;;
esac
