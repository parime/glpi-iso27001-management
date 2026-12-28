# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1901 : textes pieges d'un accord, d'un rapport et d'une revue de service.
check "front/serviceagreement.php (liste)"             "$P/serviceagreement.php"
check "front/serviceagreement.form.php (fiche piegee)" "$P/serviceagreement.form.php?id=$(xid serviceagreement_xss)"
check "front/servicereport.php (liste)"                "$P/servicereport.php"
check "front/servicereport.form.php (fiche piegee)"    "$P/servicereport.form.php?id=$(xid servicereport_xss)"
check "front/servicereport.form.php (nouveau rapport)" "$P/servicereport.form.php"
check "front/servicereview.php (liste)"                "$P/servicereview.php"
check "front/servicereview.form.php (fiche piegee)"    "$P/servicereview.form.php?id=$(xid servicereview_xss)"
check "front/servicereview.form.php (revue close)"     "$P/servicereview.form.php?id=$(xid servicereview_closed_xss)"
for t in ServiceAgreement ServiceReport ServiceReview; do
  check "onglet $t de l'accord" \
    "$(tab 'GlpiPlugin%5CGrcmanager%5CServiceAgreement' "GlpiPlugin%5CGrcmanager%5C$t\$1" "$(xid serviceagreement_xss)")"
done
check "onglet Actions de la revue close (nom fige piege)" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CServiceReview' 'GlpiPlugin%5CGrcmanager%5CServiceReview$1' "$(xid servicereview_closed_xss)")"
