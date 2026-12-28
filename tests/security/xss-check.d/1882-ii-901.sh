# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1882 : notes et justification piegees d'une regle II 901 de A.
check "front/ii901requirement.php (registre II 901)"   "$P/ii901requirement.php?system=$(id accreditation_A)"
check "front/ii901requirement.form.php (fiche piegee)" "$P/ii901requirement.form.php?id=$(xid ii901_xss)"
