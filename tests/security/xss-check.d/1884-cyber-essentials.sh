# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1884 : notes et justification piegees d'une exigence Cyber Essentials de A.
check "front/cerequirement.php (registre Cyber Essentials)" "$P/cerequirement.php?entities_id=$(id ce_entity_A)"
check "front/cerequirement.form.php (fiche piegee)"         "$P/cerequirement.form.php?id=$(xid ce_xss)"
