# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1886 : notes et justification piegees d'une exigence Swift CSCF de A.
check "front/swiftrequirement.php (registre Swift CSCF)" "$P/swiftrequirement.php?entities_id=$(id swift_entity_A)"
check "front/swiftrequirement.form.php (fiche piegee)"         "$P/swiftrequirement.form.php?id=$(xid swift_xss)"
