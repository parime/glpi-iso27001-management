# shellcheck shell=bash
# Issue #1200 : projet, politique et procedure comme elements du plan de traitement ; l'element lie
# apparait sur la fiche du risque, l'onglet « Risques traites » de la politique ne montre pas le
# risque de B aux profils de A, la liaison est reservee au droit de modifier le registre.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ]; then
  contains "plan de traitement : projet lie sur la fiche du risque de A" "Projet traitement securite A" oui \
    "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRisk$main' "$(id treatment_risk_A)")"
  expect "fiche du risque de B : fermee aux profils de A" "$DENY" "$(code "$P/risk.form.php?id=$(id treatment_risk_B)")"
  contains "onglet Risques traites de la politique : risque de A" "Traitement par politique securite A" oui \
    "$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(id policy_A)")"
  contains "onglet Risques traites de la politique : risque de B masque" "Traitement par politique securite B" non \
    "$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(id policy_A)")"
  expect "front/risktreatmentaction.form.php : relier un projet en lecture seule" 403 \
    "$(code -d "add=1&plugin_grcmanager_risks_id=$(id treatment_risk_A)&link_kind=project&items_id_project=$(id project_1200_A)&_glpi_csrf_token=$(csrf)" "$P/risktreatmentaction.form.php")"
fi
if [ "$ROLE" = admin ]; then
  contains "onglet Risques traites du projet de A : risque de A" "Traitement par projet securite A" oui \
    "$(tab Project 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(id project_1200_A)")"
  contains "onglet Risques traites de la politique : les deux risques" "Traitement par politique securite B" oui \
    "$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(id policy_A)")"
fi
