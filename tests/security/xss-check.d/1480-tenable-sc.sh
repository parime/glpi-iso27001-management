# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1480 : hote Tenable Security Center piege (nom, systeme), sans ordinateur, dans l'entite A.
check "front/scannerimport.php (Tenable Security Center)" "$P/scannerimport.php#grc-tenable-sc"
