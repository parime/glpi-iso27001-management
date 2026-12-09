# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1429 : fiche d'une politique piegee avec un bloc reserve a une entite (apercu par entite).
check "fiche d'une politique a bloc d'entite" "$P/policy.form.php?id=$(xid policy_entity_block)"
