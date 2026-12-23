# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1783 : titre, texte et code pieges d'une politique diffusee a glpi, et recherche piegee.
check "front/policylibrary.php"                    "$P/policylibrary.php"
check "front/policylibrary.php (recherche piegee)" "$P/policylibrary.php?search=%3Csvg%2Fonload%3Dalert(%27xss-canary%27)%3E"
check "onglet Mes politiques des preferences"      "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyLibrary$1' 2)"
