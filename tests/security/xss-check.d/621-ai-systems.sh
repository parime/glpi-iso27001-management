# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #621 : nom, finalite, justification et controle humain pieges d'un systeme d'IA.
check "front/aisystem.php (registre des systemes d'IA)" "$P/aisystem.php"
check "front/aisystem.form.php (fiche piegee)"           "$P/aisystem.form.php?id=$(xid aisystem_xss)"
check "onglet Systemes d'IA de l'application"           "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAiSystem$1' "$(id appliance_A)")"
