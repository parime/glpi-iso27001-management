# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #839 : appareils pieges (conformite des postes, preuve A.8.8).
check "front/endpointcompliance.php"          "$P/endpointcompliance.php"
check "preuve conformite des postes (A.8.8)"  "$P/control.form.php?id=$(xid control_a88)"
