# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1870 : description et justification piegees d'une question TISAX de A.
check "front/tisaxrequirement.php (registre TISAX)"       "$P/tisaxrequirement.php?entities_id=$(id tisax_entity_A)"
check "front/tisaxrequirement.form.php (fiche piegee)"    "$P/tisaxrequirement.form.php?id=$(xid tisax_xss)"
