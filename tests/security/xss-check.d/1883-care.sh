# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1883 : notes et justification piegees d'un objectif CaRE de A.
check "front/careobjective.php (registre CaRE)"        "$P/careobjective.php?entities_id=$(id care_entity_A)"
check "front/careobjective.form.php (fiche piegee)"    "$P/careobjective.form.php?id=$(xid care_xss)"
