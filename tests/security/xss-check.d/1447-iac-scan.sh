# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1447 : rapport et constat d'infrastructure as code pieges sur l'application de A (page, onglet,
# preuve A.8.9).
check "front/codesecurity.php (infrastructure as code)" "$P/codesecurity.php"
check "onglet Securite du code d'une application (infrastructure as code)" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCodeSecurity$1' "$(id appliance_A)")"
check "preuve infrastructure as code (A.8.9)"     "$P/control.form.php?id=$(xid control_a89)"
