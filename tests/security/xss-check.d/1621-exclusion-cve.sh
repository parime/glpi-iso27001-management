# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1621 : justification piegee d'une exclusion de CVE (filtre « Exclues »).
check "front/parkvulnerability.php?excluded=1" "$P/parkvulnerability.php?excluded=1"
