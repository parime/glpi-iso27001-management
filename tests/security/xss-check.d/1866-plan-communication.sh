# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1866 : sujet, contenu, public et compte rendu pieges d'une communication.
check "front/ismscommunication.php (plan de communication)"      "$P/ismscommunication.php"
check "front/ismscommunication.form.php (fiche piegee)"          "$P/ismscommunication.form.php?id=$(xid ismscommunication_xss)"
check "front/ismscommunicationoccurrence.form.php (occurrence)"  "$P/ismscommunicationoccurrence.form.php?id=$(xid ismscommunicationoccurrence_xss)"
check "onglet Communications a realiser (communication piegee)"  "$(tab 'GlpiPlugin%5CGrcmanager%5CIsmsCommunication' 'GlpiPlugin%5CGrcmanager%5CIsmsCommunicationOccurrence$1' "$(xid ismscommunication_xss)")"
