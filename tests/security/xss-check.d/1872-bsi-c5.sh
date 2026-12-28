# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1872 : notes et justification piegees d'un critere BSI C5 de A.
check "front/c5requirement.php (registre BSI C5)"      "$P/c5requirement.php?entities_id=$(id c5_entity_A)"
check "front/c5requirement.form.php (fiche piegee)"    "$P/c5requirement.form.php?id=$(xid c5_xss)"
