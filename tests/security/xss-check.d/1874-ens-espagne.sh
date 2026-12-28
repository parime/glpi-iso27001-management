# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1874 : notes, justification et mesure compensatoire piegees d'une mesure ENS de A.
check "front/ensrequirement.php (registre ENS)"        "$P/ensrequirement.php?entities_id=$(id ens_entity_A)"
check "front/ensrequirement.form.php (fiche piegee)"   "$P/ensrequirement.form.php?id=$(xid ens_xss)"
