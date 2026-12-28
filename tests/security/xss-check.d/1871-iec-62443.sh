# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1871 : notes et justification piegees d'une exigence IEC 62443 de A.
check "front/iec62443requirement.php (registre IEC 62443)"  "$P/iec62443requirement.php?entities_id=$(id iec62443_entity_A)"
check "front/iec62443requirement.form.php (fiche piegee)"   "$P/iec62443requirement.form.php?id=$(xid iec62443_xss)"
