# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1898 : reponses, garanties, avis et motifs pieges dans l'onglet « Analyse d'interet legitime ».
check "onglet Analyse d'interet legitime" "$(tab GlpiPlugin%5CGrcmanager%5CProcessingActivity 'GlpiPlugin%5CGrcmanager%5CLegitimateInterest$1' "$(xid lia_activity_xss)")"
