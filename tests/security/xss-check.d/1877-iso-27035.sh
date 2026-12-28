# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1877 : notes et justification piegees d'un point ISO/IEC 27035 de A.
check "front/iso27035requirement.php (registre)"          "$P/iso27035requirement.php?entities_id=$(id iso27035_entity_A)"
check "front/iso27035requirement.form.php (fiche piegee)" "$P/iso27035requirement.form.php?id=$(xid iso27035_xss)"
