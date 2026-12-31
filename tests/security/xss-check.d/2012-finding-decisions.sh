# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #2012 : motifs, contre-tests et derogation pieges ; lien retour de la derogation.
check "front/scannerimport.php (decisions)"      "$P/scannerimport.php?source=all&status=all"
check "derogation liee a un constat (lien retour)" "$P/waiver.form.php?id=$(xid decision_waiver)"
