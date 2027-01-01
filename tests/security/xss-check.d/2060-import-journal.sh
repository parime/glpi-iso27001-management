# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Annulation d'un import : nom de fichier, risques et anciennes valeurs pieges.
check "front/importjournal.form.php" "$P/importjournal.form.php?id=$(xid importjournal_xss)"
check "front/riskimport.php (derniers imports)" "$P/riskimport.php"
