# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1809 : nom, version, adresse de signalement, commentaire et justification pieges d'un produit CRA.
check "front/craproduct.php (registre des produits CRA)"   "$P/craproduct.php"
check "front/craproduct.form.php (fiche piegee)"            "$P/craproduct.form.php?id=$(xid craproduct_xss)"
check "onglet Evaluation de l'Annexe I (justification piegee)" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CCraProduct' 'GlpiPlugin%5CGrcmanager%5CCraAssessment$1' "$(xid craproduct_xss)")"
check "onglet CRA de l'application"                         "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCraProduct$1' "$(id appliance_A)")"
check "page des referentiels (carte CRA)"                   "$P/referentiels.php"
