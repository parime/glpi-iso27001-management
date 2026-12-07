# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1255 : notes et justification piegees d'une exigence NIS2 Portugal de A.
check "front/dl125requirement.php (registre NIS2 Portugal)" "$P/dl125requirement.php?entities_id=$(id dl125_entity_A)"
check "front/dl125requirement.form.php (fiche piegee)"      "$P/dl125requirement.form.php?id=$(xid dl125_xss)"
