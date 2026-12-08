# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #840 : VM et hote piege (virtualisation, preuve A.8.14).
check "front/virtualization.php"              "$P/virtualization.php"
check "preuve virtualisation (A.8.14)"        "$P/control.form.php?id=$(xid control_a814)"
