# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1200 : projet et politique pieges relies au plan de traitement du risque de A (fiche du
# risque, onglets « Risques traites » du projet et de la politique).
check "fiche du risque : plan de traitement avec elements lies" "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRisk$main' "$(id treatment_risk_A)")"
check "onglet Risques traites d'un projet"                    "$(tab Project 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(xid project_1200)")"
check "onglet Risques traites d'une politique"                "$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CRiskTreatmentItem$1' "$(xid policy)")"
