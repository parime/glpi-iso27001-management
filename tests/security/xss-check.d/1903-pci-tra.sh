# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1903 : analyses de risque ciblées de PCI DSS piegees (nom, textes, decision).
check "front/pcitra.php (registre des analyses)"          "$P/pcitra.php"
check "front/pcitra.form.php (fiche piegee)"              "$P/pcitra.form.php?id=$(xid pcitra_xss)"
check "fiche d'une analyse piegee (onglet principal)" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CPciTra' 'GlpiPlugin%5CGrcmanager%5CPciTra$main' "$(xid pcitra_xss)")"
check "fiche d'une approche personnalisee piegee (onglet principal)" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CPciTra' 'GlpiPlugin%5CGrcmanager%5CPciTra$main' "$(xid pcitra_custom_xss)")"
check "front/pcitra.form.php (parametres pieges)"         "$P/pcitra.form.php?tra_type=%3Cscript%3E&requirement=%3Cscript%3E"
check "page des referentiels (carte PCI DSS)"             "$P/referentiels.php"
