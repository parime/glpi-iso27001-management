# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1106 : ticket Forgejo piege sur l'application Forgejo de A (page et onglet de l'application).
check "front/codesecurity.php (ticket Forgejo)" "$P/codesecurity.php"
check "onglet Securite du code d'une application Forgejo" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCodeSecurity$1' "$(id appliance_forgejo_A)")"
