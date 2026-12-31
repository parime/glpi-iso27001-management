# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Annulation d'un import du registre des risques : nom de fichier et risque pieges.
check "front/riskimport.php?undo" "$P/riskimport.php?undo=$(xid importjournal_xss)"
