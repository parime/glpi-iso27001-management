# shellcheck shell=bash
# Issue #1904 : methodes de cotation d'un risque (donnees de setup.d/1904-risk-scoring-method.php).
# Page lisible avec le droit du registre des risques, dans les entites de la session ; calculer et
# appliquer : droit de modifier le risque, jeton CSRF verifie par GLPI. Aucun cas n'enregistre rien :
# seuls des envois refuses sont tentes.
SM="$P/riskscoringmethod.form.php"
sm_calc() { # id du risque, jeton
  code -d "calculate=1&risks_id=$1&method=cvss&vector=invalide&_glpi_csrf_token=$2" "$SM"
}
sm_apply() { # id du risque, id du calcul, jeton
  code -d "apply=1&risks_id=$1&assessments_id=$2&probability=x&impact=x&_glpi_csrf_token=$3" "$SM"
}
expect "front/riskscoringmethod.form.php : calcul sans jeton CSRF" 403 \
  "$(code -d "calculate=1&risks_id=$(id scoring_risk_A)&method=cvss&vector=invalide" "$SM")"
case $ROLE in
  none|general)
    expect "front/riskscoringmethod.form.php : sans le droit des risques" 403 \
      "$(code "$SM?risks_id=$(id scoring_risk_A)")"
    expect "front/riskscoringmethod.form.php : calcul sans le droit des risques" 403 \
      "$(sm_calc "$(id scoring_risk_A)" "$(csrf)")" ;;
  reader|limited)
    contains "front/riskscoringmethod.form.php : risque de A" 'id="grc-risk-scoring-proposal"' oui \
      "$(body "$SM?risks_id=$(id scoring_risk_A)")"
    expect "front/riskscoringmethod.form.php : risque de B (autre entite)" 403 \
      "$(code "$SM?risks_id=$(id scoring_risk_B)")"
    expect "front/riskscoringmethod.form.php : calcul sur le risque de B" 403 \
      "$(sm_calc "$(id scoring_risk_B)" "$(csrf)")"
    expect "front/riskscoringmethod.form.php : application sur le risque de B" 403 \
      "$(sm_apply "$(id scoring_risk_B)" "$(id scoring_assessment_B)" "$(csrf)")" ;;
  admin)
    contains "front/riskscoringmethod.form.php : risque de B, super-admin" 'id="grc-risk-scoring-proposal"' oui \
      "$(body "$SM?risks_id=$(id scoring_risk_B)")"
    expect "front/riskscoringmethod.form.php : sans risque, retour au registre" 302 "$(code "$SM")" ;;
esac
case $ROLE in
  reader)
    contains "front/riskscoringmethod.form.php : lecteur sans bouton" 'name="apply"' non \
      "$(body "$SM?risks_id=$(id scoring_risk_A)")"
    expect "front/riskscoringmethod.form.php : calcul par le lecteur" 403 \
      "$(sm_calc "$(id scoring_risk_A)" "$(csrf)")"
    expect "front/riskscoringmethod.form.php : application par le lecteur" 403 \
      "$(sm_apply "$(id scoring_risk_A)" "$(id scoring_assessment_A)" "$(csrf)")" ;;
  limited)
    contains "front/riskscoringmethod.form.php : gestionnaire avec bouton" 'name="apply"' oui \
      "$(body "$SM?risks_id=$(id scoring_risk_A)")"
    expect "front/riskscoringmethod.form.php : vecteur invalide, page affichee avec l'erreur" 200 \
      "$(sm_calc "$(id scoring_risk_A)" "$(csrf)")"
    # Calcul d'un autre risque et niveaux inconnus : refuses, le risque de A garde sa proposition.
    sm_apply "$(id scoring_risk_A)" "$(id scoring_assessment_B)" "$(csrf)" > /dev/null
    sm_apply "$(id scoring_risk_A)" "$(id scoring_assessment_A)" "$(csrf)" > /dev/null
    contains "front/riskscoringmethod.form.php : proposition toujours a appliquer" 'name="apply"' oui \
      "$(body "$SM?risks_id=$(id scoring_risk_A)")" ;;
esac
