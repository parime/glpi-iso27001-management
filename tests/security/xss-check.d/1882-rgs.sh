# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1882 : notes et justification piegees d'une exigence RGS de A.
check "front/rgsrequirement.php (registre RGS)"   "$P/rgsrequirement.php?system=$(id accreditation_A)"
check "front/rgsrequirement.form.php (fiche piegee)" "$P/rgsrequirement.form.php?id=$(xid rgs_xss)"
